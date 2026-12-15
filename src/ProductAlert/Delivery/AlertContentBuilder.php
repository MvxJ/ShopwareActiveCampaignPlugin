<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Ecom\Product\ProductLineEnricher;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Ecom\Url\StorefrontUrlResolver;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Product name, URL and image in the person's language (storefront domain of the language and
 * currency), the prices and the unsubscribe link of an alert.
 */
final readonly class AlertContentBuilder
{
    public function __construct(
        private ProductLineEnricher $lines,
        private StorefrontUrlResolver $domains,
        private UnsubscribeSigner $signer,
        private Connection $connection,
    ) {
    }

    public function build(DeliverAlertMessage $message): AlertContent
    {
        $baseUrl = $this->domains->load([$message->salesChannelId])->match($message->salesChannelId, $message->languageId, $message->currencyId)['url'] ?? null;
        $line = $this->lines->enrich([$message->productId], $message->salesChannelId, $message->languageId, $baseUrl)[$message->productId] ?? null;

        return new AlertContent(
            $this->name($message->productId, $message->languageId),
            $line->productNumber ?? '',
            $line->productUrl ?? '',
            $line->imageUrl ?? '',
            AlertContent::formatPrice($message->price),
            AlertContent::formatPrice($message->oldPrice),
            RowValue::string($this->connection->fetchOne('SELECT `iso_code` FROM `currency` WHERE `id` = ?', [Uuid::fromHexToBytes($message->currencyId)])),
            $message->type,
            $message->alertId !== null && $baseUrl !== null ? $this->signer->url($message->alertId, $baseUrl) : '',
        );
    }

    /**
     * Name in the language, else the system language, else the parent's (variants).
     */
    public function name(string $productId, string $languageId): string
    {
        $name = $this->connection->fetchOne(
            'SELECT pt.`name` FROM `product` p
             INNER JOIN `product_translation` pt ON pt.`product_id` IN (p.`id`, COALESCE(p.`parent_id`, p.`id`)) AND pt.`product_version_id` = p.`version_id`
             WHERE p.`id` = :id AND p.`version_id` = :live AND pt.`language_id` IN (:language, :system) AND pt.`name` IS NOT NULL
             ORDER BY pt.`product_id` = p.`id` DESC, pt.`language_id` = :language DESC LIMIT 1',
            [
                'id' => Uuid::fromHexToBytes($productId),
                'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'language' => Uuid::fromHexToBytes($languageId),
                'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            ],
        );

        return \is_string($name) ? $name : '';
    }
}
