<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Export;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Privacy\Consent\ConsentReader;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Right of access: everything the plugin knows about a person as one JSON document. The local part
 * comes from the SubjectDataProviderInterface services, the remote part is read live from every
 * connection that knows the person (optional).
 */
final readonly class SubjectDataExporter
{
    public const FORMAT_VERSION = 1;

    /**
     * @param iterable<SubjectDataProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(SubjectDataProviderInterface::EXPORT_TAG)]
        private iterable $providers,
        private ConsentReader $consents,
        private RemoteSubjectReader $remote,
        private Connection $connection,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function export(ErasureSubject $subject, bool $withRemote): array
    {
        $local = [];
        foreach ($this->providers as $provider) {
            $local[$provider->key()] = $provider->export($subject);
        }

        $remote = [];
        if ($withRemote) {
            foreach ($this->remoteTargets($local) as $connectionId => $ids) {
                $remote[] = $this->remote->read($connectionId, $subject->emails[0] ?? '', $ids['contacts'], $ids['ecomCustomers'], $ids['ecomOrders']);
            }
        }

        $this->logger->info('Personal data exported', [
            'audit' => true,
            'category' => LogCategory::Privacy->value,
            'code' => 'export',
            'customers' => \count($subject->customerIds),
            'remote' => $withRemote,
        ]);

        return [
            'formatVersion' => self::FORMAT_VERSION,
            'generatedAt' => $this->clock->now()->format(\DATE_ATOM),
            'subject' => [
                'emails' => $subject->emails,
                'customerIds' => $subject->customerIds,
                'newsletterRecipientIds' => $subject->recipientIds,
                'orderIds' => $subject->orderIds,
            ],
            'consents' => $this->consents->read(
                $subject,
                self::rows($local['remoteContacts'] ?? []),
                self::rows($local['formSubmissions'] ?? []),
            ),
            'local' => $local,
            'remote' => $withRemote ? $remote : null,
        ];
    }

    /**
     * Connections that know the person, with the remote ids from the sync state and the local copies.
     *
     * @param array<string, list<array<string, mixed>>> $local
     *
     * @return array<string, array{contacts: list<string>, ecomCustomers: list<string>, ecomOrders: list<string>}>
     */
    private function remoteTargets(array $local): array
    {
        $targets = [];
        $add = static function (mixed $connectionId, string $kind, mixed $remoteId) use (&$targets): void {
            if (!\is_string($connectionId)) {
                return;
            }
            $targets[$connectionId] ??= [];
            $targets[$connectionId][$kind] ??= [];
            if (\is_string($remoteId) && $remoteId !== '') {
                $targets[$connectionId][$kind][$remoteId] = $remoteId;
            }
        };
        foreach ($local['syncStates'] ?? [] as $state) {
            $kind = match ($state['remoteType'] ?? null) {
                'contact' => 'contacts',
                'ecom_customer' => 'ecomCustomers',
                'ecom_order' => 'ecomOrders',
                default => null,
            };
            if ($kind !== null) {
                $add($state['connectionId'] ?? null, $kind, $state['remoteId'] ?? null);
            }
        }
        foreach ($local['remoteContacts'] ?? [] as $contact) {
            $add($contact['connectionId'] ?? null, 'contacts', $contact['remoteId'] ?? null);
        }
        if ($targets === []) {
            // unknown to the sync: look the address up in every active connection
            foreach ($this->connection->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `activecampaign_connection` WHERE `active` = 1') as $connectionId) {
                $add($connectionId, 'contacts', null);
            }
        }

        $result = [];
        foreach ($targets as $connectionId => $kinds) {
            $result[(string) $connectionId] = [
                'contacts' => array_values($kinds['contacts'] ?? []),
                'ecomCustomers' => array_values($kinds['ecomCustomers'] ?? []),
                'ecomOrders' => array_values($kinds['ecomOrders'] ?? []),
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(mixed $rows): array
    {
        $result = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (\is_array($row)) {
                $result[] = array_filter($row, \is_string(...), \ARRAY_FILTER_USE_KEY);
            }
        }

        return $result;
    }
}
