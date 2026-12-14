<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Contact;

/**
 * Body of POST /contacts, POST /contact/sync and PUT /contacts/{id}. Null properties are not sent,
 * so an update never clears values it does not know.
 */
final readonly class ContactPayload
{
    /**
     * @param array<int, string> $fieldValues custom field id => value
     */
    public function __construct(
        public string $email,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $phone = null,
        public array $fieldValues = [],
    ) {
    }

    /**
     * @return array{contact: array<string, mixed>}
     */
    public function toArray(): array
    {
        $contact = array_filter(
            ['email' => $this->email, 'firstName' => $this->firstName, 'lastName' => $this->lastName, 'phone' => $this->phone],
            static fn (?string $value): bool => $value !== null,
        );

        if ($this->fieldValues !== []) {
            $contact['fieldValues'] = array_map(
                static fn (int $field, string $value): array => ['field' => (string) $field, 'value' => $value],
                array_keys($this->fieldValues),
                array_values($this->fieldValues),
            );
        }

        return ['contact' => $contact];
    }
}
