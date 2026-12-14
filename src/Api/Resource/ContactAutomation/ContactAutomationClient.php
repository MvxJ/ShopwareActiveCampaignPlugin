<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\ContactAutomation;

use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Http\RestClient;

/**
 * Adds contacts to automations (POST /contactAutomations).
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
}
