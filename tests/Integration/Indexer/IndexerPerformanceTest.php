<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Indexer;

use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;

/**
 * Manual sanity check of a full contact reindex (not part of CI):
 * MVX_PERF_CUSTOMERS=5000 vendor/bin/phpunit --filter IndexerPerformanceTest
 * Prints time, queries per batch of 200 and peak memory.
 */
#[CoversClass(RecordChangeProcessor::class)]
final class IndexerPerformanceTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    public function testFullContactReindex(): void
    {
        $count = (int) (getenv('MVX_PERF_CUSTOMERS') ?: 0);
        if ($count <= 0) {
            static::markTestSkipped('Set MVX_PERF_CUSTOMERS to run the performance check.');
        }

        $this->setUpIndexing([TestDefaults::SALES_CHANNEL]);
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
             SELECT UNHEX(REPLACE(UUID(), \'-\', \'\')), CONCAT(\'perf-\', n, \'-\', ?, \'@example.com\'), CONCAT(\'P\', n), ' . $list . '
             FROM seq, `customer` WHERE `id` = ?',
            [$count, substr(Uuid::randomHex(), 0, 8), Uuid::fromHexToBytes($template)],
        );
        $this->resetIndexing();

        $queries = $this->queryCount();
        $started = hrtime(true);
        $this->registry()->index(false, [], [ActiveCampaignContactIndexer::NAME]);
        $seconds = (hrtime(true) - $started) / 1e9;
        $queries = $this->queryCount() - $queries;

        $messages = \count($this->syncMessages(QueueName::BULK));
        $batches = (int) ceil(($count + 1) / 200);
        fwrite(\STDERR, \sprintf(
            "\nfull contact reindex: %d customers, %.2f s, %d queries (%.1f per batch of 200), %d bulk messages, peak memory %d MB, 0 HTTP requests: %s\n",
            $count + 1,
            $seconds,
            $queries,
            $queries / $batches,
            $messages,
            memory_get_peak_usage(true) / 1048576,
            $this->activeCampaign->requests === [] ? 'yes' : 'no',
        ));

        static::assertSame([], $this->activeCampaign->requests);
        static::assertSame([], $this->syncMessages(QueueName::LIVE));
        $this->tearDownIndexing();
    }
}
