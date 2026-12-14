<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Execution;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Crm\Deal\DealPendingException;
use Mvx\ActiveCampaign\Crm\Deal\DealWriter;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettingsProvider;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Psr\Clock\ClockInterface;

/**
 * CRM flow actions on the deal of the flow's order (config.orderId, set by the dispatcher):
 *
 *  - create_deal: marks the order's deal as forced (`remoteRefs.forced`, with the optional pipeline
 *    and stage), so the deal builder ignores the deal scope, and queues the deal sync; later state
 *    changes keep the deal in sync;
 *  - add_note: a note on the deal, else on the contact (`reltype: Subscriber`, @todo sandbox);
 *  - create_task: a task on the deal; without a deal yet (its sync may still be queued) the action
 *    is retried with backoff (DealPendingException) and finally dropped with a log.
 */
final readonly class CrmActionExecutor implements FlowActionExecutorInterface
{
    public function __construct(
        private SyncStateStore $store,
        private RecordChangeProcessor $processor,
        private DealWriter $deals,
        private CrmSettingsProvider $settings,
        private ClockInterface $clock,
    ) {
    }

    public function types(): array
    {
        return [FlowActionType::CreateDeal, FlowActionType::AddNote, FlowActionType::CreateTask];
    }

    public function execute(ActiveCampaignClient $client, FlowActionMessage $message, \Closure $contactId): void
    {
        $orderId = \is_string($message->config['orderId'] ?? null) ? $message->config['orderId'] : '';
        $key = new SyncStateKey(SyncEntity::Order, $orderId, $message->connectionId, RemoteType::Deal);
        $state = $this->store->find($key);
        $dealId = is_numeric($state?->remoteId) && ($state->remoteRefs['deleted'] ?? false) !== true ? (int) $state->remoteId : null;

        switch ($message->action) {
            case FlowActionType::CreateDeal->value:
                if ($state === null) {
                    $this->store->markSkipped($key, 'flow_forced', \DateTimeImmutable::createFromInterface($this->clock->now()));
                }
                $this->store->patchRemoteRefs($key, ['forced' => [
                    'pipelineId' => $message->config['pipelineId'] ?? null,
                    'stageId' => $message->config['stageId'] ?? null,
                ]]);
                $this->processor->process(SyncEntity::Order, [$orderId], Lane::Live, [RemoteType::Deal]);

                return;
            case FlowActionType::AddNote->value:
                $text = \is_string($message->config['text'] ?? null) ? $message->config['text'] : '';
                $client->notes()->create($dealId !== null
                    ? ['note' => $text, 'relid' => $dealId, 'reltype' => 'Deal']
                    : ['note' => $text, 'relid' => $contactId(), 'reltype' => 'Subscriber']);

                return;
            case FlowActionType::CreateTask->value:
                if ($dealId === null) {
                    throw DealPendingException::forOrder($orderId);
                }
                $this->deals->createTask($client, $dealId, [
                    'title' => $message->config['title'] ?? null,
                    'dueDays' => $message->config['dueDays'] ?? null,
                    'assignee' => $message->config['assigneeId'] ?? null,
                    'type' => $message->config['taskTypeId'] ?? null,
                ], $this->settings->forConnection($message->connectionId)->dealOwnerId);

                return;
        }
    }
}
