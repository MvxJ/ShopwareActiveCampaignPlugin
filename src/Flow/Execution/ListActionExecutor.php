<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Execution;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;

/**
 * Sets the list status of the contact (idempotent by itself). Not recorded in remoteRefs.lists, so
 * the record sync neither repeats nor reverts it.
 */
final readonly class ListActionExecutor implements FlowActionExecutorInterface
{
    public function types(): array
    {
        return [FlowActionType::SubscribeList, FlowActionType::UnsubscribeList];
    }

    public function execute(ActiveCampaignClient $client, FlowActionMessage $message, \Closure $contactId): void
    {
        $listId = $message->config['listId'] ?? null;
        if (!is_numeric($listId)) {
            return;
        }
        $status = $message->action === FlowActionType::SubscribeList->value ? ListStatus::Active : ListStatus::Unsubscribed;
        $client->contacts()->subscribeToList($contactId(), (int) $listId, $status);
    }
}
