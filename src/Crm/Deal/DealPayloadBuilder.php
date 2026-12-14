<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Deal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Crm\Account\AccountPayloadBuilder;
use Mvx\ActiveCampaign\Crm\Field\CrmFieldValues;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettings;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettingsProvider;
use Mvx\ActiveCampaign\Crm\Settings\DealScope;
use Mvx\ActiveCampaign\Crm\Settings\StateMachine;
use Mvx\ActiveCampaign\Ecom\Order\OrderAmounts;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Mapping\Field\Source\Cents;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadDraft;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Deal of an order (live version) in the connection's pipeline. Orders outside the deal scope
 * (B2B: customer or billing company set; optional minimum net amount in the default currency) are
 * skipped, unless a flow forced the deal or the deal already exists.
 *
 * Payload: `{title, value (cents), currency (lower case), pipelineId, defaultStageId, stage, status,
 * forcedStageId, owner, email, customerId, company: {name, vatId}|null, fields, note, task}`; `stage` and `status`
 * are the result of the stage rules (null: no rule matches). Everything is read from stored data,
 * so the hash changes only with the order, the settings or the mappings.
 *
 * Queries per batch: orders 1, payments 1, deliveries 1, sync state 1, plus the field sources.
 */
final readonly class DealPayloadBuilder implements PayloadBuilderInterface
{
    public const SKIP_NO_PIPELINE = 'no_pipeline';
    public const SKIP_OUT_OF_SCOPE = 'out_of_deal_scope';

    public function __construct(
        private Connection $connection,
        private CrmSettingsProvider $settings,
        private CrmFieldValues $fields,
        private SyncStateStore $store,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Order;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Deal;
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
        $settings = $this->settings->forConnection($connection->getId());
        $params = ['ids' => Uuid::fromHexToBytesList($entityIds), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)];
        $types = ['ids' => ArrayParameterType::BINARY];
        $orders = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.`id`)) AS `id`, o.`order_number`, LOWER(HEX(o.`sales_channel_id`)) AS `channel`, cur.`iso_code` AS `currency`,
                o.`currency_factor`, o.`amount_total`, o.`amount_net`, o.`order_date_time`, o.`customer_comment`, o.`affiliate_code`, o.`campaign_code`,
                s.`technical_name` AS `state`, LOWER(oc.`email`) AS `email`, LOWER(HEX(oc.`customer_id`)) AS `customer_id`,
                COALESCE(NULLIF(TRIM(c.`company`), \'\'), NULLIF(TRIM(oc.`company`), \'\'), NULLIF(TRIM(a.`company`), \'\')) AS `company`,
                COALESCE(c.`vat_ids`, oc.`vat_ids`) AS `vat_ids`
             FROM `order` o
             JOIN `currency` cur ON cur.`id` = o.`currency_id`
             JOIN `state_machine_state` s ON s.`id` = o.`state_id`
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             LEFT JOIN `customer` c ON c.`id` = oc.`customer_id`
             LEFT JOIN `order_address` a ON a.`id` = o.`billing_address_id` AND a.`version_id` = o.`version_id`
             WHERE o.`id` IN (:ids) AND o.`version_id` = :live',
            $params,
            $types,
        );
        if ($orders === []) {
            return [];
        }
        // the latest payment and delivery decide, like the e-commerce order states
        $payments = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(t.`order_id`)), s.`technical_name` FROM `order_transaction` t JOIN `state_machine_state` s ON s.`id` = t.`state_id`
             WHERE t.`order_id` IN (:ids) AND t.`order_version_id` = :live ORDER BY t.`created_at`, t.`id`',
            $params,
            $types,
        );
        $deliveries = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(d.`order_id`)), s.`technical_name` FROM `order_delivery` d JOIN `state_machine_state` s ON s.`id` = d.`state_id`
             WHERE d.`order_id` IN (:ids) AND d.`order_version_id` = :live ORDER BY d.`created_at`, d.`id`',
            $params,
            $types,
        );
        $states = [];
        foreach ($this->store->findMany(SyncEntity::Order, $entityIds, $connection->getId(), RemoteType::Deal) as $state) {
            $states[$state->entityId] = $state;
        }

        $result = [];
        $eligible = [];
        foreach ($orders as $order) {
            $id = RowValue::string($order['id']);
            $state = $states[$id] ?? null;
            $forced = $state !== null && \is_array($state->remoteRefs['forced'] ?? null) ? $state->remoteRefs['forced'] : null;
            $exists = $state?->remoteId !== null;
            if (RowValue::nullableString($order['email']) === null) {
                $result[$id] = new SkipReason(SkipReason::NO_EMAIL);
            } elseif (!$exists && $forced === null && !self::inScope($settings, $order)) {
                $result[$id] = new SkipReason(self::SKIP_OUT_OF_SCOPE);
            } elseif (($forced['pipelineId'] ?? null) === null && $settings->pipelineId === null) {
                $result[$id] = new SkipReason(self::SKIP_NO_PIPELINE);
            } else {
                $eligible[$id] = ['order' => $order, 'forced' => $forced];
            }
        }

        $customerIds = [];
        $orderSources = [];
        foreach ($eligible as $id => ['order' => $order]) {
            $customerIds[$id] = RowValue::nullableString($order['customer_id']);
            $orderSources[$id] = [
                'order.orderNumber' => RowValue::nullableString($order['order_number']),
                'order.orderDate' => RowValue::nullableString($order['order_date_time']),
                'order.amountTotal' => new Cents(OrderAmounts::cents(RowValue::float($order['amount_total']))),
                'order.amountNet' => new Cents(OrderAmounts::cents(RowValue::float($order['amount_net']))),
                'order.currency' => RowValue::nullableString($order['currency']),
                'order.customerComment' => RowValue::nullableString($order['customer_comment']),
                'order.affiliateCode' => RowValue::nullableString($order['affiliate_code']),
                'order.campaignCode' => RowValue::nullableString($order['campaign_code']),
            ];
        }
        $values = $this->fields->values(TargetObject::Deal, $connection->getId(), $customerIds, $orderSources);

        foreach ($eligible as $id => ['order' => $order, 'forced' => $forced]) {
            $mapped = StageMapper::map($settings->stageRules, array_filter([
                StateMachine::Order->value => RowValue::nullableString($order['state']),
                StateMachine::Payment->value => \is_string($payments[$id] ?? null) ? $payments[$id] : null,
                StateMachine::Delivery->value => \is_string($deliveries[$id] ?? null) ? $deliveries[$id] : null,
            ]));
            $comment = RowValue::nullableString($order['customer_comment']);
            $company = RowValue::nullableString($order['company']);
            $number = RowValue::string($order['order_number']);
            $taskAssignee = $settings->taskAssigneeId ?? $settings->dealOwnerId;

            $result[$id] = new PayloadDraft(RowValue::string($order['channel']), [
                'title' => 'Order #' . $number,
                'value' => OrderAmounts::cents(RowValue::float($order['amount_total'])),
                'currency' => strtolower(RowValue::string($order['currency'])),
                'pipelineId' => \is_string($forced['pipelineId'] ?? null) ? $forced['pipelineId'] : $settings->pipelineId,
                'defaultStageId' => $settings->defaultStageId,
                'forcedStageId' => \is_string($forced['stageId'] ?? null) ? $forced['stageId'] : null,
                'stage' => $mapped?->stageId,
                'status' => $mapped?->status?->value,
                'owner' => $settings->dealOwnerId,
                'email' => RowValue::string($order['email']),
                'customerId' => RowValue::nullableString($order['customer_id']),
                'company' => $company === null || !$settings->accountsEnabled ? null : ['name' => $company, 'vatId' => AccountPayloadBuilder::firstVatId($order['vat_ids'])],
                'fields' => $values[$id] ?? [],
                'note' => $comment === null ? null : mb_substr(trim($comment), 0, 5000),
                'task' => $settings->taskThreshold === null || self::netInDefaultCurrency($order) < $settings->taskThreshold ? null : [
                    'title' => 'Follow up order #' . $number,
                    'dueDays' => $settings->taskDueDays,
                    'assignee' => $taskAssignee,
                    'type' => $settings->taskTypeId,
                ],
            ]);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $order
     */
    private static function inScope(CrmSettings $settings, array $order): bool
    {
        if ($settings->dealScope === DealScope::B2b && RowValue::nullableString($order['company']) === null) {
            return false;
        }

        return $settings->minAmount === null || self::netInDefaultCurrency($order) >= $settings->minAmount;
    }

    /**
     * @param array<string, mixed> $order
     */
    public static function netInDefaultCurrency(array $order): float
    {
        $factor = RowValue::float($order['currency_factor']);

        return round(RowValue::float($order['amount_net']) / ($factor > 0 ? $factor : 1.0), 2);
    }
}
