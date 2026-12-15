<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Performance;

use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Sync\Engine\BulkImportStatusHandler;
use Mvx\ActiveCampaign\Sync\Engine\BulkSyncHandler;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkImportStatusMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;

/**
 * Full contact sync at volume (acceptance criterion: 100k contacts without rate limit errors).
 * Reindexes MVX_PERF_CONTACTS customers and runs the plugin queues against the fake
 * ActiveCampaign in strict mode (a sixth request within one second is a violation and answered
 * with 429), with the production rate limiter intervals:
 *
 *   MVX_PERF_CONTACTS=100000 MVX_TEST_RATE_LIMIT_DEFAULT_MS=250 MVX_TEST_RATE_LIMIT_BULK_MULTI_MS=600 \
 *   MVX_TEST_RATE_LIMIT_BULK_SINGLE_MS=3000 vendor/bin/phpunit --testsuite Performance
 *
 * Metrics go to build/perf.json; the run fails at more than 1.5 times a budget of budgets.php.
 */
#[CoversNothing]
final class ContactSyncLoadTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    /** @var array<string, int> handled envelopes per transport */
    private array $handled = [];

    public function testFullContactSyncStaysWithinTheRateLimit(): void
    {
        $count = (int) (getenv('MVX_PERF_CONTACTS') ?: 0);
        if ($count <= 0) {
            static::markTestSkipped('Set MVX_PERF_CONTACTS to run the contact sync load test.');
        }

        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        TestPayloadBuilder::reset(false);
        $this->seedCustomers($count);
        $this->db()->executeStatement('DELETE FROM `activecampaign_sync_state`');
        $this->resetIndexing();
        $this->drainCoreQueue();
        $this->activeCampaign->requests = [];
        $this->activeCampaign->strictRateLimit = true;
        $total = $this->db()->fetchOne('SELECT COUNT(*) FROM `customer` WHERE `sales_channel_id` = ?', [Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL)]);
        static::assertIsNumeric($total);
        $total = (int) $total;

        $queries = $this->queryCount();
        $started = hrtime(true);
        $this->registry()->index(false, [], [ActiveCampaignContactIndexer::NAME]);
        $reindexSeconds = (hrtime(true) - $started) / 1e9;
        $messages = $this->runQueue();
        $seconds = (hrtime(true) - $started) / 1e9;
        $queries = $this->queryCount() - $queries;

        $statuses = $this->db()->fetchAllKeyValue(
            'SELECT `status`, COUNT(*) FROM `activecampaign_sync_state` WHERE `connection_id` = ? AND `remote_type` = \'contact\' GROUP BY `status`',
            [Uuid::fromHexToBytes($this->connectionId)],
        );
        $metrics = [
            'contacts' => $total,
            'seconds' => round($seconds, 2),
            'reindex_seconds' => round($reindexSeconds, 2),
            'requests' => \count($this->activeCampaign->requests),
            'messages' => $messages,
            'queries' => $queries,
            'peak_memory_mb' => (int) (memory_get_peak_usage(true) / 1048576),
            'rate_limit_violations' => \count($this->activeCampaign->rateLimitViolations),
            'statuses' => array_map(static fn (mixed $rows): int => is_numeric($rows) ? (int) $rows : -1, $statuses),
        ];
        Budgets::record('contact_sync', $metrics);
        $this->tearDownIndexing();

        static::assertSame([], $this->activeCampaign->rateLimitViolations, 'requests above 5 per second');
        static::assertSame(['synced' => $total], $metrics['statuses'], 'every contact is synced, none failed or given up');
        Budgets::assertWithin('contact_sync', [
            'seconds_per_1000' => 1000 * $seconds / $total,
            'reindex_seconds_per_1000' => 1000 * $reindexSeconds / $total,
            'queries_per_1000' => 1000 * $queries / $total,
            'peak_memory_mb' => $metrics['peak_memory_mb'],
        ]);
    }

    /**
     * Handles the plugin's queued messages (live and bulk, delays ignored: the rate limiter spaces
     * the requests) until both queues are empty. Returns the number of handled messages.
     */
    private function runQueue(): int
    {
        for ($handled = 0; ; ++$handled) {
            $envelope = null;
            foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
                $sent = array_values([...$this->memoryTransport($name)->getSent()]);
                $envelope = $sent[$this->handled[$name] ?? 0] ?? null;
                if ($envelope !== null) {
                    $this->handled[$name] = ($this->handled[$name] ?? 0) + 1;

                    break;
                }
            }
            if ($envelope === null) {
                return $handled;
            }
            $message = $envelope->getMessage();
            match (true) {
                $message instanceof AbstractSyncRecordsMessage => $this->handler(SyncRecordsHandler::class)($message),
                $message instanceof BulkSyncMessage => $this->handler(BulkSyncHandler::class)($message),
                $message instanceof BulkImportStatusMessage => $this->handler(BulkImportStatusHandler::class)($message),
                default => null,
            };
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function handler(string $class): object
    {
        $handler = static::getContainer()->get($class);
        static::assertInstanceOf($class, $handler);

        return $handler;
    }

    /**
     * Copies of one customer, inserted with one SQL statement (no indexing).
     */
    private function seedCustomers(int $count): void
    {
        $template = $this->newCustomerId();
        $this->db()->executeStatement('SET SESSION cte_max_recursion_depth = ' . ($count + 1));
        $columns = array_values(array_filter(
            $this->db()->fetchFirstColumn("SELECT `COLUMN_NAME` FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'customer' AND `EXTRA` NOT LIKE '%GENERATED%'"),
            static fn (mixed $column): bool => \is_string($column) && !\in_array($column, ['id', 'email', 'customer_number', 'auto_increment'], true),
        ));
        $list = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $columns));
        $this->db()->executeStatement(
            'INSERT INTO `customer` (`id`, `email`, `customer_number`, ' . $list . ')
             WITH RECURSIVE seq (n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM seq WHERE n < ?)
             SELECT UNHEX(REPLACE(UUID(), \'-\', \'\')), CONCAT(\'load-\', n, \'-\', ?, \'@example.com\'), CONCAT(\'L\', n), ' . $list . '
             FROM seq, `customer` WHERE `id` = ?',
            [$count, substr(Uuid::randomHex(), 0, 8), Uuid::fromHexToBytes($template)],
        );
    }
}
