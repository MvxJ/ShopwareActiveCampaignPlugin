<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Settings;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\AbandonedCartConsent;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\EcomCancelledMode;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads the e-commerce options by connection id (plain SQL, so payload builders depend on the id
 * only) and keeps them until the container is reset or a connection is written.
 */
final class EcomSettingsProvider implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, EcomSettings> */
    private array $settings = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConnectionDefinition::ENTITY_NAME . '.written' => 'reset'];
    }

    public function forConnection(string $connectionId): EcomSettings
    {
        if (isset($this->settings[$connectionId])) {
            return $this->settings[$connectionId];
        }

        $row = $this->connection->fetchAssociative(
            'SELECT `deep_data_connection_id`, `deep_data_since`, `ecom_cancelled_mode`, `ecom_import_months`, `abandoned_cart_delay_minutes`,
                `abandoned_cart_max_age_days`, `abandoned_cart_link_days`, `abandoned_cart_consent`
             FROM `activecampaign_connection` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($connectionId)],
        );
        if ($row === false) {
            return new EcomSettings();
        }

        $since = \is_string($row['deep_data_since']) ? new \DateTimeImmutable($row['deep_data_since'], new \DateTimeZone('UTC')) : null;

        return $this->settings[$connectionId] = new EcomSettings(
            is_numeric($row['deep_data_connection_id']) ? (int) $row['deep_data_connection_id'] : null,
            $since,
            EcomCancelledMode::tryFrom(\is_string($row['ecom_cancelled_mode']) ? $row['ecom_cancelled_mode'] : '') ?? EcomCancelledMode::Zero,
            self::int($row['ecom_import_months'], ConnectionDefinition::DEFAULT_IMPORT_MONTHS),
            self::int($row['abandoned_cart_delay_minutes'], ConnectionDefinition::DEFAULT_CART_DELAY_MINUTES),
            self::int($row['abandoned_cart_max_age_days'], ConnectionDefinition::DEFAULT_CART_MAX_AGE_DAYS),
            self::int($row['abandoned_cart_link_days'], ConnectionDefinition::DEFAULT_CART_LINK_DAYS),
            AbandonedCartConsent::tryFrom(\is_string($row['abandoned_cart_consent']) ? $row['abandoned_cart_consent'] : '') ?? AbandonedCartConsent::Newsletter,
        );
    }

    public function reset(): void
    {
        $this->settings = [];
    }

    private static function int(mixed $value, int $default): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }
}
