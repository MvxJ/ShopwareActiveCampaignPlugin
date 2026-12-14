<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Sync\Engine;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadDraft;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Shopware\Core\Framework\Context;

/**
 * Payload builder for customers as contacts, backed by an in-memory "database", and the state of
 * its FakeContactWriter.
 */
final class FakeContactProcessor implements PayloadBuilderInterface
{
    /** @var array<string, PayloadDraft|SkipReason> */
    public array $records = [];

    /** @var array<string, \Throwable> entity id => error thrown by the writer */
    public array $errors = [];

    /** @var (\Closure(SyncStateKey): void)|null called before every write */
    public ?\Closure $beforeWrite = null;

    public int $writes = 0;

    public function entity(): SyncEntity
    {
        return SyncEntity::Customer;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Contact;
    }

    public function module(): Module
    {
        return Module::Contacts;
    }

    public function set(string $entityId, ?string $salesChannelId, string $email, string $firstName): void
    {
        $this->records[$entityId] = new PayloadDraft($salesChannelId, ['email' => $email, 'firstName' => $firstName]);
    }

    public function build(array $entityIds, ConnectionEntity $connection, Context $context): array
    {
        return array_intersect_key($this->records, array_flip($entityIds));
    }
}
