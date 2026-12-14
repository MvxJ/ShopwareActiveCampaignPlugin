<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;

/**
 * The Ecommerce GraphQL mutation of the catalog: `bulkUpsertProducts` upserts products by
 * (storePrimaryId, legacyConnectionId) with patch semantics (only sent fields change).
 *
 * @todo sandbox: response shape (assumed: the upserted products with id and storePrimaryId), partial
 *       errors (assumed: the whole request fails), the maximum number of products per request
 */
final class ProductMutation
{
    public const OPERATION = 'BulkUpsertProducts';

    public const QUERY = 'mutation BulkUpsertProducts($products: [ProductInput]) { bulkUpsertProducts(products: $products) { id storePrimaryId } }';

    /** Internal marker of hidden payloads; keys starting with "_" are never sent. */
    public const HIDE = '_hide';

    /**
     * Payload of a product that must disappear from the catalog (inactive, not visible, filtered out
     * or deleted). @todo sandbox: whether isDeleted hides it from product blocks
     *
     * @return array{storePrimaryId: string, legacyConnectionId: int, isDeleted: true, isVisible: false, _hide: true}
     */
    public static function hidden(string $productId, int $legacyConnectionId): array
    {
        return ['storePrimaryId' => $productId, 'legacyConnectionId' => $legacyConnectionId, 'isDeleted' => true, 'isVisible' => false, self::HIDE => true];
    }

    /**
     * Payload as sent: without internal keys.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public static function input(array $payload): array
    {
        return array_filter($payload, static fn (string $key): bool => !str_starts_with($key, '_'), \ARRAY_FILTER_USE_KEY);
    }

    /**
     * Sends the products and returns the ActiveCampaign product ids by storePrimaryId.
     *
     * @param list<array<string, mixed>> $products
     *
     * @return array<string, string>
     */
    public static function send(ActiveCampaignClient $client, array $products): array
    {
        $result = $client->graphQl()->execute(self::QUERY, ['products' => array_map(self::input(...), $products)], self::OPERATION, true);
        $ids = [];
        foreach ($result->json()->objects('bulkUpsertProducts') as $product) {
            $primaryId = $product->nullableString('storePrimaryId');
            $id = $product->nullableString('id');
            if ($primaryId !== null && $id !== null) {
                $ids[strtolower($primaryId)] = $id;
            }
        }

        return $ids;
    }
}
