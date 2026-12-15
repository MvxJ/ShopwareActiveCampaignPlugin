<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Settings;

use Mvx\ActiveCampaign\ProductAlert\Alert\AlertType;

/**
 * Per-connection settings of the product alerts (column activecampaign_connection.product_alert_settings).
 * Defaults: both types on, 10 % threshold, wishlist price drops off, double opt-in for guests,
 * transactional consent, 10 minutes settle time, 24 hours cooldown, 30 minutes between two alerts of
 * one contact, 90 days lifetime.
 */
final readonly class AlertSettings
{
    public const MAX_ALERTS_PER_CUSTOMER = 50;

    public function __construct(
        public bool $backInStock = true,
        public bool $priceDrop = true,
        public float $thresholdPercent = 10.0,
        public bool $wishlistPriceDrop = false,
        public AlertDoubleOptIn $doubleOptIn = AlertDoubleOptIn::Guests,
        public AlertConsentMode $consentMode = AlertConsentMode::Transactional,
        public ?int $listId = null,
        public int $settleMinutes = 10,
        public int $cooldownHours = 24,
        public int $contactGapMinutes = 30,
        public int $ttlDays = 90,
    ) {
    }

    public function isTypeEnabled(AlertType $type): bool
    {
        return match ($type) {
            AlertType::BackInStock => $this->backInStock,
            AlertType::PriceDrop => $this->priceDrop,
        };
    }

    /**
     * @param array<mixed> $data
     *
     * @return array{settings: self, errors: list<string>}
     */
    public static function fromArray(array $data): array
    {
        $defaults = new self();
        $errors = [];
        $bool = static function (string $key, bool $default) use ($data, &$errors): bool {
            if (!\array_key_exists($key, $data) || $data[$key] === null) {
                return $default;
            }
            if (!\is_bool($data[$key])) {
                $errors[] = \sprintf('"%s" must be a boolean.', $key);

                return $default;
            }

            return $data[$key];
        };
        $int = static function (string $key, int $default, int $min, int $max) use ($data, &$errors): int {
            if (!\array_key_exists($key, $data) || $data[$key] === null) {
                return $default;
            }
            $value = $data[$key];
            if (!\is_int($value) && !(\is_string($value) && preg_match('/^\d+$/', $value) === 1)) {
                $errors[] = \sprintf('"%s" must be a whole number.', $key);

                return $default;
            }
            if ((int) $value < $min || (int) $value > $max) {
                $errors[] = \sprintf('"%s" must be between %d and %d.', $key, $min, $max);

                return $default;
            }

            return (int) $value;
        };

        $threshold = $defaults->thresholdPercent;
        if (\array_key_exists('thresholdPercent', $data) && $data['thresholdPercent'] !== null) {
            if (!is_numeric($data['thresholdPercent']) || (float) $data['thresholdPercent'] < 1 || (float) $data['thresholdPercent'] > 90) {
                $errors[] = '"thresholdPercent" must be between 1 and 90.';
            } else {
                $threshold = round((float) $data['thresholdPercent'], 2);
            }
        }

        $doubleOptIn = AlertDoubleOptIn::tryFrom(\is_string($data['doubleOptIn'] ?? null) ? $data['doubleOptIn'] : $defaults->doubleOptIn->value);
        if ($doubleOptIn === null) {
            $errors[] = '"doubleOptIn" must be guests, always or never.';
        }
        $consentMode = AlertConsentMode::tryFrom(\is_string($data['consentMode'] ?? null) ? $data['consentMode'] : $defaults->consentMode->value);
        if ($consentMode === null) {
            $errors[] = '"consentMode" must be transactional, marketing_optional or marketing_required.';
        }
        $listId = $int('listId', 0, 0, \PHP_INT_MAX);

        $settings = new self(
            $bool('backInStock', $defaults->backInStock),
            $bool('priceDrop', $defaults->priceDrop),
            $threshold,
            $bool('wishlistPriceDrop', $defaults->wishlistPriceDrop),
            $doubleOptIn ?? $defaults->doubleOptIn,
            $consentMode ?? $defaults->consentMode,
            $listId > 0 ? $listId : null,
            $int('settleMinutes', $defaults->settleMinutes, 0, 1440),
            $int('cooldownHours', $defaults->cooldownHours, 0, 720),
            $int('contactGapMinutes', $defaults->contactGapMinutes, 0, 1440),
            $int('ttlDays', $defaults->ttlDays, 1, 365),
        );

        return ['settings' => $settings, 'errors' => $errors];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'backInStock' => $this->backInStock,
            'priceDrop' => $this->priceDrop,
            'thresholdPercent' => $this->thresholdPercent,
            'wishlistPriceDrop' => $this->wishlistPriceDrop,
            'doubleOptIn' => $this->doubleOptIn->value,
            'consentMode' => $this->consentMode->value,
            'listId' => $this->listId,
            'settleMinutes' => $this->settleMinutes,
            'cooldownHours' => $this->cooldownHours,
            'contactGapMinutes' => $this->contactGapMinutes,
            'ttlDays' => $this->ttlDays,
        ];
    }
}
