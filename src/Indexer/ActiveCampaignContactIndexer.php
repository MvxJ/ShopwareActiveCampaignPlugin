<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexer;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexingMessage;

/**
 * Contacts (customers and newsletter recipients without a customer account) and DeepData
 * e-commerce customers.
 *
 * Watched: customer, customer_address, customer_tag, newsletter_recipient (goes to the customer with
 * the same e-mail address in the same sales channel, if any), customer_group and its translations
 * (all customers of the group, on the bulk lane) and orders (customer aggregates such as the order
 * count are part of the payload).
 */
final class ActiveCampaignContactIndexer extends EntityIndexer
{
    use SyncIndexerBehaviour;

    public const NAME = 'activecampaign.contact';
    public const OPTION_CONTACT = 'activecampaign.contact.contact';
    public const OPTION_ECOM_CUSTOMER = 'activecampaign.contact.ecom-customer';
    public const OPTION_ORDER_AGGREGATES = 'activecampaign.contact.order-aggregates';

    private const CUSTOMER = 'customer';
    private const RECIPIENT = 'newsletter_recipient';
    private const GROUP = 'customer_group';
    private const ORDER_CUSTOMER = 'order_customer';

    private const GROUP_PAGE_SIZE = 500;

    public function getName(): string
    {
        return self::NAME;
    }

    public function getOptions(): array
    {
        return [self::OPTION_CONTACT, self::OPTION_ECOM_CUSTOMER, self::OPTION_ORDER_AGGREGATES];
    }

    protected function targets(): array
    {
        return [
            [SyncEntity::Customer, RemoteType::Contact],
            [SyncEntity::Customer, RemoteType::EcomCustomer],
            [SyncEntity::Customer, RemoteType::Account],
            [SyncEntity::NewsletterRecipient, RemoteType::Contact],
        ];
    }

    protected function collect(EntityWrittenContainerEvent $event): array
    {
        $recipients = $this->resolver->newsletterRecipients(WrittenIds::fromEvent($event, 'newsletter_recipient'));

        $customers = self::merge(
            WrittenIds::fromEvent($event, 'customer'),
            $this->resolver->lookup('customer_address', 'customer_id', WrittenIds::fromEvent($event, 'customer_address')),
            WrittenIds::fromEvent($event, 'customer_tag', 'customerId', [], true),
            $recipients['customers'],
        );

        $groups = self::merge(
            WrittenIds::fromEvent($event, 'customer_group'),
            WrittenIds::fromEvent($event, 'customer_group_translation', 'customerGroupId'),
        );

        $orders = self::merge(
            WrittenIds::fromEvent($event, 'order'),
            $this->resolver->lookup('order_line_item', 'order_id', WrittenIds::fromEvent($event, 'order_line_item'), 'order_version_id'),
        );
        $orderCustomers = self::merge(
            $this->resolver->customersOfOrders($orders),
            $this->resolver->lookup('order_customer', 'customer_id', WrittenIds::fromEvent($event, 'order_customer'), 'version_id'),
        );

        return array_filter([
            self::CUSTOMER => $customers,
            self::RECIPIENT => $recipients['recipients'],
            self::GROUP => $groups,
            self::ORDER_CUSTOMER => array_values(array_diff($orderCustomers, $customers)),
        ]);
    }

    protected function processKind(string $kind, array $ids, Lane $lane, EntityIndexingMessage $message): IndexingOutcome
    {
        $customerTypes = array_values(array_filter([
            $message->allow(self::OPTION_CONTACT) ? RemoteType::Contact : null,
            $message->allow(self::OPTION_ECOM_CUSTOMER) ? RemoteType::EcomCustomer : null,
            // the CRM account follows the contact option
            $message->allow(self::OPTION_CONTACT) ? RemoteType::Account : null,
        ]));

        return match ($kind) {
            self::CUSTOMER => $this->processor->process(SyncEntity::Customer, $ids, $lane, $customerTypes),
            self::RECIPIENT => $message->allow(self::OPTION_CONTACT)
                ? $this->processor->process(SyncEntity::NewsletterRecipient, $ids, $lane, [RemoteType::Contact])
                : new IndexingOutcome(),
            self::ORDER_CUSTOMER => $message->allow(self::OPTION_ORDER_AGGREGATES)
                ? $this->processor->process(SyncEntity::Customer, $ids, $lane, $customerTypes)
                : new IndexingOutcome(),
            self::GROUP => $this->processGroups($ids, $customerTypes),
            default => new IndexingOutcome(),
        };
    }

    protected function phases(): array
    {
        return [
            self::CUSTOMER => [
                'sql' => 'SELECT c.`id` FROM `customer` c WHERE c.`sales_channel_id` IN (:channels)',
                'idColumn' => 'c.`id`',
                'targets' => [[SyncEntity::Customer, RemoteType::Contact], [SyncEntity::Customer, RemoteType::EcomCustomer], [SyncEntity::Customer, RemoteType::Account]],
            ],
            self::RECIPIENT => [
                'sql' => 'SELECT nr.`id` FROM `newsletter_recipient` nr
                    WHERE nr.`sales_channel_id` IN (:channels)
                      AND NOT EXISTS (
                          SELECT 1 FROM `customer` c
                          WHERE c.`email` = nr.`email` AND c.`sales_channel_id` = nr.`sales_channel_id` AND c.`guest` = 0
                      )',
                'idColumn' => 'nr.`id`',
                'targets' => [[SyncEntity::NewsletterRecipient, RemoteType::Contact]],
            ],
        ];
    }

    /**
     * Customers of renamed groups, page by page on the bulk lane (a group can have many customers).
     *
     * @param list<string>     $groupIds
     * @param list<RemoteType> $remoteTypes
     */
    private function processGroups(array $groupIds, array $remoteTypes): IndexingOutcome
    {
        $outcome = new IndexingOutcome();
        $lastId = null;
        do {
            $customerIds = $this->resolver->customersOfGroups($groupIds, $lastId, self::GROUP_PAGE_SIZE);
            if ($customerIds === []) {
                break;
            }
            $outcome->add($this->processor->process(SyncEntity::Customer, $customerIds, Lane::Bulk, $remoteTypes));
            $lastId = $customerIds[array_key_last($customerIds)];
        } while (\count($customerIds) === self::GROUP_PAGE_SIZE);

        return $outcome;
    }
}
