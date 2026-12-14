<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbound;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Sync\Payload\BuiltPayload;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexerRegistry;
use Shopware\Core\Framework\Struct\ArrayEntity;

/**
 * Applies a change that came from ActiveCampaign without sending it back (loop prevention):
 *
 *  1. builds the contact payloads of the records before the change (like the indexer);
 *  2. runs the write in system scope with the indexer skip naming activecampaign.contact (core
 *     indexers still run);
 *  3. builds the payloads again and adopts the new hash in the sync state when the record was in
 *     sync, i.e. the change is recorded as already sent (SyncStateStore::adoptRemoteChange());
 *  4. a record that was not in sync (another change outstanding, never synced) goes through the
 *     normal RecordChangeProcessor; the patched remote list references keep the writer from sending
 *     the webhook's list status back.
 *
 * DeepData customers are not adopted: their marketing flag follows the Shopware consent through the
 * normal sync.
 */
final readonly class EchoSuppressor
{
    public function __construct(
        private PayloadFactory $payloads,
        private SyncStateStore $states,
        private RecordChangeProcessor $processor,
    ) {
    }

    /**
     * @param array<string, int>       $listRefsPatch list statuses ({list id: 1|2}) known to be in ActiveCampaign already
     * @param callable(Context): void $write
     *
     * @return int number of records whose change was adopted without a sync
     */
    public function write(ConnectionEntity $connection, InboundContact $contact, array $listRefsPatch, callable $write): int
    {
        $records = [
            SyncEntity::Customer->value => $contact->customerIds,
            SyncEntity::NewsletterRecipient->value => $contact->recipientIds(),
        ];
        $before = $this->hashes($connection, $records);

        $context = Context::createCLIContext();
        $context->addExtension(EntityIndexerRegistry::EXTENSION_INDEXER_SKIP, new ArrayEntity(['skips' => [ActiveCampaignContactIndexer::NAME]]));
        $write($context);

        $after = $this->hashes($connection, $records);
        $patch = $listRefsPatch === [] ? [] : ['lists' => (object) $listRefsPatch];
        $adopted = 0;
        foreach ($records as $entityValue => $ids) {
            $entity = SyncEntity::from($entityValue);
            $reprocess = [];
            foreach ($ids as $id) {
                $key = new SyncStateKey($entity, $id, $connection->getId(), RemoteType::Contact);
                $old = $before[$entityValue][$id] ?? null;
                $new = $after[$entityValue][$id] ?? null;
                if ($old !== null && $new !== null && $this->states->adoptRemoteChange($key, $old, $new, $patch)) {
                    ++$adopted;

                    continue;
                }
                if ($patch !== []) {
                    $this->states->patchRemoteRefs($key, $patch);
                }
                if ($old !== $new) {
                    $reprocess[] = $id;
                }
            }
            if ($reprocess !== []) {
                $this->processor->process($entity, $reprocess, Lane::Live, [RemoteType::Contact]);
            }
        }
        if ($contact->customerIds !== []) {
            $this->processor->process(SyncEntity::Customer, $contact->customerIds, Lane::Live, [RemoteType::EcomCustomer]);
        }

        return $adopted;
    }

    /**
     * @param array<string, list<string>> $records ids keyed by entity
     *
     * @return array<string, array<string, string>> payload hashes keyed by entity and id
     */
    private function hashes(ConnectionEntity $connection, array $records): array
    {
        $hashes = [];
        foreach ($records as $entityValue => $ids) {
            if ($ids === []) {
                continue;
            }
            foreach ($this->payloads->build(SyncEntity::from($entityValue), RemoteType::Contact, $ids, $connection, Context::createCLIContext()) as $id => $payload) {
                if ($payload instanceof BuiltPayload) {
                    $hashes[$entityValue][(string) $id] = $payload->hash;
                }
            }
        }

        return $hashes;
    }
}
