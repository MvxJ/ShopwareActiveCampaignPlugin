<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Validation;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\EventTag;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\TagName;
use Mvx\ActiveCampaign\Connection\Entity\AbandonedCartConsent;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Connection\Entity\DoubleOptInMode;
use Mvx\ActiveCampaign\Connection\Entity\EcomCancelledMode;
use Mvx\ActiveCampaign\Connection\Entity\PersonalDataOptions;
use Mvx\ActiveCampaign\Connection\Entity\WebhookBounceAction;
use Mvx\ActiveCampaign\Connection\Write\ConnectionInput;
use Mvx\ActiveCampaign\Tracking\Event\CustomEventName;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Validates enum-like values of connections written through the plain DAL / Admin API. The phone
 * number (data minimisation) cannot be switched off while the SMS/WhatsApp consents are on.
 */
final readonly class ConnectionWriteValidator implements EventSubscriberInterface
{
    public function __construct(
        private ?Connection $connection = null,
    ) {
    }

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
            $personalData = \is_string($payload['personal_data'] ?? null) ? json_decode($payload['personal_data'], true) : [];
            if (!\is_array($personalData) || array_diff(array_keys($personalData), PersonalDataOptions::KEYS) !== [] || array_filter($personalData, static fn (mixed $value): bool => !\is_bool($value)) !== []) {
                $violations->add(self::violation('Personal data options: true or false for ' . implode(', ', PersonalDataOptions::KEYS) . '.', '/personalData', null));
            } elseif (($personalData['phone'] ?? true) === false && $this->channelConsentsOn($command->getPrimaryKey()['id'] ?? null)) {
                $violations->add(self::violation('Phone numbers are needed by the SMS/WhatsApp consents. Switch them off first.', '/personalData', null));
            }
            $cancelledMode = $payload['ecom_cancelled_mode'] ?? null;
            if ($cancelledMode !== null && (!\is_string($cancelledMode) || EcomCancelledMode::tryFrom($cancelledMode) === null)) {
                $violations->add(self::violation('Unknown mode for cancelled orders.', '/ecomCancelledMode', $cancelledMode));
            }
            $cartConsent = $payload['abandoned_cart_consent'] ?? null;
            if ($cartConsent !== null && (!\is_string($cartConsent) || AbandonedCartConsent::tryFrom($cartConsent) === null)) {
                $violations->add(self::violation('Unknown abandoned cart consent option.', '/abandonedCartConsent', $cartConsent));
            }
            $bounceAction = $payload['webhook_bounce_action'] ?? null;
            if ($bounceAction !== null && (!\is_string($bounceAction) || WebhookBounceAction::tryFrom($bounceAction) === null)) {
                $violations->add(self::violation('Unknown webhook bounce action.', '/webhookBounceAction', $bounceAction));
            }
            $sources = \is_string($payload['webhook_subscribe_sources'] ?? null) ? json_decode($payload['webhook_subscribe_sources'], true) : [];
            if (!\is_array($sources) || !array_is_list($sources) || array_filter($sources, static fn (mixed $source): bool => !\in_array($source, ConnectionInput::WEBHOOK_SUBSCRIBE_SOURCES, true)) !== []) {
                $violations->add(self::violation('Webhook subscribe sources: a list of ' . implode(', ', ConnectionInput::WEBHOOK_SUBSCRIBE_SOURCES) . '.', '/webhookSubscribeSources', null));
            }
            self::validateToggles($payload['module_toggles'] ?? null, '/moduleToggles', static fn (string $name): bool => Module::tryFrom($name) !== null, $violations);
            self::validateToggles($payload['event_toggles'] ?? null, '/eventToggles', static fn (string $name): bool => BusinessEvent::tryFrom($name) !== null, $violations);

            $prefix = $payload['tag_prefix'] ?? null;
            if ($prefix !== null && (!\is_string($prefix) || mb_strlen($prefix) > 32 || str_contains($prefix, ',') || ltrim($prefix) !== $prefix)) {
                $violations->add(self::violation('The tag prefix has at most 32 characters, no commas and no leading spaces.', '/tagPrefix', $prefix));
            }
            self::validateEventTags($payload['event_tags'] ?? null, $violations);
            self::validateCustomTrackingEvents($payload['custom_tracking_events'] ?? null, $violations);

            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }

    private function channelConsentsOn(mixed $id): bool
    {
        if ($this->connection === null || !\is_string($id)) {
            return false;
        }
        $json = $this->connection->fetchOne('SELECT `channel_consent_settings` FROM `activecampaign_connection` WHERE `id` = ?', [$id]);
        $settings = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($settings) && ($settings['enabled'] ?? false) === true;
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

    private static function validateEventTags(mixed $eventTags, ConstraintViolationList $violations): void
    {
        if (!\is_string($eventTags)) {
            return;
        }

        $decoded = json_decode($eventTags, true);
        foreach (\is_array($decoded) ? $decoded : [] as $key => $option) {
            $valid = \is_string($key) && EventTag::tryFrom($key) !== null && \is_array($option)
                && \is_bool($option['enabled'] ?? true)
                && (!isset($option['name']) || TagName::error($option['name']) === null);
            if (!$valid) {
                $violations->add(self::violation('Unknown event tag or invalid option (enabled: bool, name: tag name).', '/eventTags', $key));
            }
        }
    }

    private static function validateCustomTrackingEvents(mixed $events, ConstraintViolationList $violations): void
    {
        if (!\is_string($events)) {
            return;
        }

        $decoded = json_decode($events, true);
        $valid = \is_array($decoded) && array_is_list($decoded) && \count($decoded) <= CustomEventName::MAX_EVENTS;
        foreach ($valid ? $decoded : [] as $name) {
            $valid = $valid && \is_string($name) && CustomEventName::normalize($name) === $name;
        }
        if (!$valid) {
            $violations->add(self::violation(\sprintf('A list of at most %d event names (a-z, 0-9, _, at most 32 characters, not from the event catalog).', CustomEventName::MAX_EVENTS), '/customTrackingEvents', $events));
        }
    }

    private static function violation(string $message, string $path, mixed $value): ConstraintViolation
    {
        return new ConstraintViolation($message, $message, [], null, $path, $value);
    }
}
