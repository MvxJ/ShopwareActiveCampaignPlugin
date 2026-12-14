<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Dashboard;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\BaseUrl;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Log\LogStore;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\Resync\SyncRunStore;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;
use Psr\Container\ContainerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Data of the administration dashboard: per connection the status, sync counts and last sync per
 * remote type, recent errors, rate limit usage, webhook and tracking setup, pending prompts and the
 * latest resync run; globally the queue depth per transport (null when a transport cannot count).
 * Constant number of queries per connection.
 */
final readonly class DashboardReader
{
    public const TRANSPORTS = [QueueName::LIVE, QueueName::BULK, 'failed'];
    private const LAST_ERRORS = 5;

    public function __construct(
        private Connection $connection,
        private CooldownRegistry $cooldowns,
        private LogStore $logs,
        private WebhookEventStore $webhookEvents,
        private SyncRunStore $runs,
        private Redactor $redactor,
        #[Autowire(service: 'messenger.receiver_locator')]
        private ContainerInterface $receivers,
    ) {
    }

    /**
     * @return array{connections: list<array<string, mixed>>, queues: array<string, int|null>}
     */
    public function read(\DateTimeImmutable $now): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `id`, `name`, `active`, `status`, `api_url`, `account_name`, `last_tested_at`, `last_test_error`,
                    `field_mapping_changed_at`, `tag_rules_changed_at`, `catalog_settings_changed_at`, `webhook_setup`, `tracking_setup`
             FROM `activecampaign_connection` ORDER BY `name`',
        );

        return [
            'connections' => array_map(fn (array $row): array => $this->connection($row, $now), $rows),
            'queues' => $this->queues(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function connection(array $row, \DateTimeImmutable $now): array
    {
        $id = Uuid::fromBytesToHex(self::toString($row['id']));
        $parameters = ['connectionId' => $row['id']];
        $accountKey = self::accountKey(self::toString($row['api_url']));

        $types = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `remote_type`, `status`, COUNT(*) AS `count`, MAX(`synced_at`) AS `last_synced_at`,
                    SUM(`status` = :failed AND `next_attempt_at` IS NULL) AS `given_up`
             FROM `activecampaign_sync_state` WHERE `connection_id` = :connectionId GROUP BY `remote_type`, `status`',
            $parameters + ['failed' => SyncStatus::Failed->value],
        ) as $count) {
            $type = self::toString($count['remote_type']);
            $types[$type] ??= ['counts' => array_fill_keys(array_map(static fn (SyncStatus $status): string => $status->value, SyncStatus::cases()), 0), 'givenUp' => 0, 'lastSyncedAt' => null];
            $types[$type]['counts'][self::toString($count['status'])] = self::toInt($count['count']);
            $types[$type]['givenUp'] += self::toInt($count['given_up']);
            if (\is_string($count['last_synced_at']) && ($types[$type]['lastSyncedAt'] === null || $count['last_synced_at'] > $types[$type]['lastSyncedAt'])) {
                $types[$type]['lastSyncedAt'] = $count['last_synced_at'];
            }
        }
        foreach ($types as $type => $data) {
            $types[$type]['lastSyncedAt'] = self::atom($data['lastSyncedAt']);
        }

        $errors = array_map(fn (array $error): array => [
            'id' => Uuid::fromBytesToHex(self::toString($error['id'])),
            'entityName' => $error['entity_name'],
            'entityId' => Uuid::fromBytesToHex(self::toString($error['entity_id'])),
            'remoteType' => $error['remote_type'],
            'code' => $error['last_error_code'],
            'message' => $this->redactor->redactString(self::toString($error['last_error'])),
            'givenUp' => $error['next_attempt_at'] === null,
            'updatedAt' => self::atom($error['updated_at']),
        ], $this->connection->fetchAllAssociative(
            'SELECT `id`, `entity_name`, `entity_id`, `remote_type`, `last_error_code`, `last_error`, `next_attempt_at`, `updated_at`
             FROM `activecampaign_sync_state` WHERE `connection_id` = :connectionId AND `status` = :failed
             ORDER BY `updated_at` DESC LIMIT ' . self::LAST_ERRORS,
            $parameters + ['failed' => SyncStatus::Failed->value],
        ));

        $salesChannels = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(cs.`sales_channel_id`)) AS `id`, COALESCE(t.`name`, tf.`name`) AS `name`
             FROM `activecampaign_connection_sales_channel` cs
             LEFT JOIN `sales_channel_translation` t ON t.`sales_channel_id` = cs.`sales_channel_id` AND t.`language_id` = :language
             LEFT JOIN (SELECT `sales_channel_id`, MIN(`name`) AS `name` FROM `sales_channel_translation` GROUP BY `sales_channel_id`) tf
                ON tf.`sales_channel_id` = cs.`sales_channel_id`
             WHERE cs.`connection_id` = :connectionId ORDER BY `name`',
            $parameters + ['language' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );

        $webhookSetup = self::json($row['webhook_setup']);
        $trackingSetup = self::json($row['tracking_setup']);
        $latestRun = $this->runs->latest($id, 1)[0] ?? null;

        return [
            'id' => $id,
            'name' => $row['name'],
            'active' => (bool) $row['active'],
            'status' => $row['status'],
            'accountName' => $row['account_name'],
            'lastTestedAt' => self::atom($row['last_tested_at']),
            'lastTestError' => $row['last_test_error'],
            'salesChannels' => $salesChannels,
            'types' => $types,
            'lastErrors' => $errors,
            'rateLimit' => [
                'cooldownSeconds' => $accountKey === null ? 0.0 : round($this->cooldowns->remaining($accountKey), 1),
                'rateLimited24h' => $accountKey === null ? 0 : $this->logs->countRateLimited($accountKey, $now->modify('-24 hours')),
            ],
            'webhooks' => [
                'setup' => $webhookSetup === [] ? null : $webhookSetup,
                'events24h' => $this->webhookEvents->countByStatus($id, $now->modify('-24 hours')),
            ],
            'tracking' => $trackingSetup === [] ? null : $trackingSetup,
            'prompts' => [
                'fieldMappingChangedAt' => self::atom($row['field_mapping_changed_at']),
                'tagRulesChangedAt' => self::atom($row['tag_rules_changed_at']),
                'catalogSettingsChangedAt' => self::atom($row['catalog_settings_changed_at']),
            ],
            'latestRun' => $latestRun,
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private function queues(): array
    {
        $depth = [];
        foreach (self::TRANSPORTS as $name) {
            $depth[$name] = null;
            try {
                if (!$this->receivers->has($name)) {
                    continue;
                }
                $receiver = $this->receivers->get($name);
                if ($receiver instanceof MessageCountAwareInterface) {
                    $depth[$name] = $receiver->getMessageCount();
                }
            } catch (\Throwable) {
                // a transport that cannot count stays null
            }
        }

        return $depth;
    }

    private static function accountKey(string $apiUrl): ?string
    {
        try {
            return $apiUrl === '' ? null : BaseUrl::fromString($apiUrl)->accountKey();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<mixed>
     */
    private static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }

    private static function atom(mixed $value): ?string
    {
        return \is_string($value) ? (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null;
    }

    private static function toString(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
