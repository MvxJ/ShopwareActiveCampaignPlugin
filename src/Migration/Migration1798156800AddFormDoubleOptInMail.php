<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Double opt-in of CMS forms: the mail template type and its default template (en-GB, de-DE) and a
 * flow "send mail" on the event mvx_active_campaign.form.double_opt_in, like the core flow of
 * newsletter.register. Merchants may edit both. Idempotent (nothing is added twice); the uninstall
 * removes them again (Lifecycle\Uninstall\FormMailCleaner). Plain SQL that runs on 6.6 and 6.7
 * (6.7 adds mail_template.was_modified_by_user with a default).
 */
final class Migration1798156800AddFormDoubleOptInMail extends MigrationStep
{
    public const TEMPLATE_TYPE = 'mvx_active_campaign_form_double_opt_in';
    public const EVENT_NAME = 'mvx_active_campaign.form.double_opt_in';
    public const FLOW_NAME = 'ActiveCampaign form double opt-in';

    private const CONTENT = [
        'en-GB' => [
            'typeName' => 'ActiveCampaign form: double opt-in',
            'subject' => 'Please confirm your subscription',
            'html' => '<div style="font-family:arial; font-size:12px;">
<p>Hello,</p>
<p>thank you for your interest{% if formTitle %} in "{{ formTitle }}"{% endif %} at {{ salesChannel.translated.name }}.</p>
<p>Please confirm your subscription with this link:<br><a href="{{ url }}">Confirm subscription</a></p>
<p>If you did not request this, please ignore this e-mail. Without your confirmation your data will not be passed on.</p>
</div>',
            'plain' => 'Hello,

thank you for your interest{% if formTitle %} in "{{ formTitle }}"{% endif %} at {{ salesChannel.translated.name }}.

Please confirm your subscription with this link:
{{ url }}

If you did not request this, please ignore this e-mail. Without your confirmation your data will not be passed on.',
        ],
        'de-DE' => [
            'typeName' => 'ActiveCampaign-Formular: Double-Opt-in',
            'subject' => 'Bitte bestätigen Sie Ihre Anmeldung',
            'html' => '<div style="font-family:arial; font-size:12px;">
<p>Hallo,</p>
<p>vielen Dank für Ihr Interesse{% if formTitle %} an „{{ formTitle }}“{% endif %} bei {{ salesChannel.translated.name }}.</p>
<p>Bitte bestätigen Sie Ihre Anmeldung über diesen Link:<br><a href="{{ url }}">Anmeldung bestätigen</a></p>
<p>Falls Sie sich nicht angemeldet haben, ignorieren Sie diese E-Mail bitte. Ohne Ihre Bestätigung werden Ihre Daten nicht weitergegeben.</p>
</div>',
            'plain' => 'Hallo,

vielen Dank für Ihr Interesse{% if formTitle %} an „{{ formTitle }}“{% endif %} bei {{ salesChannel.translated.name }}.

Bitte bestätigen Sie Ihre Anmeldung über diesen Link:
{{ url }}

Falls Sie sich nicht angemeldet haben, ignorieren Sie diese E-Mail bitte. Ohne Ihre Bestätigung werden Ihre Daten nicht weitergegeben.',
        ],
    ];

    public function getCreationTimestamp(): int
    {
        return 1798156800;
    }

    public function update(Connection $connection): void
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

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * Languages to write: English and German (by locale) and the system default language.
     *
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
