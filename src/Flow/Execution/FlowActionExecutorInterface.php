<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Execution;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Performs the ActiveCampaign calls of flow actions in the queue worker. Must be safe to repeat
 * (OperationRetrier). Auto-tagged.
 */
#[AutoconfigureTag(self::TAG)]
interface FlowActionExecutorInterface
{
    public const TAG = 'mvx_active_campaign.flow.action_executor';

    /**
     * @return list<FlowActionType>
     */
    public function types(): array;

    /**
     * @param \Closure(): int $contactId the ActiveCampaign contact id (looked up or created on the first call)
     */
    public function execute(ActiveCampaignClient $client, FlowActionMessage $message, \Closure $contactId): void;
}
