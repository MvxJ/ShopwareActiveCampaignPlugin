<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Account;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Crm\Field\CrmFieldValues;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettingsProvider;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadDraft;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * ActiveCampaign account of a B2B customer (customer company, else the default billing address
 * company; the first VAT id). Payload: `{account: {name, vatId}, email, fields: {id: value}}`.
 * Customers without a company are skipped. Queries per batch: customers 1, plus the field sources.
 */
final readonly class AccountPayloadBuilder implements PayloadBuilderInterface
{
    public const SKIP_NO_COMPANY = 'no_company';
    public const SKIP_ACCOUNTS_DISABLED = 'accounts_disabled';

    public function __construct(
        private Connection $connection,
        private CrmSettingsProvider $settings,
        private CrmFieldValues $fields,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Customer;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Account;
    }

    public function module(): Module
    {
        return Module::Crm;
    }

    public function build(array $entityIds, ConnectionEntity $connection, Context $context): array
    {
        if ($entityIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(c.`id`)) AS `id`, LOWER(HEX(c.`sales_channel_id`)) AS `channel`, LOWER(c.`email`) AS `email`,
                COALESCE(NULLIF(TRIM(c.`company`), \'\'), NULLIF(TRIM(a.`company`), \'\')) AS `company`, c.`vat_ids`
             FROM `customer` c
             LEFT JOIN `customer_address` a ON a.`id` = c.`default_billing_address_id`
             WHERE c.`id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($entityIds)],
            ['ids' => ArrayParameterType::BINARY],
        );

        $enabled = $this->settings->forConnection($connection->getId())->accountsEnabled;
        $result = [];
        $companies = [];
        foreach ($rows as $row) {
            $id = RowValue::string($row['id']);
            if (!$enabled) {
                $result[$id] = new SkipReason(self::SKIP_ACCOUNTS_DISABLED);
            } elseif (!\is_string($row['company']) || !\is_string($row['email']) || $row['email'] === '') {
                $result[$id] = new SkipReason(self::SKIP_NO_COMPANY);
            } else {
                $companies[$id] = $row;
            }
        }

        $values = $this->fields->values(TargetObject::Account, $connection->getId(), array_combine(array_keys($companies), array_keys($companies)));
        foreach ($companies as $id => $row) {
            $result[$id] = new PayloadDraft(RowValue::string($row['channel']), [
                'account' => ['name' => RowValue::string($row['company']), 'vatId' => self::firstVatId($row['vat_ids'])],
                'email' => RowValue::string($row['email']),
                'fields' => $values[$id] ?? [],
            ]);
        }

        return $result;
    }

    public static function firstVatId(mixed $json): ?string
    {
        $ids = \is_string($json) ? json_decode($json, true) : null;
        $first = \is_array($ids) ? (array_values($ids)[0] ?? null) : null;

        return \is_string($first) && trim($first) !== '' ? trim($first) : null;
    }
}
