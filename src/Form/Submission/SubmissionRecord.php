<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submission;

/**
 * A stored form submission as the queue handler and the confirmation read it.
 */
final readonly class SubmissionRecord
{
    /**
     * @param array<string, mixed> $payload fields, listId, tags, automationId, couponCampaignId, done, contactId
     */
    public function __construct(
        public string $id,
        public string $connectionId,
        public string $salesChannelId,
        public SubmissionStatus $status,
        public ?string $email,
        public array $payload,
        public ?string $confirmHash,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function fields(): array
    {
        $fields = $this->payload['fields'] ?? [];
        $result = [];
        foreach (\is_array($fields) ? $fields : [] as $target => $value) {
            if (\is_string($value)) {
                $result[(string) $target] = $value;
            } elseif (\is_array($value)) {
                $result[(string) $target] = array_values(array_filter($value, \is_string(...)));
            }
        }

        return $result;
    }

    public function listId(): ?int
    {
        return \is_int($this->payload['listId'] ?? null) ? $this->payload['listId'] : null;
    }

    public function automationId(): ?int
    {
        return \is_int($this->payload['automationId'] ?? null) ? $this->payload['automationId'] : null;
    }

    public function couponCampaignId(): ?string
    {
        return \is_string($this->payload['couponCampaignId'] ?? null) ? $this->payload['couponCampaignId'] : null;
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        $tags = $this->payload['tags'] ?? [];

        return \is_array($tags) ? array_values(array_filter($tags, \is_string(...))) : [];
    }

    /**
     * @return list<string> finished steps of the queue handler
     */
    public function done(): array
    {
        $done = $this->payload['done'] ?? [];

        return \is_array($done) ? array_values(array_filter($done, \is_string(...))) : [];
    }

    public function contactId(): ?int
    {
        return \is_int($this->payload['contactId'] ?? null) ? $this->payload['contactId'] : null;
    }
}
