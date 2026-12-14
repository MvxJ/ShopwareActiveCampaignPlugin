<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Dispatch;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Marketing consent of a flow target: a newsletter recipient with the e-mail in the sales channel
 * whose status is optIn or direct. A flow runs on the server without the visitor's cookie choice, so
 * this is the consent for list subscriptions and tracked events of flows (unless the merchant
 * declares another legal basis in the action).
 */
final readonly class FlowConsentChecker
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function hasConsent(FlowTarget $target): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM `newsletter_recipient` WHERE LOWER(`email`) = :email AND `sales_channel_id` = :channel AND `status` IN (\'optIn\', \'direct\') LIMIT 1',
            ['email' => $target->email, 'channel' => Uuid::fromHexToBytes($target->salesChannelId)],
        ) !== false;
    }
}
