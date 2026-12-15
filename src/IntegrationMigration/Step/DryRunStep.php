<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Step;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\SortDirection;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrder;
use Mvx\ActiveCampaign\IntegrationMigration\Reconcile\ContactReconciler;
use Mvx\ActiveCampaign\IntegrationMigration\Reconcile\OrderMatcher;
use Mvx\ActiveCampaign\IntegrationMigration\Reconcile\ShopRecords;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItem;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItemStore;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationPhase;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRun;
use Mvx\ActiveCampaign\Mapping\MailingList\Entity\ListMappingDefinition;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * One page of a dry run: reads at most PAGE_SIZE records of ActiveCampaign (one request) and writes
 * the report lines. Nothing is written to ActiveCampaign or to the sync state.
 *
 * Cursors: contacts by id (`id_greater`), lists, e-commerce customers and orders by offset (the
 * previous integration should be switched off, so the lists do not move).
 *
 * @todo sandbox: `id_greater` with `orders[id]=ASC` and `listid` + `status=2` of `GET /contacts`
 */
final readonly class DryRunStep
{
    public const PAGE_SIZE = 100;

    public function __construct(
        private Connection $connection,
        private ShopRecords $shop,
        private MigrationItemStore $items,
    ) {
    }

    /**
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>} the position after the page
     */
    public function run(MigrationRun $run, ActiveCampaignClient $client, \DateTimeImmutable $now): array
    {
        $phase = $run->phase ?? MigrationPhase::Contacts;
        if (!$phase->appliesTo($run->mode)) {
            return $this->next($run, $phase);
        }

        return match ($phase) {
            MigrationPhase::Contacts => $this->contacts($run, $client, $now),
            MigrationPhase::OptOuts => $this->optOuts($run, $client),
            MigrationPhase::Customers => $this->customers($run, $client, $now),
            MigrationPhase::Orders => $this->orders($run, $client, $now),
            MigrationPhase::Fields => $this->fields($run, $now),
            default => $this->summary($run),
        };
    }

    /**
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function contacts(MigrationRun $run, ActiveCampaignClient $client, \DateTimeImmutable $now): array
    {
        $lastId = self::int($run->cursor['lastId'] ?? 0);
        $contacts = $client->contacts()->list(new ListQuery(limit: self::PAGE_SIZE, orders: ['id' => SortDirection::Asc], extra: ['id_greater' => $lastId]))->items;
        $contacts = array_values(array_filter($contacts, static fn ($contact): bool => $contact->id > $lastId));
        if ($contacts === []) {
            return $this->next($run, MigrationPhase::Contacts);
        }
        $emails = array_values(array_unique(array_map(static fn ($contact): string => ShopRecords::normalise($contact->email), $contacts)));
        $this->items->save($run->id, ContactReconciler::contacts(
            $contacts,
            $this->shop->customersByEmail($run->connectionId, $emails),
            $this->shop->recipientsByEmail($run->connectionId, $emails),
        ), $now);

        return self::stay(MigrationPhase::Contacts, ['lastId' => max(array_map(static fn ($contact): int => $contact->id, $contacts))]);
    }

    /**
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function optOuts(MigrationRun $run, ActiveCampaignClient $client): array
    {
        $lists = $this->mappedLists($run->connectionId);
        $index = self::int($run->cursor['list'] ?? 0);
        $offset = self::int($run->cursor['offset'] ?? 0);
        if (!isset($lists[$index])) {
            return $this->next($run, MigrationPhase::OptOuts);
        }
        $page = $client->contacts()->list(new ListQuery(limit: self::PAGE_SIZE, offset: $offset, extra: ['listid' => $lists[$index], 'status' => 2]));
        $emails = array_values(array_unique(array_map(static fn ($contact): string => ShopRecords::normalise($contact->email), $page->items)));
        $conflicts = ContactReconciler::conflicts($page->items, $this->shop->recipientsByEmail($run->connectionId, $emails));
        $this->items->markConflicts($run->id, MigrationItem::KIND_CONTACT, $conflicts, ContactReconciler::REASON_UNSUBSCRIBED);

        return self::stay(MigrationPhase::OptOuts, $page->hasMore() ? ['list' => $index, 'offset' => $offset + \count($page->items)] : ['list' => $index + 1, 'offset' => 0]);
    }

    /**
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function customers(MigrationRun $run, ActiveCampaignClient $client, \DateTimeImmutable $now): array
    {
        $offset = self::int($run->cursor['offset'] ?? 0);
        $page = $client->ecomCustomers()->list(new ListQuery(limit: self::PAGE_SIZE, offset: $offset, filters: ['connectionid' => $run->legacyConnectionId ?? 0]));
        if ($page->items === []) {
            return $this->next($run, MigrationPhase::Customers);
        }
        $emails = array_values(array_unique(array_map(static fn ($customer): string => ShopRecords::normalise($customer->email), $page->items)));
        $this->items->save($run->id, ContactReconciler::ecomCustomers($page->items, $this->shop->customersByEmail($run->connectionId, $emails)), $now);

        return $page->hasMore()
            ? self::stay(MigrationPhase::Customers, ['offset' => $offset + \count($page->items)])
            : $this->next($run, MigrationPhase::Customers);
    }

    /**
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function orders(MigrationRun $run, ActiveCampaignClient $client, \DateTimeImmutable $now): array
    {
        $offset = self::int($run->cursor['offset'] ?? 0);
        $carts = self::int($run->cursor['carts'] ?? 0);
        $page = $client->ecomOrders()->list(new ListQuery(limit: self::PAGE_SIZE, offset: $offset, filters: ['connectionid' => $run->legacyConnectionId ?? 0]));
        if ($page->items === []) {
            return $this->next($run, MigrationPhase::Orders, ['abandonedCarts' => $carts]);
        }
        // abandoned carts have a checkout id only; their history stays as it is
        $orders = array_values(array_filter($page->items, static fn (EcomOrder $order): bool => \is_scalar($order->raw['externalid'] ?? null) && (string) $order->raw['externalid'] !== ''));
        $carts += \count($page->items) - \count($orders);
        $this->items->save($run->id, OrderMatcher::match($orders, $this->shop->ordersByKeys($run->connectionId, OrderMatcher::keys($orders))), $now);

        return $page->hasMore()
            ? self::stay(MigrationPhase::Orders, ['offset' => $offset + \count($page->items), 'carts' => $carts])
            : $this->next($run, MigrationPhase::Orders, ['abandonedCarts' => $carts]);
    }

    /**
     * Report lines of the detected fields: matched (the plugin will feed it) or unmapped.
     *
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function fields(MigrationRun $run, \DateTimeImmutable $now): array
    {
        $accepted = \is_array($run->options['fields'] ?? null) ? array_values(array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $run->options['fields'])) : null;
        $items = [];
        foreach (\is_array($run->detected['fields'] ?? null) ? $run->detected['fields'] : [] as $field) {
            if (!\is_array($field) || !is_numeric($field['id'] ?? null)) {
                continue;
            }
            $source = \is_string($field['source'] ?? null) ? $field['source'] : null;
            $take = $source !== null && ($accepted === null || \in_array((int) $field['id'], $accepted, true));
            $items[] = new MigrationItem(
                MigrationItem::KIND_FIELD,
                $take ? MigrationItem::MATCHED : MigrationItem::UNMAPPED,
                (string) $field['id'],
                null,
                null,
                null,
                (string) $field['id'],
                ['title' => $field['title'] ?? '', 'perstag' => $field['perstag'] ?? '', 'type' => $field['type'] ?? null, 'source' => $source],
            );
        }
        $this->items->save($run->id, $items, $now);

        return $this->next($run, MigrationPhase::Fields);
    }

    /**
     * Totals of the report, including the records that the next sync creates.
     *
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function summary(MigrationRun $run): array
    {
        $guests = $this->connection->fetchOne('SELECT `sync_guests` FROM `activecampaign_connection` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($run->connectionId)]);
        $counts = $this->items->counts($run->id);
        $counts[MigrationItem::KIND_CONTACT]['new'] = $this->shop->countNewContacts($run->connectionId, $run->id, (bool) $guests);
        if ($run->mode->needsLegacyConnection()) {
            $counts[MigrationItem::KIND_ORDER]['new'] = $this->shop->countNewOrders($run->connectionId, $run->id);
        }
        $totals = ['matched' => 0, 'new' => 0, 'conflict' => 0, 'ac_only' => 0];
        foreach ([MigrationItem::KIND_CONTACT, MigrationItem::KIND_ORDER] as $kind) {
            foreach (array_keys($totals) as $outcome) {
                $totals[$outcome] += $counts[$kind][$outcome] ?? 0;
            }
        }

        return ['phase' => null, 'cursor' => [], 'counts' => ['report' => $counts, 'totals' => $totals]];
    }

    /**
     * @param array<string, mixed> $counts
     *
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private function next(MigrationRun $run, MigrationPhase $phase, array $counts = []): array
    {
        return ['phase' => $phase->next($run->mode), 'cursor' => [], 'counts' => $counts];
    }

    /**
     * @param array<string, mixed> $cursor
     *
     * @return array{phase: MigrationPhase|null, cursor: array<string, mixed>, counts: array<string, mixed>}
     */
    private static function stay(MigrationPhase $phase, array $cursor): array
    {
        return ['phase' => $phase, 'cursor' => $cursor, 'counts' => []];
    }

    /**
     * @return list<int> ActiveCampaign lists the connection subscribes to
     */
    private function mappedLists(string $connectionId): array
    {
        $id = Uuid::fromHexToBytes($connectionId);
        $lists = $this->connection->fetchFirstColumn(
            'SELECT `list_id` FROM `' . ListMappingDefinition::ENTITY_NAME . '` WHERE `connection_id` = :id AND `active` = 1
             UNION SELECT `default_list_id` FROM `activecampaign_connection` WHERE `id` = :id AND `default_list_id` IS NOT NULL',
            ['id' => $id],
        );

        $ids = array_values(array_unique(array_map(intval(...), array_filter($lists, 'is_numeric'))));
        sort($ids);

        return $ids;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
