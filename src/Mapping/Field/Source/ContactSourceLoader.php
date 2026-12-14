<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Source;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Sync\Aggregate\CustomerAggregateLoader;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Loads the source values of contact records for field mappings, only for the sections the
 * mappings use (customer, billingAddress, shippingAddress, aggregate, context). Queries per batch
 * are constant: custom field types 1, customers or recipients 1, tags 1, addresses 1, aggregates 3,
 * context 4.
 *
 * Translated values (customer group, country, sales channel name) use the record's language, then
 * the sales channel's language, then the system language, so they depend on the record only.
 * Values are keyed by source path; custom fields are flattened to `<prefix>.customFields.<name>`.
 */
final readonly class ContactSourceLoader
{
    public function __construct(
        private Connection $connection,
        private CustomerAggregateLoader $aggregates,
    ) {
    }

    /**
     * @param array<string, ContactRecord> $records keyed by entity id
     * @param list<string>                 $paths   source paths the mappings read
     *
     * @return array<string, array<string, mixed>> source values keyed by entity id
     */
    public function load(array $records, string $connectionId, array $paths): array
    {
        $sections = [];
        foreach ($paths as $path) {
            $sections[strstr($path, '.', true) ?: $path] = true;
        }

        $values = array_fill_keys(array_map('strval', array_keys($records)), []);
        if ($records === [] || $sections === []) {
            return $values;
        }

        $customFieldTypes = $this->customFieldTypes($paths);
        $customers = array_filter($records, static fn (ContactRecord $record): bool => $record->isCustomer());
        $recipients = array_diff_key($records, $customers);
        $customerIds = array_map('strval', array_keys($customers));

        if (isset($sections['customer'])) {
            $this->customers($customerIds, $values);
            $this->tags($customerIds, $values);
            $this->recipients(array_map('strval', array_keys($recipients)), $values);
        }
        if (isset($sections['billingAddress']) || isset($sections['shippingAddress'])) {
            $this->addresses($customerIds, $values);
        }
        if (isset($sections['aggregate']) && $customerIds !== []) {
            $this->aggregates($customerIds, $connectionId, $values);
        }
        if (isset($sections['context'])) {
            $this->context($records, $values);
        }

        return $customFieldTypes === [] ? $values : array_map(
            static fn (array $sources): array => self::typedCustomFields($sources, $customFieldTypes),
            $values,
        );
    }

    /**
     * @param list<string>                         $ids
     * @param array<string, array<string, mixed>> $values
     */
    private function customers(array $ids, array &$values): void
    {
        if ($ids === []) {
            return;
        }
        $rows = $this->fetch(
            'SELECT LOWER(HEX(c.`id`)) AS `id`, c.`customer_number`, c.`email`, c.`first_name`, c.`last_name`, s.`salutation_key`,
                    c.`title`, c.`company`, c.`birthday`, c.`account_type`, c.`vat_ids`, c.`created_at`, c.`first_login`,
                    c.`active`, c.`guest`, c.`custom_fields`, LOWER(HEX(c.`customer_group_id`)) AS `group_id`,
                    ' . self::translated('customer_group_translation', 'customer_group_id', 'c.`customer_group_id`', 'c.`language_id`') . ' AS `group_name`
             FROM `customer` c
             LEFT JOIN `salutation` s ON s.`id` = c.`salutation_id`
             LEFT JOIN `sales_channel` sc ON sc.`id` = c.`sales_channel_id`
             WHERE c.`id` IN (:ids)',
            $ids,
        );
        foreach ($rows as $row) {
            $id = self::str($row['id']);
            if ($id === null || !isset($values[$id])) {
                continue;
            }
            $values[$id] += [
                'customer.customerNumber' => self::str($row['customer_number']),
                'customer.email' => self::str($row['email']),
                'customer.firstName' => self::str($row['first_name']),
                'customer.lastName' => self::str($row['last_name']),
                'customer.salutation' => self::str($row['salutation_key']),
                'customer.title' => self::str($row['title']),
                'customer.company' => self::str($row['company']),
                'customer.birthday' => self::date($row['birthday']),
                'customer.accountType' => self::str($row['account_type']),
                'customer.vatIds' => array_values(array_filter(self::json($row['vat_ids']), 'is_string')),
                'customer.createdAt' => self::date($row['created_at']),
                'customer.firstLogin' => self::date($row['first_login']),
                'customer.active' => (bool) $row['active'],
                'customer.guest' => (bool) $row['guest'],
                'customer.group' => self::str($row['group_name']),
                'customer.groupId' => self::str($row['group_id']),
            ] + self::customFields('customer', $row['custom_fields']);
        }
    }

    /**
     * @param list<string>                         $ids
     * @param array<string, array<string, mixed>> $values
     */
    private function tags(array $ids, array &$values): void
    {
        if ($ids === []) {
            return;
        }
        foreach ($this->fetch(
            'SELECT LOWER(HEX(ct.`customer_id`)) AS `id`, t.`name` FROM `customer_tag` ct
             INNER JOIN `tag` t ON t.`id` = ct.`tag_id` WHERE ct.`customer_id` IN (:ids) ORDER BY t.`name`',
            $ids,
        ) as $row) {
            $id = self::str($row['id']);
            $name = self::str($row['name']);
            if ($id !== null && $name !== null && isset($values[$id])) {
                $tags = \is_array($values[$id]['customer.tags'] ?? null) ? $values[$id]['customer.tags'] : [];
                $tags[] = $name;
                $values[$id]['customer.tags'] = $tags;
            }
        }
        foreach ($ids as $id) {
            if (isset($values[$id])) {
                $values[$id]['customer.tags'] ??= [];
            }
        }
    }

    /**
     * @param list<string>                         $ids
     * @param array<string, array<string, mixed>> $values
     */
    private function recipients(array $ids, array &$values): void
    {
        if ($ids === []) {
            return;
        }
        foreach ($this->fetch(
            'SELECT LOWER(HEX(nr.`id`)) AS `id`, nr.`email`, nr.`first_name`, nr.`last_name`, s.`salutation_key`, nr.`title`,
                    nr.`zip_code`, nr.`city`, nr.`street`
             FROM `newsletter_recipient` nr LEFT JOIN `salutation` s ON s.`id` = nr.`salutation_id`
             WHERE nr.`id` IN (:ids)',
            $ids,
        ) as $row) {
            $id = self::str($row['id']);
            if ($id !== null && isset($values[$id])) {
                $values[$id] += [
                    'customer.email' => self::str($row['email']),
                    'customer.firstName' => self::str($row['first_name']),
                    'customer.lastName' => self::str($row['last_name']),
                    'customer.salutation' => self::str($row['salutation_key']),
                    'customer.title' => self::str($row['title']),
                    'billingAddress.zipcode' => self::str($row['zip_code']),
                    'billingAddress.city' => self::str($row['city']),
                    'billingAddress.street' => self::str($row['street']),
                ];
            }
        }
    }

    /**
     * @param list<string>                         $ids
     * @param array<string, array<string, mixed>> $values
     */
    private function addresses(array $ids, array &$values): void
    {
        if ($ids === []) {
            return;
        }
        $select = static fn (string $kind, string $column): string => 'SELECT LOWER(HEX(c.`id`)) AS `id`, \'' . $kind . '\' AS `kind`,
                a.`street`, a.`zipcode`, a.`city`, a.`company`, a.`department`, a.`phone_number`, a.`additional_address_line1`,
                a.`additional_address_line2`, a.`custom_fields`, co.`iso` AS `country`, st.`short_code` AS `state`,
                ' . self::translated('country_translation', 'country_id', 'a.`country_id`', 'c.`language_id`') . ' AS `country_name`
            FROM `customer` c
            INNER JOIN `customer_address` a ON a.`id` = c.`' . $column . '`
            LEFT JOIN `sales_channel` sc ON sc.`id` = c.`sales_channel_id`
            LEFT JOIN `country` co ON co.`id` = a.`country_id`
            LEFT JOIN `country_state` st ON st.`id` = a.`country_state_id`
            WHERE c.`id` IN (:ids)';

        foreach ($this->fetch(
            $select('billingAddress', 'default_billing_address_id') . ' UNION ALL ' . $select('shippingAddress', 'default_shipping_address_id'),
            $ids,
        ) as $row) {
            $id = self::str($row['id']);
            $prefix = self::str($row['kind']) ?? '';
            if ($id === null || !isset($values[$id])) {
                continue;
            }
            $values[$id] += [
                $prefix . '.street' => self::str($row['street']),
                $prefix . '.zipcode' => self::str($row['zipcode']),
                $prefix . '.city' => self::str($row['city']),
                $prefix . '.country' => self::str($row['country']),
                $prefix . '.countryName' => self::str($row['country_name']),
                $prefix . '.state' => self::str($row['state']),
                $prefix . '.company' => self::str($row['company']),
                $prefix . '.department' => self::str($row['department']),
                $prefix . '.phoneNumber' => self::str($row['phone_number']),
                $prefix . '.additionalAddressLine1' => self::str($row['additional_address_line1']),
                $prefix . '.additionalAddressLine2' => self::str($row['additional_address_line2']),
            ] + self::customFields($prefix, $row['custom_fields']);
        }
    }

    /**
     * @param list<string>                         $ids
     * @param array<string, array<string, mixed>> $values
     */
    private function aggregates(array $ids, string $connectionId, array &$values): void
    {
        $channels = array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`sales_channel_id`)) FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = ?',
            [Uuid::fromHexToBytes($connectionId)],
        ), 'is_string'));

        foreach ($this->aggregates->load($ids, $channels) as $id => $aggregates) {
            if (isset($values[$id])) {
                $values[$id] += [
                    'aggregate.orderCount' => $aggregates->orderCount,
                    'aggregate.lifetimeValue' => new Cents($aggregates->lifetimeValue),
                    'aggregate.averageOrderValue' => new Cents($aggregates->averageOrderValue),
                    'aggregate.lastOrderDate' => $aggregates->lastOrderDate,
                    'aggregate.favouriteCategoryName' => $aggregates->favouriteCategoryName,
                ];
            }
        }
    }

    /**
     * @param array<string, ContactRecord>         $records
     * @param array<string, array<string, mixed>> $values
     */
    private function context(array $records, array &$values): void
    {
        $channelIds = array_values(array_unique(array_map(static fn (ContactRecord $record): string => $record->salesChannelId, $records)));
        $channels = [];
        foreach ($this->fetch(
            'SELECT LOWER(HEX(sc.`id`)) AS `id`, LOWER(HEX(sc.`language_id`)) AS `language`, cur.`iso_code`
             FROM `sales_channel` sc LEFT JOIN `currency` cur ON cur.`id` = sc.`currency_id` WHERE sc.`id` IN (:ids)',
            $channelIds,
        ) as $row) {
            $channels[(string) self::str($row['id'])] = ['language' => self::str($row['language']), 'currency' => self::str($row['iso_code'])];
        }

        $names = [];
        foreach ($this->fetch(
            'SELECT LOWER(HEX(`sales_channel_id`)) AS `id`, LOWER(HEX(`language_id`)) AS `language`, `name`
             FROM `sales_channel_translation` WHERE `sales_channel_id` IN (:ids)',
            $channelIds,
        ) as $row) {
            $names[(string) self::str($row['id'])][(string) self::str($row['language'])] = self::str($row['name']);
        }

        $domains = [];
        foreach ($this->fetch(
            'SELECT LOWER(HEX(`sales_channel_id`)) AS `id`, LOWER(HEX(`language_id`)) AS `language`, `url`
             FROM `sales_channel_domain` WHERE `sales_channel_id` IN (:ids) ORDER BY `created_at`, `url`',
            $channelIds,
        ) as $row) {
            $domains[(string) self::str($row['id'])][] = ['language' => self::str($row['language']), 'url' => self::str($row['url'])];
        }

        $languageIds = [Defaults::LANGUAGE_SYSTEM];
        foreach ($records as $record) {
            $languageIds[] = $record->languageId ?? $channels[$record->salesChannelId]['language'] ?? Defaults::LANGUAGE_SYSTEM;
        }
        $languages = [];
        foreach ($this->fetch(
            'SELECT LOWER(HEX(l.`id`)) AS `id`, l.`name`, loc.`code` FROM `language` l
             LEFT JOIN `locale` loc ON loc.`id` = l.`locale_id` WHERE l.`id` IN (:ids)',
            array_values(array_unique(array_filter($languageIds))),
        ) as $row) {
            $languages[(string) self::str($row['id'])] = ['name' => self::str($row['name']), 'locale' => self::str($row['code'])];
        }

        foreach ($records as $entityId => $record) {
            $channel = $channels[$record->salesChannelId] ?? ['language' => null, 'currency' => null];
            $languageId = $record->languageId ?? $channel['language'] ?? Defaults::LANGUAGE_SYSTEM;
            $url = null;
            foreach ($domains[$record->salesChannelId] ?? [] as $domain) {
                if ($url === null || $domain['language'] === $languageId) {
                    $url = $domain['url'];
                    if ($domain['language'] === $languageId) {
                        break;
                    }
                }
            }
            $url = $url === null ? null : rtrim($url, '/');
            $channelNames = $names[$record->salesChannelId] ?? [];

            $values[(string) $entityId] += [
                'context.salesChannelId' => $record->salesChannelId,
                'context.salesChannelName' => $channelNames[$languageId] ?? $channelNames[(string) $channel['language']] ?? $channelNames[Defaults::LANGUAGE_SYSTEM] ?? null,
                'context.languageLocale' => $languages[$languageId]['locale'] ?? null,
                'context.languageName' => $languages[$languageId]['name'] ?? null,
                'context.currencyIso' => $channel['currency'],
                'context.storefrontUrl' => $url,
                'context.cartUrl' => $url === null ? null : $url . '/checkout/cart',
                'context.accountUrl' => $url === null ? null : $url . '/account',
            ];
        }
    }

    /**
     * Shopware types of the custom fields the paths read (one query): the DAL stores bools as 1/0.
     *
     * @param list<string> $paths
     *
     * @return array<string, string> path => custom field type
     */
    private function customFieldTypes(array $paths): array
    {
        $names = [];
        foreach ($paths as $path) {
            $parsed = CustomFieldCatalog::parsePath($path);
            if ($parsed !== null) {
                $names[$parsed['name']][] = $path;
            }
        }
        if ($names === []) {
            return [];
        }

        $types = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `name`, `type` FROM `custom_field` WHERE `name` IN (:names)',
            ['names' => array_map('strval', array_keys($names))],
            ['names' => ArrayParameterType::STRING],
        ) as $row) {
            foreach ($names[(string) self::str($row['name'])] ?? [] as $path) {
                $types[$path] = (string) self::str($row['type']);
            }
        }

        return $types;
    }

    /**
     * @param array<string, mixed>  $sources
     * @param array<string, string> $types
     *
     * @return array<string, mixed>
     */
    private static function typedCustomFields(array $sources, array $types): array
    {
        foreach ($types as $path => $type) {
            $value = $sources[$path] ?? null;
            if ($value === null || \is_array($value)) {
                continue;
            }
            $sources[$path] = match ($type) {
                'bool', 'checkbox', 'switch' => \is_string($value) ? !\in_array(strtolower($value), ['', '0', 'false'], true) : (bool) $value,
                'int' => is_numeric($value) ? (int) $value : $value,
                'float' => is_numeric($value) ? (float) $value : $value,
                default => $value,
            };
        }

        return $sources;
    }

    /**
     * Translated column of the record's language, then the sales channel's (alias sc), then the
     * system language.
     */
    private static function translated(string $table, string $foreignKey, string $id, string $language): string
    {
        $query = static fn (string $languageId): string => '(SELECT t.`name` FROM `' . $table . '` t WHERE t.`' . $foreignKey . '` = ' . $id
            . ' AND t.`language_id` = ' . $languageId . ' LIMIT 1)';

        return 'COALESCE(' . $query($language) . ', ' . $query('sc.`language_id`') . ', ' . $query('UNHEX(\'' . Defaults::LANGUAGE_SYSTEM . '\')') . ')';
    }

    /**
     * @param list<string> $ids
     *
     * @return list<array<string, mixed>>
     */
    private function fetch(string $sql, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->connection->fetchAllAssociative($sql, ['ids' => Uuid::fromHexToBytesList($ids)], ['ids' => ArrayParameterType::BINARY]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function customFields(string $prefix, mixed $json): array
    {
        $values = [];
        foreach (self::json($json) as $name => $value) {
            $values[$prefix . '.customFields.' . $name] = $value;
        }

        return $values;
    }

    /**
     * @return array<mixed>
     */
    private static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }

    private static function str(mixed $value): ?string
    {
        if (!\is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
    }
}
