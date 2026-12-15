<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Migration\Migration1798156800AddFormDoubleOptInMail;
use Mvx\ActiveCampaign\Migration\Migration1799193600AddProductAlerts;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Removes the double opt-in mails of CMS forms and product alerts: every flow on the plugin's events
 * (sequences cascade), the mail templates of the types (translations and media cascade) and the
 * types themselves.
 */
final readonly class FormMailCleaner implements UninstallCleanerInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    private const MAILS = [
        Migration1798156800AddFormDoubleOptInMail::EVENT_NAME => Migration1798156800AddFormDoubleOptInMail::TEMPLATE_TYPE,
        Migration1799193600AddProductAlerts::EVENT_NAME => Migration1799193600AddProductAlerts::TEMPLATE_TYPE,
    ];

    public function clean(UninstallContext $context): void
    {
        foreach (self::MAILS as $eventName => $templateType) {
            $this->connection->executeStatement('DELETE FROM `flow` WHERE `event_name` = ?', [$eventName]);
            $typeId = $this->connection->fetchOne('SELECT `id` FROM `mail_template_type` WHERE `technical_name` = ?', [$templateType]);
            if (!\is_string($typeId)) {
                continue;
            }
            $this->connection->executeStatement('DELETE FROM `mail_template` WHERE `mail_template_type_id` = ?', [$typeId]);
            $this->connection->executeStatement('DELETE FROM `mail_template_type` WHERE `id` = ?', [$typeId]);
        }
    }

    public function getPriority(): int
    {
        return 0;
    }
}
