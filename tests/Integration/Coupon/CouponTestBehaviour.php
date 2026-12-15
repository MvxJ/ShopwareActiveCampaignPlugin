<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Coupon;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignInput;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Shopware\Core\Checkout\Promotion\Util\PromotionCodeService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Promotions with individual codes and coupon campaigns for the coupon tests. Needs
 * ConnectionTestBehaviour and IndexerTestBehaviour (connection, fake ActiveCampaign).
 */
trait CouponTestBehaviour
{
    private const FIELD_ID = 501;

    private function enableCoupons(): void
    {
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set(Module::Coupons->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'coupons' => true]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function newPromotion(int $codes = 0, string $pattern = 'CPN-%s%s%s%s%s%s', array $data = []): string
    {
        $id = Uuid::randomHex();
        $repository = static::getContainer()->get('promotion.repository');
        static::assertInstanceOf(EntityRepository::class, $repository);
        $repository->create([$data + [
            'id' => $id,
            'name' => 'Welcome ' . substr($id, 0, 6),
            'active' => true,
            'useCodes' => true,
            'useIndividualCodes' => true,
            'individualCodePattern' => $pattern . '-' . strtoupper(substr($id, 0, 4)),
            'useSetGroups' => false,
        ]], Context::createDefaultContext());
        if ($codes > 0) {
            $service = static::getContainer()->get(PromotionCodeService::class);
            static::assertInstanceOf(PromotionCodeService::class, $service);
            $service->addIndividualCodes($id, $codes, Context::createDefaultContext());
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function newCampaign(?string $promotionId, array $data = []): CouponCampaign
    {
        ['input' => $input, 'errors' => $errors] = CampaignInput::fromArray($data + [
            'key' => 'welcome',
            'name' => 'Welcome',
            'promotionId' => $promotionId,
            'fieldId' => self::FIELD_ID,
            'fieldPerstag' => 'SW_COUPON_WELCOME',
            'lowWatermark' => 0,
            'refillBatch' => 10,
        ]);
        static::assertNotNull($input, json_encode($errors, \JSON_THROW_ON_ERROR));
        $id = $this->campaigns()->save($this->connectionId, $input, null, new \DateTimeImmutable());
        $campaign = $this->campaigns()->find($id);
        static::assertNotNull($campaign);

        return $campaign;
    }

    private function campaigns(): CouponCampaignStore
    {
        $store = static::getContainer()->get(CouponCampaignStore::class);
        static::assertInstanceOf(CouponCampaignStore::class, $store);

        return $store;
    }

    /**
     * @return array<string, mixed>
     */
    private function assignmentOf(string $code): array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM `activecampaign_coupon_assignment` WHERE `code` = ?', [$code]);
        static::assertIsArray($row);

        return $row;
    }
}
