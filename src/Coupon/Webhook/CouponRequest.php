<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Webhook;

/**
 * Contact of a coupon request posted by the webhook action of an ActiveCampaign automation.
 *
 * @todo sandbox: the payload of the automation webhook action is taken from the documentation
 * (form-encoded contact[id], contact[email], contact[fields][...], probably without "type") and not
 * verified; the parser accepts the contact id and/or the e-mail address and nothing else.
 */
final readonly class CouponRequest
{
    public const TYPE = 'coupon_request';

    private function __construct(
        public ?int $contactId,
        public ?string $email,
    ) {
    }

    /**
     * @param array<mixed> $data form data (or JSON) of the request
     */
    public static function fromArray(array $data): ?self
    {
        $contact = \is_array($data['contact'] ?? null) ? $data['contact'] : [];
        $id = $contact['id'] ?? $data['contact_id'] ?? null;
        $id = \is_scalar($id) && preg_match('/^[1-9]\d{0,18}$/', trim((string) $id)) === 1 ? (int) trim((string) $id) : null;
        $email = $contact['email'] ?? $data['email'] ?? null;
        $email = \is_string($email) && filter_var(trim($email), \FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower(trim($email)) : null;

        return $id === null && $email === null ? null : new self($id, $email);
    }

    /**
     * Data stored in the webhook inbox: the campaign key and the contact, nothing else of the request.
     *
     * @return array{type: string, campaign: string, contact: array{id: ?string, email: ?string}}
     */
    public function toInbox(string $campaignKey): array
    {
        return [
            'type' => self::TYPE,
            'campaign' => $campaignKey,
            'contact' => ['id' => $this->contactId === null ? null : (string) $this->contactId, 'email' => $this->email],
        ];
    }

    /**
     * A repeated request within the same minute is a duplicate; later ones are processed again
     * (the issuer gives the same code).
     *
     * @param array<mixed> $inbox
     *
     * @return array<mixed>
     */
    public static function dedupeData(array $inbox, \DateTimeImmutable $now): array
    {
        return $inbox + ['minute' => intdiv($now->getTimestamp(), 60)];
    }
}
