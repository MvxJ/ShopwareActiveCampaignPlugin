<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Migration\Migration1798156800AddFormDoubleOptInMail;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Removes the double opt-in mail of CMS forms: every flow on the plugin's event (sequences cascade),
 * the mail templates of the type (translations and media cascade) and the type itself.
 */
final readonly class FormMailCleaner implements UninstallCleanerInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function clean(UninstallContext $context): void
    {
        $this->connection->executeStatement('DELETE FROM `flow` WHERE `event_name` = ?', [Migration1798156800AddFormDoubleOptInMail::EVENT_NAME]);
        $typeId = $this->connection->fetchOne('SELECT `id` FROM `mail_template_type` WHERE `technical_name` = ?', [Migration1798156800AddFormDoubleOptInMail::TEMPLATE_TYPE]);
        if (!\is_string($typeId)) {
            return;
        }
        $this->connection->executeStatement('DELETE FROM `mail_template` WHERE `mail_template_type_id` = ?', [$typeId]);
        $this->connection->executeStatement('DELETE FROM `mail_template_type` WHERE `id` = ?', [$typeId]);
    }

    public function getPriority(): int
    {
        return 0;
    }
}
