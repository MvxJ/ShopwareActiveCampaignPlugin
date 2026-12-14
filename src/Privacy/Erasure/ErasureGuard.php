<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Sync\Payload\ActiveCampaignPayloadBuiltEvent;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps erased people out of ActiveCampaign: every payload (contact, e-commerce customer, order,
 * abandoned cart, CRM account and deal, custom object record) whose e-mail address is on the erasure list of the connection
 * is skipped with the code "erased", unless the relationship is new: the record was created after the
 * erasure, or the address gave newsletter consent after it.
 *
 * Runs last, after the listeners of other extensions changed the payload.
 */
final readonly class ErasureGuard implements EventSubscriberInterface
{
    private const TABLES = [
        'customer' => 'customer',
        'newsletter_recipient' => 'newsletter_recipient',
        'order' => 'order',
        'customer_wishlist_product' => 'customer_wishlist_product',
        'product_review' => 'product_review',
    ];

    public function __construct(
        private ErasureStore $erasures,
        private Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ActiveCampaignPayloadBuiltEvent::class => ['onPayloadBuilt', -1000]];
    }

    public function onPayloadBuilt(ActiveCampaignPayloadBuiltEvent $event): void
    {
        if ($event->getSkipReason() !== null) {
            return;
        }
        $email = self::email($event->getPayload());
        if ($email === null) {
            return;
        }
        $erasedAt = $this->erasures->erasedAt($event->connection->getId(), $email);
        if ($erasedAt === null) {
            return;
        }

        if (self::isErased($erasedAt, $this->createdAt($event->entity, $event->entityId), $this->newestConsent($email))) {
            $event->skip(SkipReason::ERASED);
        }
    }

    /**
     * A record stays erased unless it was created, or newsletter consent was given, after the erasure.
     */
    public static function isErased(\DateTimeImmutable $erasedAt, ?\DateTimeImmutable $recordCreatedAt, ?\DateTimeImmutable $newestConsentAt): bool
    {
        if ($recordCreatedAt !== null && $recordCreatedAt > $erasedAt) {
            return false;
        }

        return $newestConsentAt === null || $newestConsentAt <= $erasedAt;
    }

    /**
     * The e-mail address of a payload: contact.email, email, or the email of a nested object.
     *
     * @param array<string, mixed> $payload
     */
    public static function email(array $payload): ?string
    {
        $candidates = [$payload['email'] ?? null];
        foreach ($payload as $value) {
            if (\is_array($value)) {
                $candidates[] = $value['email'] ?? null;
            }
        }
        foreach ($candidates as $candidate) {
            if (\is_string($candidate) && str_contains($candidate, '@')) {
                return EmailHasher::normalize($candidate);
            }
        }

        return null;
    }

    private function createdAt(SyncEntity $entity, string $entityId): ?\DateTimeImmutable
    {
        $table = self::TABLES[$entity->value] ?? null;
        if ($table === null || !Uuid::isValid($entityId)) {
            return null;
        }
        $sql = 'SELECT `created_at` FROM `' . $table . '` WHERE `id` = :id';
        $params = ['id' => Uuid::fromHexToBytes($entityId)];
        if ($entity === SyncEntity::Order) {
            $sql .= ' AND `version_id` = :version';
            $params['version'] = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        }
        $value = $this->connection->fetchOne($sql, $params);

        return \is_string($value) ? ErasureStore::parse($value) : null;
    }

    private function newestConsent(string $email): ?\DateTimeImmutable
    {
        $value = $this->connection->fetchOne(
            'SELECT MAX(COALESCE(`confirmed_at`, `created_at`)) FROM `newsletter_recipient` WHERE `email` = :email AND `status` IN (\'direct\', \'optIn\')',
            ['email' => $email],
        );

        return \is_string($value) ? ErasureStore::parse($value) : null;
    }
}
