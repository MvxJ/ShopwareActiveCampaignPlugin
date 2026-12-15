<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Product alerts ("notify me" when a product is back in stock or cheaper):
 *
 *  - activecampaign_product_alert: one subscription per person, product, sales channel and type.
 *    `active_key` is the keyed e-mail hash while the alert is open (pending or active), so a repeated
 *    subscribe finds the open row instead of adding one;
 *  - activecampaign_product_alert_state: last seen availability and price of the products somebody
 *    waits for, per sales channel and currency (the reference of the price drop);
 *  - the connection's settings column, and the double opt-in mail template type with its default
 *    template (en-GB, de-DE) and flow, like the form double opt-in (removed again by the uninstall,
 *    Lifecycle\Uninstall\FormMailCleaner).
 */
final class Migration1799193600AddProductAlerts extends MigrationStep
{
    public const TEMPLATE_TYPE = 'mvx_active_campaign_product_alert_double_opt_in';
    public const EVENT_NAME = 'mvx_active_campaign.product_alert.double_opt_in';
    public const FLOW_NAME = 'ActiveCampaign product alert double opt-in';

    private const CONTENT = [
        'en-GB' => [
            'typeName' => 'ActiveCampaign product alert: double opt-in',
            'subject' => 'Please confirm your product alert',
            'html' => '<div style="font-family:arial; font-size:12px;">
<p>Hello,</p>
<p>you asked {{ salesChannel.translated.name }} to tell you {% if alertType == "price_drop" %}when the price of "{{ productName }}" drops{% else %}when "{{ productName }}" is back in stock{% endif %}.</p>
<p>Please confirm with this link:<br><a href="{{ url }}">Confirm product alert</a></p>
<p>If you did not request this, please ignore this e-mail. Without your confirmation you will not hear from us.</p>
</div>',
            'plain' => 'Hello,

you asked {{ salesChannel.translated.name }} to tell you {% if alertType == "price_drop" %}when the price of "{{ productName }}" drops{% else %}when "{{ productName }}" is back in stock{% endif %}.

Please confirm with this link:
{{ url }}

If you did not request this, please ignore this e-mail. Without your confirmation you will not hear from us.',
        ],
        'de-DE' => [
            'typeName' => 'ActiveCampaign-Produktbenachrichtigung: Double-Opt-in',
            'subject' => 'Bitte bestätigen Sie Ihre Produktbenachrichtigung',
            'html' => '<div style="font-family:arial; font-size:12px;">
<p>Hallo,</p>
<p>Sie möchten von {{ salesChannel.translated.name }} benachrichtigt werden, {% if alertType == "price_drop" %}wenn der Preis von „{{ productName }}“ sinkt{% else %}sobald „{{ productName }}“ wieder verfügbar ist{% endif %}.</p>
<p>Bitte bestätigen Sie über diesen Link:<br><a href="{{ url }}">Benachrichtigung bestätigen</a></p>
<p>Falls Sie das nicht angefordert haben, ignorieren Sie diese E-Mail bitte. Ohne Ihre Bestätigung erhalten Sie keine Nachricht von uns.</p>
</div>',
            'plain' => 'Hallo,

Sie möchten von {{ salesChannel.translated.name }} benachrichtigt werden, {% if alertType == "price_drop" %}wenn der Preis von „{{ productName }}“ sinkt{% else %}sobald „{{ productName }}“ wieder verfügbar ist{% endif %}.

Bitte bestätigen Sie über diesen Link:
{{ url }}

Falls Sie das nicht angefordert haben, ignorieren Sie diese E-Mail bitte. Ohne Ihre Bestätigung erhalten Sie keine Nachricht von uns.',
        ],
    ];

    public function getCreationTimestamp(): int
    {
        return 1799193600;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_product_alert` (
                `id` BINARY(16) NOT NULL,
                `connection_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NOT NULL,
                `product_id` BINARY(16) NOT NULL,
                `product_version_id` BINARY(16) NOT NULL,
                `type` VARCHAR(16) NOT NULL,
                `email` VARCHAR(255) NOT NULL,
                `email_hash` CHAR(64) NOT NULL,
                `customer_id` BINARY(16) NULL,
                `language_id` BINARY(16) NOT NULL,
                `currency_id` BINARY(16) NOT NULL,
                `price_at_subscription` DECIMAL(15, 4) NULL,
                `target_price` DECIMAL(15, 4) NULL,
                `status` VARCHAR(16) NOT NULL,
                `active_key` CHAR(64) GENERATED ALWAYS AS (IF(`status` IN ('pending', 'active'), `email_hash`, NULL)) STORED,
                `confirm_token_hash` CHAR(64) NULL,
                `marketing_consent` TINYINT(1) NOT NULL DEFAULT 0,
                `source` VARCHAR(16) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `confirmed_at` DATETIME(3) NULL,
                `notified_at` DATETIME(3) NULL,
                `expires_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.activecampaign_product_alert.active_key` (`type`, `product_id`, `sales_channel_id`, `active_key`),
                KEY `idx.activecampaign_product_alert.product` (`product_id`, `sales_channel_id`, `status`),
                KEY `idx.activecampaign_product_alert.email_hash` (`email_hash`),
                KEY `idx.activecampaign_product_alert.status` (`status`, `expires_at`),
                CONSTRAINT `fk.activecampaign_product_alert.connection_id` FOREIGN KEY (`connection_id`)
                    REFERENCES `activecampaign_connection` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_product_alert.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_product_alert.product_id` FOREIGN KEY (`product_id`, `product_version_id`)
                    REFERENCES `product` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.activecampaign_product_alert.customer_id` FOREIGN KEY (`customer_id`)
                    REFERENCES `customer` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `activecampaign_product_alert_state` (
                `product_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NOT NULL,
                `currency_id` BINARY(16) NOT NULL,
                `available` TINYINT(1) NOT NULL DEFAULT 0,
                `reference_price` DECIMAL(15, 4) NULL,
                `last_price` DECIMAL(15, 4) NULL,
                `available_since` DATETIME(3) NULL,
                `last_back_in_stock_at` DATETIME(3) NULL,
                `updated_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`product_id`, `sales_channel_id`, `currency_id`),
                KEY `idx.activecampaign_product_alert_state.sales_channel_id` (`sales_channel_id`),
                CONSTRAINT `fk.activecampaign_product_alert_state.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        if (!$this->hasColumn($connection, 'activecampaign_connection', 'product_alert_settings')) {
            $connection->executeStatement('ALTER TABLE `activecampaign_connection` ADD COLUMN `product_alert_settings` JSON NULL');
        }

        $this->addMail($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function addMail(Connection $connection): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $languages = $this->languages($connection);

        $typeId = $connection->fetchOne('SELECT `id` FROM `mail_template_type` WHERE `technical_name` = ?', [self::TEMPLATE_TYPE]);
        if (!\is_string($typeId)) {
            $typeId = Uuid::randomBytes();
            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => self::TEMPLATE_TYPE,
                'available_entities' => json_encode(['salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
            foreach ($languages as $languageId => $locale) {
                $connection->insert('mail_template_type_translation', [
                    'mail_template_type_id' => $typeId,
                    'language_id' => $languageId,
                    'name' => self::CONTENT[$locale]['typeName'],
                    'created_at' => $now,
                ]);
            }
        }

        $templateId = $connection->fetchOne('SELECT `id` FROM `mail_template` WHERE `mail_template_type_id` = ? LIMIT 1', [$typeId]);
        if (!\is_string($templateId)) {
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template', [
                'id' => $templateId,
                'mail_template_type_id' => $typeId,
                'system_default' => 1,
                'created_at' => $now,
            ]);
            foreach ($languages as $languageId => $locale) {
                $connection->insert('mail_template_translation', [
                    'mail_template_id' => $templateId,
                    'language_id' => $languageId,
                    'sender_name' => '{{ salesChannel.translated.name }}',
                    'subject' => self::CONTENT[$locale]['subject'],
                    'content_html' => self::CONTENT[$locale]['html'],
                    'content_plain' => self::CONTENT[$locale]['plain'],
                    'created_at' => $now,
                ]);
            }
        }

        if ($connection->fetchOne('SELECT 1 FROM `flow` WHERE `event_name` = ?', [self::EVENT_NAME]) === false) {
            $flowId = Uuid::randomBytes();
            $connection->insert('flow', [
                'id' => $flowId,
                'name' => self::FLOW_NAME,
                'event_name' => self::EVENT_NAME,
                'priority' => 1,
                'active' => 1,
                'invalid' => 0,
                'created_at' => $now,
            ]);
            $connection->insert('flow_sequence', [
                'id' => Uuid::randomBytes(),
                'flow_id' => $flowId,
                'action_name' => 'action.mail.send',
                'config' => json_encode([
                    'recipient' => ['type' => 'default', 'data' => []],
                    'mailTemplateId' => Uuid::fromBytesToHex($templateId),
                    'documentTypeIds' => [],
                ], \JSON_THROW_ON_ERROR),
                'position' => 1,
                'display_group' => 1,
                'true_case' => 0,
                'created_at' => $now,
            ]);
            $this->registerIndexer($connection, 'flow.indexer');
        }
    }

    private function hasColumn(Connection $connection, string $table, string $column): bool
    {
        return $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
            [$table, $column],
        ) !== false;
    }

    /**
     * @return array<string, 'en-GB'|'de-DE'> language id (bytes) => content locale
     */
    private function languages(Connection $connection): array
    {
        $rows = $connection->fetchAllKeyValue(
            'SELECT `language`.`id`, `locale`.`code` FROM `language` INNER JOIN `locale` ON `locale`.`id` = `language`.`translation_code_id`',
        );
        $languages = [];
        foreach ($rows as $id => $code) {
            $id = (string) $id;
            if ($code === 'de-DE') {
                $languages[$id] = 'de-DE';
            } elseif ($code === 'en-GB' || $id === Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)) {
                $languages[$id] = 'en-GB';
            }
        }
        $languages[Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)] ??= 'en-GB';

        return $languages;
    }
}
