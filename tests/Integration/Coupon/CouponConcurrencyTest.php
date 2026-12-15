<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Coupon;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStore;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponSource;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignInput;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Promotion\Util\PromotionCodeService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reservations of two workers on separate database connections, with committed data (no test
 * transaction): a code that another worker is reserving is skipped without waiting, a code is never
 * given twice, and the same person never holds two active codes of a campaign.
 */
#[CoversClass(AssignmentStore::class)]
final class CouponConcurrencyTest extends TestCase
{
    use ConnectionTestBehaviour;
    use KernelTestBehaviour;

    private ?Connection $other = null;

    private ?string $connectionId = null;

    private ?string $promotionId = null;

    protected function tearDown(): void
    {
        if ($this->other !== null && $this->other->isTransactionActive()) {
            $this->other->rollBack();
        }
        $this->other?->close();
        if ($this->connectionId !== null) {
            $this->db()->executeStatement('DELETE FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        }
        if ($this->promotionId !== null) {
            $this->db()->executeStatement('DELETE FROM `promotion` WHERE `id` = ?', [Uuid::fromHexToBytes($this->promotionId)]);
        }
    }

    public function testACodeBeingReservedElsewhereIsSkippedWithoutWaitingAndNeverGivenTwice(): void
    {
        $campaign = $this->campaignWithCodes(1);
        $store = new AssignmentStore($this->db());
        $other = $this->otherConnection();

        // worker B holds the only free code in an open transaction
        $other->beginTransaction();
        $locked = $other->fetchOne(
            'SELECT `id` FROM `promotion_individual_code` WHERE `promotion_id` = ? AND `payload` IS NULL LIMIT 1 FOR UPDATE',
            [Uuid::fromHexToBytes((string) $this->promotionId)],
        );
        static::assertIsString($locked);

        $started = microtime(true);
        $outcome = $store->reserve($campaign, hash('sha256', 'a'), null, null, CouponSource::Cli, null, new \DateTimeImmutable());
        static::assertNull($outcome->assignment, 'worker A finds no free code');
        static::assertLessThan(5.0, microtime(true) - $started, 'without waiting for the lock');

        $other->insert(AssignmentStore::TABLE, [
            'id' => Uuid::randomBytes(),
            'campaign_id' => Uuid::fromHexToBytes($campaign->id),
            'promotion_individual_code_id' => $locked,
            'code' => 'B',
            'email_hash' => hash('sha256', 'b'),
            'source' => 'cli',
            'status' => 'reserved',
            'created_at' => '2026-12-01 00:00:00.000',
        ]);
        $other->commit();

        static::assertNull($store->reserve($campaign, hash('sha256', 'a'), null, null, CouponSource::Cli, null, new \DateTimeImmutable())->assignment, 'one winner, the other is exhausted');
        static::assertSame(1, $this->countRows('SELECT COUNT(*) FROM `activecampaign_coupon_assignment` WHERE `campaign_id` = ?', [Uuid::fromHexToBytes($campaign->id)]));
    }

    public function testTheSamePersonGetsTheCodeOfTheParallelRequest(): void
    {
        $campaign = $this->campaignWithCodes(2);
        $hash = hash('sha256', 'same-person');
        $winner = (new AssignmentStore($this->otherConnection()))->reserve($campaign, $hash, '7', null, CouponSource::Webhook, null, new \DateTimeImmutable());
        static::assertNotNull($winner->assignment);

        // the second request did not see the first one when it started and reserves as well
        $outcome = (new AssignmentStore($this->db()))->reserve($campaign, $hash, '7', null, CouponSource::Form, null, new \DateTimeImmutable());

        static::assertTrue($outcome->existing);
        static::assertSame($winner->assignment->code, $outcome->assignment?->code);
        static::assertSame(1, $this->countRows('SELECT COUNT(*) FROM `activecampaign_coupon_assignment` WHERE `campaign_id` = ?', [Uuid::fromHexToBytes($campaign->id)]));
        static::assertSame(1, (new AssignmentStore($this->db()))->freeCodes((string) $this->promotionId), 'the other code stays free');
    }

    private function campaignWithCodes(int $codes): CouponCampaign
    {
        $host = 'concurrency-' . substr(Uuid::randomHex(), 0, 8) . '.api-us1.com';
        FakeActiveCampaign::install(static::getContainer())->account($host, 'token-of-the-concurrency-test-000');
        $this->connectionId = $this->saveConnection(['apiUrl' => 'https://' . $host, 'apiKey' => 'token-of-the-concurrency-test-000', 'salesChannelIds' => []]);
        $this->promotionId = Uuid::randomHex();
        $repository = static::getContainer()->get('promotion.repository');
        static::assertInstanceOf(EntityRepository::class, $repository);
        $repository->create([[
            'id' => $this->promotionId,
            'name' => 'Concurrency',
            'active' => true,
            'useCodes' => true,
            'useIndividualCodes' => true,
            'individualCodePattern' => 'CC-%s%s%s%s%s-' . strtoupper(substr($this->promotionId, 0, 4)),
        ]], Context::createDefaultContext());
        $service = static::getContainer()->get(PromotionCodeService::class);
        static::assertInstanceOf(PromotionCodeService::class, $service);
        $service->addIndividualCodes($this->promotionId, $codes, Context::createDefaultContext());

        ['input' => $input] = CampaignInput::fromArray(['key' => 'race', 'name' => 'Race', 'promotionId' => $this->promotionId, 'fieldId' => 1]);
        static::assertNotNull($input);
        $store = static::getContainer()->get(CouponCampaignStore::class);
        static::assertInstanceOf(CouponCampaignStore::class, $store);
        $campaign = $store->find($store->save($this->connectionId, $input, null, new \DateTimeImmutable()));
        static::assertNotNull($campaign);

        return $campaign;
    }

    private function otherConnection(): Connection
    {
        return $this->other ??= DriverManager::getConnection($this->db()->getParams());
    }
}
