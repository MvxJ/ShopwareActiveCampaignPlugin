<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Contact\Phone\CallingCodes;

/**
 * Per-connection settings of the SMS and WhatsApp consents (column
 * activecampaign_connection.channel_consent_settings). Defaults: off, SMS only, checkbox at
 * registration, checkout and on the account page, tags on, no SMS list.
 *
 * The SMS list is optional and experimental: subscribing a contact to an ActiveCampaign SMS list
 * through the API may skip ActiveCampaign's own SMS confirmation (@todo sandbox).
 */
final readonly class ChannelConsentSettings
{
    public const CAPTURE_POINTS = ['registration', 'checkout', 'account'];

    /**
     * @param list<ConsentChannel> $channels
     * @param list<string>         $capturePoints
     * @param array<string, string> $texts consent text override by channel value (empty = snippet)
     */
    public function __construct(
        public bool $enabled = false,
        public array $channels = [ConsentChannel::Sms],
        public array $capturePoints = self::CAPTURE_POINTS,
        public ?int $smsListId = null,
        public bool $tags = true,
        public ?string $defaultPhoneCountry = null,
        public array $texts = [],
    ) {
    }

    public function offers(ConsentChannel $channel): bool
    {
        return $this->enabled && \in_array($channel, $this->channels, true);
    }

    public function captures(string $point): bool
    {
        return $this->enabled && $this->channels !== [] && \in_array($point, $this->capturePoints, true);
    }

    public function text(ConsentChannel $channel): ?string
    {
        $text = trim($this->texts[$channel->value] ?? '');

        return $text === '' ? null : $text;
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

        $enabled = $data['enabled'] ?? $defaults->enabled;
        if (!\is_bool($enabled)) {
            $errors[] = '"enabled" must be a boolean.';
            $enabled = false;
        }
        $tags = $data['tags'] ?? $defaults->tags;
        if (!\is_bool($tags)) {
            $errors[] = '"tags" must be a boolean.';
            $tags = $defaults->tags;
        }

        $channels = [];
        foreach (\is_array($data['channels'] ?? null) ? $data['channels'] : array_map(static fn (ConsentChannel $c): string => $c->value, $defaults->channels) as $value) {
            $channel = \is_string($value) ? ConsentChannel::tryFrom($value) : null;
            if ($channel === null) {
                $errors[] = '"channels" must contain sms or whatsapp.';

                continue;
            }
            $channels[$channel->value] = $channel;
        }
        if ($enabled && $channels === []) {
            $errors[] = 'Choose at least one channel.';
        }

        $points = [];
        foreach (\is_array($data['capturePoints'] ?? null) ? $data['capturePoints'] : $defaults->capturePoints as $point) {
            if (!\is_string($point) || !\in_array($point, self::CAPTURE_POINTS, true)) {
                $errors[] = '"capturePoints" must contain registration, checkout or account.';

                continue;
            }
            $points[$point] = $point;
        }

        $listId = $data['smsListId'] ?? null;
        if ($listId !== null && $listId !== '' && $listId !== 0) {
            if (!(\is_int($listId) || (\is_string($listId) && ctype_digit($listId))) || (int) $listId <= 0) {
                $errors[] = '"smsListId" must be a list id.';
                $listId = null;
            } else {
                $listId = (int) $listId;
            }
        } else {
            $listId = null;
        }

        $country = $data['defaultPhoneCountry'] ?? null;
        if ($country !== null && $country !== '') {
            if (!\is_string($country) || !CallingCodes::isKnown($country)) {
                $errors[] = '"defaultPhoneCountry" must be a supported country code (ISO 3166-1 alpha-2).';
                $country = null;
            } else {
                $country = strtoupper($country);
            }
        } else {
            $country = null;
        }

        $texts = [];
        foreach (\is_array($data['texts'] ?? null) ? $data['texts'] : [] as $key => $text) {
            if (ConsentChannel::tryFrom((string) $key) !== null && \is_string($text) && trim($text) !== '') {
                $texts[(string) $key] = mb_substr(trim($text), 0, 1000);
            }
        }

        return [
            'settings' => new self($enabled, array_values($channels), array_values($points), $listId, $tags, $country, $texts),
            'errors' => $errors,
        ];
    }

    /**
     * @return array{enabled: bool, channels: list<string>, capturePoints: list<string>, smsListId: ?int, tags: bool, defaultPhoneCountry: ?string, texts: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'channels' => array_map(static fn (ConsentChannel $channel): string => $channel->value, $this->channels),
            'capturePoints' => $this->capturePoints,
            'smsListId' => $this->smsListId,
            'tags' => $this->tags,
            'defaultPhoneCountry' => $this->defaultPhoneCountry,
            'texts' => $this->texts,
        ];
    }
}
