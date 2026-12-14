<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Execution;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;

/**
 * Adds the contact to an automation or removes it from every run of the automation. A retry of an
 * add first checks the contact's automations, so a timed-out request does not add the contact
 * twice; the first attempt does not check, so a flow may start the automation again.
 *
 * @todo sandbox the status values of contactAutomations (assumed: "1" = active)
 */
final readonly class AutomationActionExecutor implements FlowActionExecutorInterface
{
    public function types(): array
    {
        return [FlowActionType::AddAutomation, FlowActionType::RemoveAutomation];
    }

    public function execute(ActiveCampaignClient $client, FlowActionMessage $message, \Closure $contactId): void
    {
        $automationId = $message->config['automationId'] ?? null;
        if (!is_numeric($automationId)) {
            return;
        }
        $automationId = (int) $automationId;
        $contact = $contactId();
        $automations = $client->contactAutomations();

        if ($message->action === FlowActionType::AddAutomation->value) {
            if ($message->attempt > 0) {
                foreach ($automations->ofContact($contact) as $entry) {
                    if ($entry['automation'] === $automationId && $entry['status'] === '1') {
                        return;
                    }
                }
            }
            $automations->add($contact, $automationId);

            return;
        }

        foreach ($automations->ofContact($contact) as $entry) {
            if ($entry['automation'] === $automationId) {
                try {
                    $automations->remove($entry['id']);
                } catch (NotFoundException) {
                    // removed meanwhile
                }
            }
        }
    }
}
