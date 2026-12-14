<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Customer;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\Consent\NewsletterConsent;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettingsProvider;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadDraft;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * DeepData e-commerce customer of a Shopware customer (guests included: Shopware creates a guest
 * customer for every guest checkout). Payload `{connectionid, externalid, email, acceptsMarketing}`;
 * the external id is the customer id, acceptsMarketing is the newsletter consent of the customer's
 * address in its sales channel (direct or optIn). One query per batch.
 */
final readonly class EcomCustomerBuilder implements PayloadBuilderInterface
{
    public function __construct(
        private Connection $connection,
        private EcomSettingsProvider $settings,
    ) {
    }

    public function entity(): SyncEntity
    {
        return SyncEntity::Customer;
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::EcomCustomer;
    }

    public function module(): Module
    {
        return Module::DeepData;
    }

    public function build(array $entityIds, ConnectionEntity $connection, Context $context): array
    {
        if ($entityIds === []) {
            return [];
        }
        $deepDataConnectionId = $this->settings->forConnection($connection->getId())->deepDataConnectionId;

        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(c.`id`)) AS `id`, LOWER(HEX(c.`sales_channel_id`)) AS `channel`, c.`email`,
                (SELECT nr.`status` FROM `newsletter_recipient` nr WHERE nr.`email` = c.`email` AND nr.`sales_channel_id` = c.`sales_channel_id`
                    ORDER BY nr.`created_at` DESC LIMIT 1) AS `newsletter`
             FROM `customer` c WHERE c.`id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($entityIds)],
            ['ids' => ArrayParameterType::BINARY],
        );

        $results = [];
        foreach ($rows as $row) {
            $id = RowValue::string($row['id']);
            $email = mb_strtolower(trim(\is_string($row['email']) ? $row['email'] : ''));
            $results[$id] = match (true) {
                $email === '' => new SkipReason(SkipReason::NO_EMAIL),
                $deepDataConnectionId === null => new SkipReason(SkipReason::NO_DEEP_DATA_CONNECTION),
                default => new PayloadDraft(RowValue::string($row['channel']), self::payload(
                    $deepDataConnectionId,
                    $id,
                    $email,
                    NewsletterConsent::fromStatus(\is_string($row['newsletter']) ? $row['newsletter'] : null) === NewsletterConsent::Granted,
                )),
            };
        }

        return $results;
    }

    /**
     * @return array{connectionid: int, externalid: string, email: string, acceptsMarketing: bool}
     */
    public static function payload(int $deepDataConnectionId, string $customerId, string $email, bool $acceptsMarketing): array
    {
        return [
            'connectionid' => $deepDataConnectionId,
            'externalid' => $customerId,
            'email' => $email,
            'acceptsMarketing' => $acceptsMarketing,
        ];
    }
}
