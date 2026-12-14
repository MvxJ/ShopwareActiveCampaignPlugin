<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Ecom;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Ecom\Product\CatalogSettingsProvider;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * The product catalog on top of EcomTestBehaviour: module and connection switch on, products of
 * the fake by "legacyConnectionId:storePrimaryId", the bodies of bulkUpsertProducts requests.
 */
trait CatalogTestBehaviour
{
    private function setUpCatalog(): void
    {
        $this->setUpEcom();
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);
        $config->set(Module::ProductCatalog->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => false, 'deepData' => true, 'abandonedCart' => false, 'productCatalog' => true]);
        $this->resetCatalog();
    }

    private function resetCatalog(): void
    {
        $this->service(CatalogSettingsProvider::class)->reset();
        $this->resetEcomSettings();
        $this->resetConnections();
    }

    /**
     * @param array<string, mixed> $values column => value
     */
    private function setCatalogOptions(array $values): void
    {
        foreach ($values as $column => $value) {
            $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `' . $column . '` = ? WHERE `id` = ?', [$value, Uuid::fromHexToBytes($this->connectionId)]);
        }
        $this->resetCatalog();
    }

    /**
     * Products of all bulkUpsertProducts requests of the last runQueue(), in order.
     *
     * @return list<array<string, mixed>>
     */
    private function upserts(?string $host = null): array
    {
        $products = [];
        foreach ($this->activeCampaign->requests as $request) {
            if ($request['path'] !== 'ecom/graphql' || ($host !== null && $request['host'] !== $host)) {
                continue;
            }
            $body = json_decode((string) $request['body'], true);
            static::assertIsArray($body);
            static::assertSame('BulkUpsertProducts', $body['operationName'] ?? null);
            $variables = $body['variables'] ?? null;
            static::assertIsArray($variables);
            static::assertIsArray($variables['products'] ?? null);
            foreach ($variables['products'] as $product) {
                static::assertIsArray($product);
                /** @var array<string, mixed> $product */
                $products[] = $product;
            }
        }

        return $products;
    }

    /**
     * The last upsert of the product.
     *
     * @return array<string, mixed>
     */
    private function upsertOf(string $productId): array
    {
        $found = null;
        foreach ($this->upserts() as $product) {
            if (($product['storePrimaryId'] ?? null) === $productId) {
                $found = $product;
            }
        }
        static::assertIsArray($found, 'no upsert of ' . $productId . ' in ' . json_encode(array_column($this->upserts(), 'storePrimaryId')));

        return $found;
    }
}
