<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Execution;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;

/**
 * Sets one standard or custom field of the contact with contact/sync (upsert by e-mail, other fields
 * stay as they are). A field mapping of the same field overwrites the value with the next sync.
 */
final readonly class FieldActionExecutor implements FlowActionExecutorInterface
{
    public function types(): array
    {
        return [FlowActionType::UpdateField];
    }

    public function execute(ActiveCampaignClient $client, FlowActionMessage $message, \Closure $contactId): void
    {
        $field = $message->config['field'] ?? null;
        $value = $message->config['value'] ?? null;
        if (!\is_string($field) || !\is_string($value)) {
            return;
        }

        $client->contacts()->sync(match (true) {
            $field === 'firstName' => new ContactPayload($message->email, firstName: $value),
            $field === 'lastName' => new ContactPayload($message->email, lastName: $value),
            $field === 'phone' => new ContactPayload($message->email, phone: $value),
            default => new ContactPayload($message->email, fieldValues: [(int) substr($field, \strlen('field:')) => $value]),
        });
    }
}
