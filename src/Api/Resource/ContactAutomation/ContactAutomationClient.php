<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\ContactAutomation;

use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Http\RestClient;

/**
 * Adds contacts to automations (POST /contactAutomations), lists the automations of a contact and
 * removes a contact from an automation.
 */
final readonly class ContactAutomationClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    /**
     * Adds the contact to the automation. A 422 is taken as "already in the automation" and counts
     * as done, so the call is safe to repeat.
     *
     * @todo sandbox the answer for a contact that is already in the automation (assumed: 422)
     *
     * @return bool false when ActiveCampaign refused it as a duplicate
     */
    public function add(int $contactId, int $automationId): bool
    {
        try {
            $this->rest->post('contactAutomations', [
                'contactAutomation' => ['contact' => $contactId, 'automation' => $automationId],
            ]);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    /**
     * Automation entries of the contact (one per run, also finished ones).
     *
     * @todo sandbox the shape of GET contacts/{id}/contactAutomations (assumed: contactAutomations[] with id, automation, status)
     *
     * @return list<array{id: int, automation: int, status: ?string}>
     */
    public function ofContact(int $contactId): array
    {
        $entries = [];
        foreach ($this->rest->get('contacts/' . $contactId . '/contactAutomations')->json()->objects('contactAutomations') as $entry) {
            $entries[] = ['id' => $entry->int('id'), 'automation' => $entry->int('automation'), 'status' => $entry->nullableString('status')];
        }

        return $entries;
    }

    /**
     * Removes one automation entry of a contact (the id from ofContact()).
     */
    public function remove(int $contactAutomationId): void
    {
        $this->rest->delete('contactAutomations/' . $contactAutomationId);
    }
}
