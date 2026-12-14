<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Payload builders, writers and bulk writers per (entity, remote type), collected from their tags.
 */
final class SyncProcessorRegistry
{
    /** @var array<string, PayloadBuilderInterface>|null */
    private ?array $builders = null;

    /** @var array<string, RemoteWriterInterface>|null */
    private ?array $writers = null;

    /** @var array<string, BulkWriterInterface>|null */
    private ?array $bulkWriters = null;

    /**
     * @param iterable<PayloadBuilderInterface> $builderServices
     * @param iterable<RemoteWriterInterface>   $writerServices
     * @param iterable<BulkWriterInterface>     $bulkWriterServices
     */
    public function __construct(
        #[AutowireIterator(PayloadBuilderInterface::TAG)]
        private readonly iterable $builderServices,
        #[AutowireIterator(RemoteWriterInterface::TAG)]
        private readonly iterable $writerServices,
        #[AutowireIterator(BulkWriterInterface::TAG)]
        private readonly iterable $bulkWriterServices = [],
    ) {
    }

    public function builder(SyncEntity $entity, RemoteType $remoteType): ?PayloadBuilderInterface
    {
        $this->builders ??= self::index($this->builderServices);

        return $this->builders[self::key($entity, $remoteType)] ?? null;
    }

    public function writer(SyncEntity $entity, RemoteType $remoteType): ?RemoteWriterInterface
    {
        $this->writers ??= self::index($this->writerServices);

        return $this->writers[self::key($entity, $remoteType)] ?? null;
    }

    public function bulkWriter(SyncEntity $entity, RemoteType $remoteType): ?BulkWriterInterface
    {
        $this->bulkWriters ??= self::index($this->bulkWriterServices);

        return $this->bulkWriters[self::key($entity, $remoteType)] ?? null;
    }

    /**
     * @template T of PayloadBuilderInterface|RemoteWriterInterface|BulkWriterInterface
     *
     * @param iterable<T> $services
     *
     * @return array<string, T>
     */
    private static function index(iterable $services): array
    {
        $indexed = [];
        foreach ($services as $service) {
            $key = self::key($service->entity(), $service->remoteType());
            if (isset($indexed[$key])) {
                throw new \LogicException(\sprintf('Two sync processors for %s: %s and %s.', $key, $indexed[$key]::class, $service::class));
            }
            $indexed[$key] = $service;
        }

        return $indexed;
    }

    private static function key(SyncEntity $entity, RemoteType $remoteType): string
    {
        return $entity->value . ':' . $remoteType->value;
    }
}
