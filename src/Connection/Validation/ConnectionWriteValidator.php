<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Validation;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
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

            $toggles = $payload['module_toggles'] ?? null;
            if (\is_string($toggles)) {
                $decoded = json_decode($toggles, true);
                foreach (\is_array($decoded) ? $decoded : [] as $module => $enabled) {
                    if (!\is_string($module) || Module::tryFrom($module) === null || !\is_bool($enabled)) {
                        $violations->add(self::violation('Unknown module or non-boolean switch.', '/moduleToggles', $module));
                    }
                }
            }

            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }

    private static function violation(string $message, string $path, mixed $value): ConstraintViolation
    {
        return new ConstraintViolation($message, $message, [], null, $path, $value);
    }
}
