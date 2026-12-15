<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Log\LogCategory;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Tells the administration about a lasting connection outage and its end: a notification in the
 * notification center (users with activecampaign_connection:read) and an entry on the log channel
 * "activecampaign" (critical for the outage, so shops can route it to e-mail with their own Monolog
 * handler). Notifications store plain text, so the text is written in the language of the shop's
 * system language (English, German or Polish; English otherwise).
 */
final readonly class OutageNotifier
{
    public const PRIVILEGE = 'activecampaign_connection:read';

    private const OUTAGE = [
        'en' => 'ActiveCampaign connection "%1$s" has been failing for %2$d minutes: %3$s. Check it under Marketing > ActiveCampaign.',
        'de' => 'Die ActiveCampaign-Verbindung „%1$s“ schlägt seit %2$d Minuten fehl: %3$s. Prüfen Sie sie unter Marketing > ActiveCampaign.',
        'pl' => 'Połączenie ActiveCampaign „%1$s” nie działa od %2$d minut: %3$s. Sprawdź je w Marketing > ActiveCampaign.',
    ];

    private const RECOVERED = [
        'en' => 'ActiveCampaign connection "%1$s" works again (failed for %2$d minutes).',
        'de' => 'Die ActiveCampaign-Verbindung „%1$s“ funktioniert wieder (Ausfall %2$d Minuten).',
        'pl' => 'Połączenie ActiveCampaign „%1$s” znów działa (awaria trwała %2$d minut).',
    ];

    /**
     * @param EntityRepository<\Shopware\Core\Framework\DataAbstractionLayer\EntityCollection<\Shopware\Core\Framework\DataAbstractionLayer\Entity>> $notificationRepository
     */
    public function __construct(
        #[Autowire(service: 'notification.repository')]
        private EntityRepository $notificationRepository,
        private Connection $connection,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function outage(string $connectionId, string $name, int $minutes, string $reason): void
    {
        $this->logger->critical('ActiveCampaign connection outage', [
            'category' => LogCategory::Api->value,
            'code' => 'connection_outage',
            'connectionId' => $connectionId,
            'connection' => $name,
            'minutes' => $minutes,
            'reason' => $reason,
        ]);
        $this->notify('error', \sprintf(self::OUTAGE[$this->language()], $name, $minutes, rtrim($reason, '. ')));
    }

    public function recovered(string $connectionId, string $name, int $minutes): void
    {
        $this->logger->info('ActiveCampaign connection recovered', [
            'audit' => true,
            'category' => LogCategory::Api->value,
            'code' => 'connection_recovered',
            'connectionId' => $connectionId,
            'connection' => $name,
            'minutes' => $minutes,
        ]);
        $this->notify('success', \sprintf(self::RECOVERED[$this->language()], $name, $minutes));
    }

    private function notify(string $status, string $message): void
    {
        try {
            $data = [[
                'id' => Uuid::randomHex(),
                'status' => $status,
                'message' => $message,
                'adminOnly' => false,
                'requiredPrivileges' => [self::PRIVILEGE],
            ]];
            Context::createCLIContext()->scope(Context::SYSTEM_SCOPE, fn (Context $context) => $this->notificationRepository->create($data, $context));
        } catch (\Throwable $e) {
            $this->logger->error('ActiveCampaign notification could not be created', ['category' => LogCategory::Admin->value, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @return 'en'|'de'|'pl'
     */
    private function language(): string
    {
        try {
            $locale = $this->connection->fetchOne(
                'SELECT `locale`.`code` FROM `language` INNER JOIN `locale` ON `locale`.`id` = `language`.`locale_id` WHERE `language`.`id` = :id',
                ['id' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
            );
        } catch (\Throwable) {
            return 'en';
        }

        return match (\is_string($locale) ? strtolower(substr($locale, 0, 2)) : '') {
            'de' => 'de',
            'pl' => 'pl',
            default => 'en',
        };
    }
}
