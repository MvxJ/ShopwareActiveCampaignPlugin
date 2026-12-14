<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Report data of the administration (header, e-commerce tab, dashboard widget) and the on-demand
 * refresh. Reads only local tables; the refresh is queued on the bulk lane.
 */
final readonly class ReportOverview
{
    public const DEFAULT_PREFIX = 'ac';
    /** no new on-demand refresh within this time after the last one finished */
    public const REFRESH_DEBOUNCE_SECONDS = 600;
    /** a queued refresh older than this is considered lost */
    public const QUEUED_TIMEOUT_SECONDS = 3600;

    public function __construct(
        private Connection $connection,
        private ReportSnapshotStore $store,
        private ReportReader $reader,
        private AttributionReader $attribution,
        private SystemConfigService $config,
        private SyncDispatcher $dispatcher,
    ) {
    }

    public function exists(string $connectionId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($connectionId)]) !== false;
    }

    public function prefix(): string
    {
        $value = $this->config->get(ConfigKey::REPORT_ATTRIBUTION_PREFIX);

        return $value === null ? self::DEFAULT_PREFIX : trim(\is_scalar($value) ? (string) $value : '');
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(string $connectionId): array
    {
        return ['states' => $this->store->states($connectionId), 'prefix' => $this->prefix()];
    }

    /**
     * @return array<string, mixed>
     */
    public function ecommerce(string $connectionId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $channels = $this->salesChannelIds($connectionId);
        $prefix = $this->prefix();
        $attribution = $this->attribution->summary($channels, $from, $to, $prefix);
        $names = $this->reader->campaignNames($connectionId, array_map(ReportValue::text(...), array_keys($attribution['campaigns'])));
        $campaigns = [];
        foreach ($attribution['campaigns'] as $id => $campaign) {
            $campaigns[] = ['id' => (string) $id, 'name' => $names[(string) $id] ?? null] + $campaign;
        }
        usort($campaigns, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);
        $attribution['campaigns'] = $campaigns;

        return [
            'prefix' => $prefix,
            'attributed' => $attribution,
            'topProducts' => $this->attribution->topProducts($channels, $from, $to, $prefix),
            'acRevenue' => $this->reader->revenue($connectionId),
            'acRevenueState' => $this->store->states($connectionId)[ReportKind::Revenue->value] ?? null,
        ];
    }

    /**
     * Last 30 days of every active connection: revenue recorded in ActiveCampaign (primary) and the
     * revenue attributed by campaign code (secondary).
     *
     * @return array{connections: list<array<string, mixed>>}
     */
    public function widget(\DateTimeImmutable $now): array
    {
        $prefix = $this->prefix();
        $from = $now->modify('-29 days');
        $connections = [];
        foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(`id`)) AS `id`, `name` FROM `activecampaign_connection` WHERE `active` = 1 ORDER BY `name`') as $row) {
            $id = ReportValue::text($row['id']);
            $state = $this->store->states($id)[ReportKind::Revenue->value] ?? null;
            $attributed = $this->attribution->summary($this->salesChannelIds($id), $from, $now, $prefix);
            $connections[] = [
                'id' => $id,
                'name' => $row['name'],
                'acRevenue' => [
                    'status' => $state['status'] ?? null,
                    'fetchedAt' => $state['fetchedAt'] ?? null,
                    'totals' => $this->reader->revenue($id)['30d'] ?? [],
                ],
                'attributed' => ['currency' => $attributed['currency'], 'revenue' => $attributed['revenue'], 'orders' => $attributed['orders']],
            ];
        }

        return ['connections' => $connections];
    }

    /**
     * Queues a refresh unless one is waiting or the last one finished less than ten minutes ago.
     *
     * @return bool true when a refresh was queued
     */
    public function requestRefresh(string $connectionId, \DateTimeImmutable $now): bool
    {
        $run = $this->store->states($connectionId)[ReportSnapshotStore::RUN] ?? null;
        if ($run !== null) {
            $updatedAt = $run['updatedAt'] === null ? 0 : (new \DateTimeImmutable($run['updatedAt']))->getTimestamp();
            $age = $now->getTimestamp() - $updatedAt;
            if (($run['status'] === ReportStatus::Queued->value && $age < self::QUEUED_TIMEOUT_SECONDS)
                || ($run['status'] !== ReportStatus::Queued->value && $age < self::REFRESH_DEBOUNCE_SECONDS)) {
                return false;
            }
        }

        $this->store->setState($connectionId, ReportSnapshotStore::RUN, ReportStatus::Queued, null, $now);
        $this->dispatcher->dispatch(new RefreshReportMessage($connectionId));

        return true;
    }

    /**
     * @return list<string>
     */
    private function salesChannelIds(string $connectionId): array
    {
        return array_map(ReportValue::text(...), $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`sales_channel_id`)) FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = ?',
            [Uuid::fromHexToBytes($connectionId)],
        ));
    }
}
