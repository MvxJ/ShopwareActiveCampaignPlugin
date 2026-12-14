<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\BulkImport;

/**
 * One contact of POST /import/bulk_import.
 */
final readonly class BulkContact
{
    /**
     * @param array<int, string> $fields custom field id => value
     * @param list<string> $tags tag names
     * @param list<int> $subscribe list ids
     * @param list<int> $unsubscribe list ids
     */
    public function __construct(
        public string $email,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $phone = null,
        public array $fields = [],
        public array $tags = [],
        public array $subscribe = [],
        public array $unsubscribe = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $contact = array_filter(
            ['email' => $this->email, 'first_name' => $this->firstName, 'last_name' => $this->lastName, 'phone' => $this->phone],
            static fn (?string $value): bool => $value !== null,
        );

        if ($this->tags !== []) {
            $contact['tags'] = $this->tags;
        }

        if ($this->fields !== []) {
            $contact['fields'] = array_map(
                static fn (int $id, string $value): array => ['id' => $id, 'value' => $value],
                array_keys($this->fields),
                array_values($this->fields),
            );
        }

        if ($this->subscribe !== []) {
            $contact['subscribe'] = array_map(static fn (int $listId): array => ['listid' => $listId], $this->subscribe);
        }

        if ($this->unsubscribe !== []) {
            $contact['unsubscribe'] = array_map(static fn (int $listId): array => ['listid' => $listId], $this->unsubscribe);
        }

        return $contact;
    }
}
