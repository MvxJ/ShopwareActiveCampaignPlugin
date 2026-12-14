<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Validation;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Connection\Entity\DoubleOptInMode;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Validates enum-like values of connections written through the plain DAL / Admin API.
 */
final readonly class ConnectionWriteValidator implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        foreach ($event->getCommandsForEntity(ConnectionDefinition::ENTITY_NAME) as $command) {
            if ($command instanceof DeleteCommand) {
                continue;
            }

            $payload = $command->getPayload();
            $violations = new ConstraintViolationList();

            $mode = $payload['double_opt_in_mode'] ?? null;
            if ($mode !== null && (!\is_string($mode) || DoubleOptInMode::tryFrom($mode) === null)) {
                $violations->add(self::violation('Unknown double opt-in mode.', '/doubleOptInMode', $mode));
            }

            $deleteMode = $payload['contact_delete_mode'] ?? null;
            if ($deleteMode !== null && (!\is_string($deleteMode) || ContactDeleteMode::tryFrom($deleteMode) === null)) {
                $violations->add(self::violation('Unknown contact delete mode.', '/contactDeleteMode', $deleteMode));
            }
            self::validateToggles($payload['module_toggles'] ?? null, '/moduleToggles', static fn (string $name): bool => Module::tryFrom($name) !== null, $violations);
            self::validateToggles($payload['event_toggles'] ?? null, '/eventToggles', static fn (string $name): bool => BusinessEvent::tryFrom($name) !== null, $violations);

            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }

    /**
     * @param \Closure(string): bool $known
     */
    private static function validateToggles(mixed $toggles, string $path, \Closure $known, ConstraintViolationList $violations): void
    {
        if (!\is_string($toggles)) {
            return;
        }

        $decoded = json_decode($toggles, true);
        foreach (\is_array($decoded) ? $decoded : [] as $name => $enabled) {
            if (!\is_string($name) || !$known($name) || !\is_bool($enabled)) {
                $violations->add(self::violation('Unknown name or non-boolean switch.', $path, $name));
            }
        }
    }

    private static function violation(string $message, string $path, mixed $value): ConstraintViolation
    {
        return new ConstraintViolation($message, $message, [], null, $path, $value);
    }
}
