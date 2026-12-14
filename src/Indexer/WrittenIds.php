<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\EntityWriteResult;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeletedEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;

/**
 * Reads the ids of written records from a write event, live version only:
 *
 *  - writes in a draft version (an order edited in the administration) are dropped,
 *  - updates that only touch noise fields (login time, password, update time) are dropped, so a
 *    login or a password change costs nothing,
 *  - deletes are ignored for root records (07/08 handle them) and taken for child records when
 *    their primary key contains the parent id (tag removed from a customer, category from a product).
 */
final class WrittenIds
{
    /** Fields that never change a payload. */
    public const NOISE_FIELDS = [
        'id', 'versionId', 'createdAt', 'updatedAt', 'lastLogin', 'password', 'legacyPassword', 'legacyEncoder',
        'remoteAddress', 'hash', 'autoIncrement',
    ];

    /**
     * True when the write happened in a draft version: nothing of it is synced until it is merged.
     */
    public static function isDraft(EntityWrittenContainerEvent $event): bool
    {
        return $event->getContext()->getVersionId() !== Defaults::LIVE_VERSION;
    }

    /**
     * Hex values of $field (the primary key `id` by default, or a field of a composite primary key
     * such as `customerId` of customer_tag) of the inserted and updated records of $entityName.
     *
     * @param list<string> $ignoredFields an update that only writes these fields is dropped
     *
     * @return list<string>
     */
    public static function fromEvent(
        EntityWrittenContainerEvent $event,
        string $entityName,
        string $field = 'id',
        array $ignoredFields = self::NOISE_FIELDS,
        bool $withDeletes = false,
    ): array {
        if (self::isDraft($event)) {
            return [];
        }

        $ids = [];
        foreach ($event->getEvents() ?? [] as $nested) {
            $written = self::written($nested);
            if ($written === null || $written->getEntityName() !== $entityName) {
                continue;
            }

            $deleted = $written instanceof EntityDeletedEvent;
            if ($deleted && !$withDeletes) {
                continue;
            }

            foreach ($written->getWriteResults() as $result) {
                $id = self::value($result, $field, $deleted, $ignoredFields);
                if ($id !== null) {
                    $ids[$id] = true;
                }
            }
        }

        return array_map('strval', array_keys($ids));
    }

    /**
     * @param list<string> $ignoredFields
     */
    private static function value(EntityWriteResult $result, string $field, bool $deleted, array $ignoredFields): ?string
    {
        $operation = $result->getOperation();
        if (!$deleted && $operation === EntityWriteResult::OPERATION_DELETE) {
            return null;
        }

        $primaryKey = $result->getPrimaryKey();
        foreach (['versionId', 'productVersionId', 'orderVersionId'] as $versionField) {
            $version = self::keyValue($primaryKey, $versionField);
            if ($version !== null && $version !== Defaults::LIVE_VERSION) {
                return null;
            }
        }

        if (!$deleted && $operation === EntityWriteResult::OPERATION_UPDATE
            && array_diff(array_keys($result->getPayload()), $ignoredFields) === []) {
            return null;
        }

        $value = self::keyValue($primaryKey, $field) ?? $result->getPayload()[$field] ?? null;

        return \is_string($value) && $value !== '' ? strtolower($value) : null;
    }

    /**
     * Written events of the container (typed differently in Shopware 6.6 and 6.7).
     */
    private static function written(object $event): ?EntityWrittenEvent
    {
        return $event instanceof EntityWrittenEvent ? $event : null;
    }

    /**
     * @param array<string, mixed>|string $primaryKey a plain id or the fields of a composite key
     */
    private static function keyValue(array|string $primaryKey, string $field): mixed
    {
        if (\is_string($primaryKey)) {
            return $field === 'id' ? $primaryKey : null;
        }

        return $primaryKey[$field] ?? null;
    }
}
