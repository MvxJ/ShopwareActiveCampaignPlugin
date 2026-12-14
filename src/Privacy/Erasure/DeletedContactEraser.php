<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\Clock\ClockInterface;

/**
 * Follow-up of a contact that was deleted or anonymised because its last Shopware record was deleted:
 * the remaining local data of the address is removed and the address goes on the erasure list of the
 * connection.
 */
final readonly class DeletedContactEraser
{
    public function __construct(
        private LocalDataEraser $localEraser,
        private ErasureStore $erasures,
        private ClockInterface $clock,
    ) {
    }

    public function erase(string $connectionId, SyncEntity $entity, string $entityId, ?string $email, ContactDeleteMode $mode): void
    {
        $now = $this->clock->now();
        $emails = \is_string($email) && $email !== '' ? [EmailHasher::normalize($email)] : [];
        $this->localEraser->erase(new ErasureSubject(
            $emails,
            $entity === SyncEntity::Customer ? [$entityId] : [],
            $entity === SyncEntity::NewsletterRecipient ? [$entityId] : [],
        ), $now);
        foreach ($emails as $address) {
            $this->erasures->record([$connectionId], $address, $mode, ErasureSource::CustomerDelete, $now);
        }
    }
}
