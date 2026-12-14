<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Privacy;

use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Contact\Delete\DeleteContactMessage;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordMessage;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizeRemoteDataHandler;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizeRemoteDataMessage;
use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Mvx\ActiveCampaign\Privacy\Erasure\RemoteErasurePlanner;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateRecord;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RemoteErasurePlanner::class)]
#[CoversClass(AnonymizeRemoteDataHandler::class)]
#[CoversClass(EmailHasher::class)]
final class RemoteErasurePlannerTest extends TestCase
{
    private const CONNECTION = '0190000000007000800000000000000a';

    public function testDeleteRemovesContactsCustomersAndOrders(): void
    {
        $messages = RemoteErasurePlanner::plan(self::CONNECTION, $this->states(), ['55', 'x'], ContactDeleteMode::Delete, 'a@example.com');

        static::assertEquals([
            new DeleteContactMessage(self::CONNECTION, '55'),
            new DeleteContactMessage(self::CONNECTION, '11'),
            new DeleteEcomRecordMessage(self::CONNECTION, DeleteEcomRecordMessage::CUSTOMER, '22'),
            new DeleteEcomRecordMessage(self::CONNECTION, DeleteEcomRecordMessage::ORDER, '33'),
        ], $messages, 'orders already deleted, other connections and states without remote id are left out');
    }

    public function testAnonymizeKeepsOrdersAndCarriesListsAndNote(): void
    {
        $messages = RemoteErasurePlanner::plan(self::CONNECTION, $this->states(), [], ContactDeleteMode::Anonymize, 'a@example.com');

        static::assertEquals([new AnonymizeRemoteDataMessage(self::CONNECTION, 'a@example.com', '11', ['4', '7'], '900', '22')], $messages);
    }

    public function testKeepSendsNothing(): void
    {
        static::assertSame([], RemoteErasurePlanner::plan(self::CONNECTION, $this->states(), ['55'], ContactDeleteMode::Keep, 'a@example.com'));
    }

    public function testAnonymisedContactBodyBlanksPersonalFields(): void
    {
        static::assertSame(
            ['contact' => ['email' => 'erased-x@anonymized.invalid', 'firstName' => '', 'lastName' => '', 'phone' => '', 'fieldValues' => [['field' => '3', 'value' => ''], ['field' => '8', 'value' => '']]]],
            AnonymizeRemoteDataHandler::contactBody('erased-x@anonymized.invalid', [8, 3]),
        );
        static::assertArrayNotHasKey('fieldValues', AnonymizeRemoteDataHandler::contactBody('e@anonymized.invalid', [])['contact']);
    }

    public function testKeyedHashIsStableAndNotThePlainHash(): void
    {
        $hasher = new EmailHasher('secret');
        static::assertSame($hasher->hash('Anna@Example.com '), $hasher->hash('anna@example.com'));
        static::assertNotSame(hash('sha256', 'anna@example.com'), $hasher->hash('anna@example.com'));
        static::assertNotSame((new EmailHasher('other'))->hash('anna@example.com'), $hasher->hash('anna@example.com'));
    }

    /**
     * @return list<SyncStateRecord>
     */
    private function states(): array
    {
        return [
            self::state(RemoteType::Contact, '11', ['email' => 'a@example.com', 'lists' => ['4' => 1, '7' => 2], 'noteId' => 900]),
            self::state(RemoteType::EcomCustomer, '22'),
            self::state(RemoteType::EcomOrder, '33'),
            self::state(RemoteType::EcomOrder, '34', ['deleted' => true]),
            self::state(RemoteType::EcomOrder, null),
            self::state(RemoteType::Contact, '99', [], '0190000000007000800000000000000b'),
        ];
    }

    /**
     * @param array<string, mixed> $refs
     */
    private static function state(RemoteType $type, ?string $remoteId, array $refs = [], string $connection = self::CONNECTION): SyncStateRecord
    {
        return new SyncStateRecord('id', SyncEntity::Customer, 'c1', $connection, $type, $remoteId, $refs, null, null, SyncStatus::Synced, 0, null, null, null, null);
    }
}
