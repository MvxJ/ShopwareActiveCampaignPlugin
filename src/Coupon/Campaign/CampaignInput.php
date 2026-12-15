<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Campaign;

use Mvx\ActiveCampaign\Config\TagName;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Settings of a coupon campaign from the administration or the command line, checked. The key
 * cannot change after the campaign was created (it is part of the webhook URLs in automations).
 */
final readonly class CampaignInput
{
    public const MAX_REFILL_BATCH = 5000;
    public const MAX_TTL_DAYS = 3650;

    private function __construct(
        public string $key,
        public string $name,
        public ?string $promotionId,
        public ?int $fieldId,
        public ?string $fieldPerstag,
        public int $lowWatermark,
        public int $refillBatch,
        public ?int $maxCodes,
        public ?int $codeTtlDays,
        public ?string $redeemedTag,
        public bool $trackRedeemed,
        public bool $active,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @return array{input: ?self, errors: array<string, string>}
     */
    public static function fromArray(array $data, ?CouponCampaign $existing = null): array
    {
        $errors = [];
        $key = $existing?->key;
        if ($key === null) {
            $key = \is_string($data['key'] ?? null) ? CampaignKey::normalize($data['key']) : null;
            if ($key === null || !CampaignKey::isValid($key)) {
                $errors['key'] = 'Use 1-32 characters a-z, 0-9, "-" and "_".';
            }
        }

        $name = \is_string($data['name'] ?? null) ? mb_substr(trim($data['name']), 0, 255) : ($existing->name ?? '');
        if ($name === '') {
            $errors['name'] = 'Enter a name.';
        }

        $promotionId = \array_key_exists('promotionId', $data) ? $data['promotionId'] : $existing?->promotionId;
        if ($promotionId !== null && (!\is_string($promotionId) || !Uuid::isValid($promotionId))) {
            $errors['promotionId'] = 'Choose a promotion.';
            $promotionId = null;
        }

        $fieldId = \array_key_exists('fieldId', $data) ? self::int($data['fieldId'], 1) : $existing?->fieldId;
        $perstag = \array_key_exists('fieldPerstag', $data) && \is_string($data['fieldPerstag']) && trim($data['fieldPerstag']) !== ''
            ? mb_substr(trim($data['fieldPerstag']), 0, 64)
            : $existing?->fieldPerstag;

        $lowWatermark = self::int($data['lowWatermark'] ?? $existing->lowWatermark ?? 50, 0) ?? 50;
        $refillBatch = self::int($data['refillBatch'] ?? $existing->refillBatch ?? 200, 1);
        if ($refillBatch === null || $refillBatch > self::MAX_REFILL_BATCH) {
            $errors['refillBatch'] = 'A number from 1 to ' . self::MAX_REFILL_BATCH . '.';
            $refillBatch = 200;
        }
        $maxCodes = \array_key_exists('maxCodes', $data) ? self::int($data['maxCodes'], 1) : $existing?->maxCodes;
        $ttl = \array_key_exists('codeTtlDays', $data) ? self::int($data['codeTtlDays'], 1) : $existing?->codeTtlDays;
        if ($ttl !== null && $ttl > self::MAX_TTL_DAYS) {
            $errors['codeTtlDays'] = 'At most ' . self::MAX_TTL_DAYS . ' days.';
        }

        $tag = \array_key_exists('redeemedTag', $data) ? $data['redeemedTag'] : $existing?->redeemedTag;
        $tag = \is_string($tag) && trim($tag) !== '' ? trim($tag) : null;
        if ($tag !== null && ($error = TagName::error($tag)) !== null) {
            $errors['redeemedTag'] = $error;
        }

        $input = $errors === [] && $key !== null ? new self(
            $key,
            $name,
            $promotionId === null ? null : strtolower($promotionId),
            $fieldId,
            $fieldId === null ? null : $perstag,
            $lowWatermark,
            $refillBatch,
            $maxCodes,
            $ttl,
            $tag,
            self::bool($data['trackRedeemed'] ?? null, $existing->trackRedeemed ?? true),
            self::bool($data['active'] ?? null, $existing->active ?? true),
        ) : null;

        return ['input' => $input, 'errors' => $errors];
    }

    private static function int(mixed $value, int $min): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $int = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]]);

        return $int === false ? null : $int;
    }

    private static function bool(mixed $value, bool $default): bool
    {
        return \is_bool($value) ? $value : $default;
    }
}
