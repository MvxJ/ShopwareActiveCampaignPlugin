<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Contact;

use Mvx\ActiveCampaign\Admin\Controller\SyncReportController;
use Mvx\ActiveCampaign\Contact\Builder\AbstractContactBuilder;
use Mvx\ActiveCampaign\Contact\Bulk\AbstractContactBulkWriter;
use Mvx\ActiveCampaign\Contact\Consent\ListStatusPlanner;
use Mvx\ActiveCampaign\Contact\Delete\ContactDeleteReaction;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactHandler;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactMessage;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Contact\Writer\AbstractContactWriter;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Sync\Engine\BulkImportStatusHandler;
use Mvx\ActiveCampaign\Sync\Engine\BulkSyncHandler;
use Mvx\ActiveCampaign\Sync\Engine\SyncRecordsHandler;
use Mvx\ActiveCampaign\Sync\Queue\AbstractSyncRecordsMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkImportStatusMessage;
use Mvx\ActiveCampaign\Sync\Queue\BulkSyncMessage;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acceptance criteria of contacts and lists against a fake ActiveCampaign: consent and list
 * statuses, unsubscribe, double opt-in (no request before the confirmation), e-mail change without
 * a duplicate, guests, the delete reaction and the historical bulk import with failed rows.
 */
#[CoversClass(AbstractContactBuilder::class)]
#[CoversClass(AbstractContactWriter::class)]
#[CoversClass(AbstractContactBulkWriter::class)]
#[CoversClass(ListStatusPlanner::class)]
#[CoversClass(ContactDeleteReaction::class)]
#[CoversClass(DeleteContactHandler::class)]
#[CoversClass(SyncReportController::class)]
final class ContactSyncTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    /** @var array<string, int> handled envelopes per transport */
    private array $handled = [];

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        // the production contact builders, not the indexer test builders
        TestPayloadBuilder::reset(false);
        $this->handled = [];
    }

    protected function tearDown(): void
    {
        $this->tearDownIndexing();
    }

    public function testNewsletterSubscriberIsListedOnlyAfterTheConfirmationAndUnsubscribedLater(): void
    {
        $this->setDefaultList('99');
        $this->addListMapping('11', 'newsletter', ['salesChannelId' => TestDefaults::SALES_CHANNEL]);
        $this->addListMapping('12', 'newsletter', ['customerGroupId' => TestDefaults::FALLBACK_CUSTOMER_GROUP]);

        // Shopware double opt-in: the recipient is notSet until the link in Shopware's mail is clicked
        $recipientId = $this->newRecipient('Anna@Example.com ', 'notSet');
        $this->runQueue();
        static::assertSame([], $this->calls(), 'no contact and no opt-in request before the confirmation');
        static::assertNull($this->state(SyncEntity::NewsletterRecipient, $recipientId), 'skipped (newsletter_unconfirmed)');

        $this->updateRecipient($recipientId, ['status' => 'optIn']);
        $this->runQueue();
        static::assertSame(['POST contact/sync', 'POST contactLists'], $this->calls());
        static::assertSame('anna@example.com', self::arr($this->body(0)['contact'] ?? null)['email'] ?? null);
        static::assertSame(['list' => 11, 'status' => 1], $this->listBody(1));

        $this->updateRecipient($recipientId, ['status' => 'optOut']);
        $this->runQueue();
        static::assertSame(['POST contact/sync', 'POST contactLists'], $this->calls());
        static::assertSame(['list' => 11, 'status' => 2], $this->listBody(1));
    }

    public function testDefaultListIsUsedWhenNoNewsletterMappingMatches(): void
    {
        $this->setDefaultList('99');
        $this->addListMapping('12', 'newsletter', ['customerGroupId' => TestDefaults::FALLBACK_CUSTOMER_GROUP]);

        $this->newRecipient('direct@example.com', 'direct');
        $this->runQueue();

        static::assertSame(['list' => 99, 'status' => 1], $this->listBody(1));
    }

    public function testCustomerListsNeedConsentUnlessTheMappingAllowsIt(): void
    {
        $this->addListMapping('21', 'customer', []);
        $this->addListMapping('22', 'customer', ['customerGroupId' => TestDefaults::FALLBACK_CUSTOMER_GROUP, 'requiresConsent' => false]);
        $this->addListMapping('23', 'newsletter', []);

        $customerId = $this->newCustomerId();
        $this->runQueue();
        static::assertSame(['POST contact/sync', 'POST contactLists', 'POST notes'], $this->calls(), 'only the list without consent');
        static::assertSame(['list' => 22, 'status' => 1], $this->listBody(1));
        $note = self::arr($this->body(2)['note'] ?? null)['note'] ?? null;
        static::assertIsString($note);
        static::assertStringContainsString('/admin#/sw/customer/detail/' . $customerId, $note);

        // the newsletter subscription of the customer's address gives the consent
        $this->newRecipient($this->customerEmail($customerId), 'direct');
        $this->runQueue();
        static::assertSame(['POST contact/sync', 'POST contactLists', 'POST contactLists'], $this->calls(), 'no second note');
        static::assertSame([['list' => 21, 'status' => 1], ['list' => 23, 'status' => 1]], [$this->listBody(1), $this->listBody(2)]);
        static::assertCount(1, $this->activeCampaign->contacts, 'customer and recipient are one contact');
    }

    public function testRecipientOfACustomerIsNotSentOnItsOwn(): void
    {
        $customerId = $this->newCustomerId();
        $recipientId = $this->newRecipient($this->customerEmail($customerId), 'direct');
        $this->runQueue();

        // a direct refresh of the recipient is skipped (owned_by_customer): no state, no message
        $this->processor()->process(SyncEntity::NewsletterRecipient, [$recipientId]);
        $this->runQueue();

        static::assertSame([], $this->calls());
        static::assertNull($this->state(SyncEntity::NewsletterRecipient, $recipientId));
        static::assertCount(1, $this->activeCampaign->contacts);
    }

    public function testEmailChangeUpdatesTheContactAndMergesOnConflict(): void
    {
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $contactId = $this->state(SyncEntity::Customer, $customerId)?->remoteId;
        static::assertNotNull($contactId);

        $this->updateCustomer($customerId, ['email' => 'renamed-' . $customerId . '@example.com']);
        $this->runQueue();
        static::assertSame(['PUT contacts/' . $contactId], $this->calls(), 'no contact/sync with the new address');
        static::assertSame(['renamed-' . $customerId . '@example.com'], array_values($this->activeCampaign->contacts));

        // another contact already owns the next address: ours is merged into it
        $this->activeCampaign->contacts[5] = 'taken@example.com';
        $this->updateCustomer($customerId, ['email' => 'taken@example.com']);
        $this->runQueue();
        static::assertSame(['PUT contacts/' . $contactId, 'GET contacts', 'POST contact/merge', 'POST contact/sync'], $this->calls());
        static::assertSame([5 => 'taken@example.com'], $this->activeCampaign->contacts);
        static::assertSame('5', $this->state(SyncEntity::Customer, $customerId)?->remoteId);
    }

    public function testGuestsAreSkippedByDefaultAndNeverListed(): void
    {
        $this->setDefaultList('99');
        $this->addListMapping('31', 'customer', ['requiresConsent' => false]);
        $guestId = $this->newCustomerId();
        $this->updateCustomer($guestId, ['guest' => true]);
        $this->runQueue();
        static::assertSame([], $this->calls());
        static::assertSame('guest_disabled', $this->state(SyncEntity::Customer, $guestId)?->lastErrorCode);

        $this->setConnectionColumn('sync_guests', 1);
        $this->processor()->process(SyncEntity::Customer, [$guestId]);
        $this->runQueue();
        static::assertSame(['POST contact/sync'], $this->calls(), 'a contact without any list and without a note');
    }

    public function testDeletedCustomerDeletesItsContactUnlessARecordStillOwnsIt(): void
    {
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $contactId = $this->state(SyncEntity::Customer, $customerId)?->remoteId;
        $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['DELETE contacts/' . $contactId], $this->calls());

        // the newsletter subscription of the deleted customer keeps the contact
        $customerId = $this->newCustomerId();
        $recipientId = $this->newRecipient($this->customerEmail($customerId), 'direct');
        $this->runQueue();
        $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame(['POST contact/sync'], $this->calls(), 'the recipient is synced as its own contact, nothing is deleted');
        static::assertNotNull($this->state(SyncEntity::NewsletterRecipient, $recipientId)?->remoteId);

        // mode keep
        $this->setConnectionColumn('contact_delete_mode', 'keep');
        $customerId = $this->newCustomerId();
        $this->runQueue();
        $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());
        $this->runQueue();
        static::assertSame([], $this->calls());
    }

    public function testBulkImportOfFiveThousandContactsReportsFailedRows(): void
    {
        $ids = $this->seedCustomers(5000);
        foreach (\array_slice($ids, 0, 5) as $id) {
            $this->activeCampaign->failingImportEmails['seed-' . $id . '@example.com'] = true;
        }
        $this->db()->executeStatement('DELETE FROM `activecampaign_sync_state`');
        $this->resetIndexing();
        $this->activeCampaign->requests = [];

        $this->registry()->index(false, [], [ActiveCampaignContactIndexer::NAME]);
        $this->runQueue(2000);

        $imports = array_values(array_filter($this->activeCampaign->requests, static fn (array $request): bool => $request['path'] === 'import/bulk_import'));
        $contacts = 0;
        foreach ($imports as $import) {
            $body = json_decode((string) $import['body'], true);
            static::assertIsArray($body);
            static::assertTrue($body['exclude_automations'] ?? false);
            $chunk = self::arr($body['contacts'] ?? null);
            static::assertLessThanOrEqual(250, \count($chunk));
            $contacts += \count($chunk);
        }
        $total = $this->countRows('SELECT COUNT(*) FROM `customer` WHERE `sales_channel_id` = ?', [Uuid::fromHexToBytes(TestDefaults::SALES_CHANNEL)]);
        static::assertSame($total, $contacts);
        static::assertGreaterThanOrEqual(20, \count($imports));
        static::assertSame(0, $this->requestCount('contact/sync'), 'no record-by-record writes');

        $browser = $this->getBrowser();
        $browser->request('GET', '/api/_action/mvx-active-campaign/sync-report/' . $this->connectionId . '?remoteType=contact&limit=10');
        static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode());
        $report = json_decode((string) $browser->getResponse()->getContent(), true);
        static::assertIsArray($report);
        static::assertSame(5, $report['failedTotal']);
        static::assertSame($total - 5, self::arr($report['counts'] ?? null)['synced'] ?? null);
        $row = self::arr(self::arr($report['failed'] ?? null)[0] ?? null);
        static::assertSame('bulk_row_error', $row['errorCode'] ?? null);
        static::assertIsString($row['email'] ?? null);
        static::assertStringStartsWith('seed-', $row['email']);

        $browser->request('POST', '/api/_action/mvx-active-campaign/sync-report/' . $this->connectionId . '/retry');
        static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode());
        static::assertSame(['requeued' => 5], json_decode((string) $browser->getResponse()->getContent(), true));
    }

    /**
     * Handles the plugin's queued messages (live and bulk, delays ignored) until both are empty.
     */
    private function runQueue(int $limit = 200): void
    {
        $this->drainCoreQueue();
        $this->activeCampaign->requests = [];
        for ($i = 0; $i < $limit; ++$i) {
            $envelope = null;
            foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
                $sent = array_values([...$this->memoryTransport($name)->getSent()]);
                $envelope = $sent[$this->handled[$name] ?? 0] ?? null;
                if ($envelope !== null) {
                    $this->handled[$name] = ($this->handled[$name] ?? 0) + 1;

                    break;
                }
            }
            if ($envelope === null) {
                return;
            }
            $message = $envelope->getMessage();
            match (true) {
                $message instanceof AbstractSyncRecordsMessage => $this->handler(SyncRecordsHandler::class)($message),
                $message instanceof BulkSyncMessage => $this->handler(BulkSyncHandler::class)($message),
                $message instanceof BulkImportStatusMessage => $this->handler(BulkImportStatusHandler::class)($message),
                $message instanceof DeleteContactMessage => $this->handler(DeleteContactHandler::class)($message),
                default => null,
            };
        }
        static::fail('The queue did not drain.');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function handler(string $class): object
    {
        $handler = static::getContainer()->get($class);
        static::assertInstanceOf($class, $handler);

        return $handler;
    }

    /**
     * @return list<string> "METHOD path" of the requests of the last runQueue()
     */
    private function calls(): array
    {
        return array_map(static fn (array $request): string => $request['method'] . ' ' . $request['path'], $this->activeCampaign->requests);
    }

    private function requestCount(string $path): int
    {
        return \count(array_filter($this->activeCampaign->requests, static fn (array $request): bool => $request['path'] === $path));
    }

    /**
     * @return array<mixed>
     */
    private function body(int $index): array
    {
        $body = json_decode((string) ($this->activeCampaign->requests[$index]['body'] ?? ''), true);

        return \is_array($body) ? $body : [];
    }

    /**
     * @return array{list: mixed, status: mixed}
     */
    private function listBody(int $index): array
    {
        $contactList = $this->body($index)['contactList'] ?? [];
        static::assertIsArray($contactList);

        return ['list' => $contactList['list'] ?? null, 'status' => $contactList['status'] ?? null];
    }

    /**
     * @return array<mixed>
     */
    private static function arr(mixed $value): array
    {
        static::assertIsArray($value);

        return $value;
    }

    private function state(SyncEntity $entity, string $entityId): ?SyncStateRecord
    {
        return $this->store()->find($this->key($entity, $entityId, $this->connectionId, RemoteType::Contact));
    }

    private function newRecipient(string $email, string $status): string
    {
        $id = Uuid::randomHex();
        $this->repo('newsletter_recipient')->create([[
            'id' => $id,
            'email' => $email,
            'status' => $status,
            'hash' => Uuid::randomHex(),
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'languageId' => Defaults::LANGUAGE_SYSTEM,
        ]], Context::createDefaultContext());

        return $id;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function updateRecipient(string $id, array $data): void
    {
        $this->repo('newsletter_recipient')->update([['id' => $id] + $data], Context::createDefaultContext());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function updateCustomer(string $id, array $data): void
    {
        $this->repo('customer')->update([['id' => $id] + $data], Context::createDefaultContext());
    }

    private function customerEmail(string $customerId): string
    {
        return 'ac-' . $customerId . '@example.com';
    }

    /**
     * @param array<string, mixed> $conditions
     */
    private function addListMapping(string $listId, string $audience, array $conditions): void
    {
        $this->repo('activecampaign_list_mapping')->create([[
            'connectionId' => $this->connectionId,
            'audience' => $audience,
            'listId' => $listId,
        ] + $conditions], Context::createDefaultContext());
    }

    private function setDefaultList(string $listId): void
    {
        $this->setConnectionColumn('default_list_id', $listId);
    }

    private function setConnectionColumn(string $column, string|int $value): void
    {
        $this->db()->executeStatement(
            'UPDATE `activecampaign_connection` SET `' . $column . '` = ? WHERE `id` = ?',
            [$value, Uuid::fromHexToBytes($this->connectionId)],
        );
        $this->handler(ContactSettingsProvider::class)->reset();
        $this->handler(ListMappingResolver::class)->reset();
        $this->resetConnections();
    }

    /**
     * Copies of one customer, inserted with plain SQL (no indexing).
     *
     * @return list<string>
     */
    private function seedCustomers(int $count): array
    {
        $templateId = $this->newCustomerId();
        $columns = array_values(array_filter(
            $this->db()->fetchFirstColumn('SELECT `COLUMN_NAME` FROM information_schema.COLUMNS WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = \'customer\' AND `EXTRA` NOT LIKE \'%GENERATED%\''),
            static fn (mixed $column): bool => \is_string($column) && !\in_array($column, ['id', 'email', 'customer_number', 'auto_increment'], true),
        ));
        $list = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $columns));

        $ids = [];
        foreach (array_chunk(range(1, $count), 500) as $chunk) {
            $values = [];
            $parameters = [];
            foreach ($chunk as $ignored) {
                $id = Uuid::randomHex();
                $ids[] = $id;
                $values[] = 'SELECT UNHEX(?), ?, ?, ' . $list . ' FROM `customer` WHERE `id` = UNHEX(?)';
                array_push($parameters, $id, 'seed-' . $id . '@example.com', 'S-' . $id, $templateId);
            }
            $this->db()->executeStatement('INSERT INTO `customer` (`id`, `email`, `customer_number`, ' . $list . ') ' . implode(' UNION ALL ', $values), $parameters);
        }

        return $ids;
    }
}
