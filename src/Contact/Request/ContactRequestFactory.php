<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Request;

use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Contact\Consent\NewsletterConsent;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;

/**
 * Converts between the stored contact payload (an array, part of the hash) and ContactRequest. The
 * writers, the bulk writers and previews (field mapping) use it, so they read the same payload the
 * same way.
 *
 * Payload shape: {contact: {email, firstName, lastName, phone, fieldValues: [{field, value}]},
 * lists: [{id, status}], consent, note: {url} | null, tags?: {add: [name], keep: [name]}}. The tags key
 * is only present when there are tags, so payloads without tags keep their hash.
 */
final class ContactRequestFactory
{
    /**
     * @param array<int, string>        $fieldValues
     * @param array<array-key, ListStatus> $lists
     *
     * @return array<string, mixed>
     */
    public function payload(
        string $email,
        ?string $firstName,
        ?string $lastName,
        ?string $phone,
        array $fieldValues,
        array $lists,
        NewsletterConsent $consent,
        ?string $noteUrl,
        ?TagPlan $tags = null,
    ): array {
        ksort($fieldValues);
        ksort($lists, \SORT_STRING);

        $payload = [
            'contact' => [
                'email' => $email,
                'firstName' => $firstName,
                'lastName' => $lastName,
                'phone' => $phone,
                'fieldValues' => array_map(
                    static fn (int $field, string $value): array => ['field' => $field, 'value' => $value],
                    array_keys($fieldValues),
                    array_values($fieldValues),
                ),
            ],
            'lists' => array_map(
                static fn (int|string $id, ListStatus $status): array => ['id' => (string) $id, 'status' => $status->value],
                array_keys($lists),
                array_values($lists),
            ),
            'consent' => $consent->value,
            'note' => $noteUrl === null ? null : ['url' => $noteUrl],
        ];
        if ($tags !== null && !$tags->isEmpty()) {
            $payload['tags'] = $tags->toArray();
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function fromPayload(array $payload): ContactRequest
    {
        $contact = \is_array($payload['contact'] ?? null) ? $payload['contact'] : [];
        $email = $contact['email'] ?? null;
        if (!\is_string($email) || $email === '') {
            throw new \InvalidArgumentException('The contact payload has no e-mail address.');
        }

        $fieldValues = [];
        foreach (\is_array($contact['fieldValues'] ?? null) ? $contact['fieldValues'] : [] as $fieldValue) {
            if (\is_array($fieldValue) && is_numeric($fieldValue['field'] ?? null) && \is_scalar($fieldValue['value'] ?? null)) {
                $fieldValues[(int) $fieldValue['field']] = (string) $fieldValue['value'];
            }
        }

        $lists = [];
        foreach (\is_array($payload['lists'] ?? null) ? $payload['lists'] : [] as $list) {
            $status = \is_array($list) && \is_int($list['status'] ?? null) ? ListStatus::tryFrom($list['status']) : null;
            if ($status !== null && \is_array($list) && is_scalar($list['id'] ?? null)) {
                $lists[(string) $list['id']] = $status;
            }
        }

        $note = \is_array($payload['note'] ?? null) && \is_string($payload['note']['url'] ?? null) ? $payload['note']['url'] : null;

        return new ContactRequest(
            new ContactPayload($email, self::nullable($contact, 'firstName'), self::nullable($contact, 'lastName'), self::nullable($contact, 'phone'), $fieldValues),
            $lists,
            NewsletterConsent::tryFrom(\is_string($payload['consent'] ?? null) ? $payload['consent'] : '') ?? NewsletterConsent::None,
            $note,
            TagPlan::fromArray($payload['tags'] ?? null),
        );
    }

    /**
     * @param array<mixed> $data
     */
    private static function nullable(array $data, string $key): ?string
    {
        return \is_string($data[$key] ?? null) ? $data[$key] : null;
    }
}
