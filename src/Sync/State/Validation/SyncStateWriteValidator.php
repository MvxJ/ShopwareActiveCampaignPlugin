<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State\Validation;

use Mvx\ActiveCampaign\Sync\State\Entity\SyncStateDefinition;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Guards DAL writes of sync state (system scope only, see SyncStateDefinition): enum values must be
 * known, and the typed foreign key column of entity_name must hold entity_id while the other ones
 * stay empty. Orders and products reference the live version. The identity of a row cannot change.
 */
final readonly class SyncStateWriteValidator implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        foreach ($event->getCommandsForEntity(SyncStateDefinition::ENTITY_NAME) as $command) {
            if ($command instanceof DeleteCommand) {
                continue;
            }

            $violations = $command instanceof InsertCommand
                ? self::validateInsert($command->getPayload())
                : self::validateUpdate($command->getPayload());

            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function validateInsert(array $payload): ConstraintViolationList
    {
        $violations = self::validateEnums($payload);

        $entity = \is_string($payload['entity_name'] ?? null) ? SyncEntity::tryFrom($payload['entity_name']) : null;
        if ($entity === null) {
            $violations->add(self::violation('Unknown sync entity.', '/entityName', $payload['entity_name'] ?? null));

            return $violations;
        }

        $entityId = $payload['entity_id'] ?? null;
        foreach (SyncEntity::cases() as $candidate) {
            $value = $payload[$candidate->fkColumn()] ?? null;
            if ($candidate === $entity && ($value === null || $value !== $entityId)) {
                $violations->add(self::violation(
                    \sprintf('The column %s must hold the entity id.', $candidate->fkColumn()),
                    '/' . self::propertyName($candidate->fkColumn()),
                    null,
                ));
            }
            if ($candidate !== $entity && $value !== null) {
                $violations->add(self::violation(
                    \sprintf('The column %s must be empty for a %s sync state.', $candidate->fkColumn(), $entity->value),
                    '/' . self::propertyName($candidate->fkColumn()),
                    null,
                ));
            }
        }

        $versionColumn = $entity->versionColumn();
        if ($versionColumn !== null) {
            $version = $payload[$versionColumn] ?? null;
            if ($version !== Uuid::fromHexToBytes(Defaults::LIVE_VERSION)) {
                $violations->add(self::violation('Sync state must reference the live version.', '/' . self::propertyName($versionColumn), null));
            }
        }

        return $violations;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function validateUpdate(array $payload): ConstraintViolationList
    {
        $violations = self::validateEnums($payload);

        foreach (['entity_name', 'entity_id', ...SyncEntity::fkColumns()] as $column) {
            if (\array_key_exists($column, $payload)) {
                $violations->add(self::violation('The record of a sync state cannot be changed.', '/' . self::propertyName($column), null));
            }
        }

        return $violations;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function validateEnums(array $payload): ConstraintViolationList
    {
        $violations = new ConstraintViolationList();

        $remoteType = $payload['remote_type'] ?? null;
        if ($remoteType !== null && (!\is_string($remoteType) || RemoteType::tryFrom($remoteType) === null)) {
            $violations->add(self::violation('Unknown remote type.', '/remoteType', $remoteType));
        }

        $status = $payload['status'] ?? null;
        if ($status !== null && (!\is_string($status) || SyncStatus::tryFrom($status) === null)) {
            $violations->add(self::violation('Unknown sync status.', '/status', $status));
        }

        return $violations;
    }

    private static function propertyName(string $column): string
    {
        return lcfirst(str_replace('_', '', ucwords($column, '_')));
    }

    private static function violation(string $message, string $path, mixed $value): ConstraintViolation
    {
        return new ConstraintViolation($message, $message, [], null, $path, $value);
    }
}
