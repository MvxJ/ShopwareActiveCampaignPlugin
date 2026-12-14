<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbound;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingRecord;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Mvx\ActiveCampaign\Mapping\Field\Source\CustomFieldCatalog;
use Mvx\ActiveCampaign\Mapping\Field\Source\SourceCatalog;
use Mvx\ActiveCampaign\Mapping\Field\SourceType;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Mapping\Field\Transform\InboundValueConverter;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Customer\CustomerCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes the values of an update webhook into customers through the active contact mappings with
 * the direction in or both. Standard contact fields are read from contact[first_name],
 * contact[last_name] and contact[phone], custom fields from contact[fields] by field id or
 * personalization tag. Values that cannot be converted are skipped and logged; values equal to the
 * current ones are not written.
 */
final readonly class CustomerFieldApplier
{
    private const STANDARD_KEYS = ['firstName' => 'first_name', 'lastName' => 'last_name', 'phone' => 'phone'];

    private const COLUMNS = [
        'customer.firstName' => ['first_name', 'firstName'],
        'customer.lastName' => ['last_name', 'lastName'],
        'customer.title' => ['title', 'title'],
        'customer.birthday' => ['birthday', 'birthday'],
    ];

    /**
     * @param EntityRepository<CustomerCollection> $customerRepository
     */
    public function __construct(
        private FieldMappingProvider $mappings,
        private RemoteFieldStore $remoteFields,
        private Connection $connection,
        private EntityRepository $customerRepository,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Values to write, keyed by source path (customer.firstName, customer.customFields.x).
     *
     * @return array<string, mixed>
     */
    public function values(string $connectionId, WebhookPayload $payload): array
    {
        $values = [];
        foreach ($this->mappings->forConnection($connectionId, TargetObject::Contact, MappingDirection::In) as $mapping) {
            if ($mapping->sourcePath === null || !SourceCatalog::isInboundWritable($mapping->sourceType, $mapping->sourcePath)) {
                continue;
            }
            $raw = $this->rawValue($connectionId, $mapping, $payload);
            if ($raw === null) {
                continue;
            }
            try {
                $values[$mapping->sourcePath] = self::shopwareValue($mapping, InboundValueConverter::convert($raw, $mapping->transformations, $mapping->targetFieldType));
            } catch (\UnexpectedValueException $e) {
                $this->logger->warning('ActiveCampaign webhook value skipped: {reason}', ['mappingId' => $mapping->id, 'reason' => $e->getMessage()]);
            }
        }

        return $values;
    }

    /**
     * DAL updates for the customers, only for values that differ.
     *
     * @param list<string>         $customerIds
     * @param array<string, mixed> $values
     *
     * @return list<array<string, mixed>>
     */
    public function updates(array $customerIds, array $values): array
    {
        if ($customerIds === [] || $values === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, `first_name`, `last_name`, `title`, `birthday`, `custom_fields` FROM `customer` WHERE `id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($customerIds)],
            ['ids' => ArrayParameterType::BINARY],
        );

        $updates = [];
        foreach ($rows as $row) {
            $customFields = \is_string($row['custom_fields']) ? json_decode($row['custom_fields'], true) : [];
            $customFields = \is_array($customFields) ? $customFields : [];
            $update = [];
            $changedCustomFields = [];
            foreach ($values as $path => $value) {
                if (isset(self::COLUMNS[$path])) {
                    [$column, $property] = self::COLUMNS[$path];
                    $current = $row[$column] ?? null;
                    if ($path === 'customer.birthday' && \is_string($current)) {
                        $current = substr($current, 0, 10);
                    }
                    if ($current !== $value && !(\in_array($path, ['customer.firstName', 'customer.lastName'], true) && ($value === null || $value === ''))) {
                        $update[$property] = $value;
                    }

                    continue;
                }
                $name = CustomFieldCatalog::parsePath($path)['name'] ?? null;
                if ($name !== null && ($customFields[$name] ?? null) !== $value) {
                    $changedCustomFields[$name] = $value;
                }
            }
            if ($changedCustomFields !== []) {
                $update['customFields'] = $changedCustomFields;
            }
            if ($update !== []) {
                $updates[] = ['id' => self::str($row['id'])] + $update;
            }
        }

        return $updates;
    }

    /**
     * @param list<array<string, mixed>> $updates
     */
    public function write(array $updates, Context $context): void
    {
        if ($updates !== []) {
            $this->customerRepository->update($updates, $context);
        }
    }

    private function rawValue(string $connectionId, FieldMappingRecord $mapping, WebhookPayload $payload): ?string
    {
        if (isset(self::STANDARD_KEYS[$mapping->targetField])) {
            return $payload->standardField(self::STANDARD_KEYS[$mapping->targetField]);
        }
        $fieldId = $mapping->remoteFieldId();
        if ($fieldId === null) {
            return null;
        }
        if (\array_key_exists((string) $fieldId, $payload->fields)) {
            return $payload->fields[(string) $fieldId];
        }
        $perstag = $this->remoteFields->find($connectionId, $fieldId)?->perstag;
        if ($perstag === null || $perstag === '') {
            return null;
        }
        foreach ($payload->fields as $key => $value) {
            if (strcasecmp((string) $key, $perstag) === 0) {
                return $value;
            }
        }

        return null;
    }

    private static function shopwareValue(FieldMappingRecord $mapping, mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $mapping->sourcePath === 'customer.birthday' ? $value->format('Y-m-d') : $value->format(\DateTimeInterface::ATOM);
        }
        if ($mapping->sourcePath === 'customer.birthday' && \is_string($value) && $value !== '') {
            try {
                return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format('Y-m-d');
            } catch (\Exception) {
                throw new \UnexpectedValueException('The value is not a date.');
            }
        }
        if ($mapping->sourceType === SourceType::Field) {
            return \is_array($value) ? implode(', ', array_map(self::str(...), $value)) : (\is_bool($value) ? null : self::str($value));
        }

        return \is_array($value) ? array_values($value) : $value;
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
