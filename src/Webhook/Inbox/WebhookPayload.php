<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbox;

/**
 * Parsed form data of a delivery. ActiveCampaign posts form-encoded bracket keys
 * (contact[id], contact[email], contact[fields][...], list, type, date_time, initiated_by, ...),
 * which Symfony turns into nested arrays.
 *
 * @todo sandbox: the key of contact[fields] (field id or personalization tag), the key of the tag of
 * tag events, the format and time zone of date_time and bounce[type] are taken from the
 * documentation and not verified; the parser accepts the documented and the obvious variants.
 */
final readonly class WebhookPayload
{
    public const SUPPORTED_TYPES = ['subscribe', 'unsubscribe', 'update', 'bounce', 'contact_tag_added', 'contact_tag_removed', 'deal_update'];

    /**
     * @param array<string, string> $fields contact field values keyed by field id or personalization tag
     * @param list<string>|null     $tags   tag names of the contact, null when the delivery has none
     * @param array<mixed>          $raw
     */
    public function __construct(
        public string $type,
        public ?string $contactId,
        public ?string $email,
        public ?string $listId,
        public ?string $source,
        public ?\DateTimeImmutable $occurredAt,
        public array $fields = [],
        public ?array $tags = null,
        public ?string $tag = null,
        public ?string $bounceType = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $phone = null,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $contact = \is_array($data['contact'] ?? null) ? $data['contact'] : [];
        $fields = [];
        foreach (\is_array($contact['fields'] ?? null) ? $contact['fields'] : [] as $key => $value) {
            if (\is_scalar($value)) {
                $fields[(string) $key] = (string) $value;
            }
        }
        $tagsValue = $contact['tags'] ?? null;
        $tags = null;
        if (\is_string($tagsValue)) {
            $tags = array_values(array_filter(array_map('trim', explode(',', $tagsValue)), static fn (string $tag): bool => $tag !== ''));
        } elseif (\is_array($tagsValue)) {
            $tags = array_values(array_filter(array_map(static fn (mixed $tag): string => \is_scalar($tag) ? trim((string) $tag) : '', $tagsValue), static fn (string $tag): bool => $tag !== ''));
        }
        $tag = $data['tag'] ?? (\is_array($data['contact_tag'] ?? null) ? ($data['contact_tag']['tag'] ?? null) : null);
        $bounce = \is_array($data['bounce'] ?? null) ? $data['bounce'] : [];
        $email = self::string($contact, 'email');

        return new self(
            self::string($data, 'type') ?? '',
            self::string($contact, 'id'),
            $email === null ? null : mb_strtolower($email),
            self::string($data, 'list') ?? self::string($data, 'listid'),
            self::string($data, 'initiated_by') ?? self::string($data, 'initiated_from'),
            self::date(self::string($data, 'date_time')),
            $fields,
            $tags,
            \is_scalar($tag) && trim((string) $tag) !== '' ? trim((string) $tag) : null,
            self::string($bounce, 'type') ?? self::string($data, 'bounce_type'),
            self::string($contact, 'first_name'),
            self::string($contact, 'last_name'),
            self::string($contact, 'phone'),
            $data,
        );
    }

    public function isSupported(): bool
    {
        return \in_array($this->type, self::SUPPORTED_TYPES, true);
    }

    /**
     * Value of a standard contact field as delivered, e.g. "first_name".
     */
    public function standardField(string $key): ?string
    {
        $contact = \is_array($this->raw['contact'] ?? null) ? $this->raw['contact'] : [];

        return \is_scalar($contact[$key] ?? null) ? (string) $contact[$key] : null;
    }

    /**
     * A date without an offset is read as UTC.
     */
    private static function date(?string $value): ?\DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @param array<mixed> $data
     */
    private static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if (!\is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
