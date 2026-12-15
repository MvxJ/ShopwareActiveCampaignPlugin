<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Detect;

use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomConnection;

/**
 * Data driven signatures of other e-commerce integrations and of the contact fields they keep.
 * Detection is a heuristic: an unknown integration is still offered (as "other"), and the merchant
 * always picks the DeepData connection to adopt.
 *
 * @todo sandbox: real `service` values, connection names and field personalization tags of
 *       Mothership, Automation People and the ActiveCampaign app for Shopware
 */
final class KnownIntegrations
{
    public const OTHER = 'other';

    /**
     * key => label and lower-case patterns searched in the service, name and link of a DeepData
     * connection and in the personalization tags of fields.
     *
     * @var array<string, array{label: string, patterns: list<string>}>
     */
    public const INTEGRATIONS = [
        'mothership' => ['label' => 'Mothership', 'patterns' => ['mothership']],
        'automation_people' => ['label' => 'Automation People', 'patterns' => ['automation people', 'automationpeople', 'automation-people', 'automation_people']],
        'shopware' => ['label' => 'Shopware (other integration)', 'patterns' => ['shopware']],
        'woocommerce' => ['label' => 'WooCommerce', 'patterns' => ['woocommerce', 'woo commerce']],
        'magento' => ['label' => 'Magento', 'patterns' => ['magento']],
        'shopify' => ['label' => 'Shopify', 'patterns' => ['shopify']],
    ];

    /**
     * Contact fields of shop integrations: pattern of the normalised title or personalization tag
     * (lower case, only letters and digits) => source path of the plugin (null: no source, the field
     * stays as it is). The first match wins.
     *
     * @var list<array{string, string|null}>
     */
    public const FIELD_PATTERNS = [
        ['/(last|latest|recent)(order|purchase)(date|at)?/', 'aggregate.lastOrderDate'],
        ['/(totalspent|totalrevenue|lifetimevalue|ltv|totalordervalue|clv)/', 'aggregate.lifetimeValue'],
        ['/(averageorder|aov|avgorder)/', 'aggregate.averageOrderValue'],
        ['/(ordercount|totalorders|numberoforders|ordersnumber|orderstotal)/', 'aggregate.orderCount'],
        ['/(favou?ritecategor)/', 'aggregate.favouriteCategoryName'],
        ['/(abandonedcart|cart|basket)(url|link)/', 'context.cartUrl'],
        ['/(abandonedcart|cart|basket)/', null],
        ['/customer(number|no|id)$/', 'customer.customerNumber'],
        ['/customergroup/', 'customer.group'],
        ['/(birthday|birthdate|dateofbirth)/', 'customer.birthday'],
        ['/(shopurl|storeurl|storefronturl|shoplink|storelink)/', 'context.storefrontUrl'],
        ['/(saleschannel|storename|shopname)/', 'context.salesChannelName'],
        ['/(shoplanguage|customerlanguage|locale)/', 'context.languageLocale'],
        ['/(lastproduct|lastpurchased|productname|productimage|producturl|couponcode)/', null],
    ];

    /**
     * @return string key of INTEGRATIONS or OTHER
     */
    public static function identify(EcomConnection $connection): string
    {
        $link = \is_string($connection->raw['linkUrl'] ?? null) ? $connection->raw['linkUrl'] : '';

        return self::match(mb_strtolower($connection->service . ' ' . $connection->name . ' ' . $link)) ?? self::OTHER;
    }

    public static function label(string $key): string
    {
        return self::INTEGRATIONS[$key]['label'] ?? 'Other integration';
    }

    /**
     * Whether the field looks like one an e-commerce integration keeps, and the source the plugin can
     * feed it from.
     *
     * @return array{shop: bool, source: string|null, integration: string|null}
     */
    public static function field(string $title, string $perstag): array
    {
        $integration = self::match(mb_strtolower($title . ' ' . $perstag));
        foreach ([self::normalise($perstag), self::normalise($title)] as $text) {
            if ($text === '') {
                continue;
            }
            foreach (self::FIELD_PATTERNS as [$pattern, $source]) {
                if (preg_match($pattern, $text) === 1) {
                    return ['shop' => true, 'source' => $source, 'integration' => $integration];
                }
            }
        }

        return ['shop' => $integration !== null, 'source' => null, 'integration' => $integration];
    }

    public static function normalise(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($text));
    }

    private static function match(string $text): ?string
    {
        foreach (self::INTEGRATIONS as $key => $integration) {
            foreach ($integration['patterns'] as $pattern) {
                if (str_contains($text, $pattern)) {
                    return $key;
                }
            }
        }

        return null;
    }

    private function __construct()
    {
    }
}
