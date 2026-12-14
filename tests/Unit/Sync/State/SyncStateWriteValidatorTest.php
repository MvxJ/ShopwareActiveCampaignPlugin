<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Sync\State;

use Mvx\ActiveCampaign\Sync\State\Validation\SyncStateWriteValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

#[CoversClass(SyncStateWriteValidator::class)]
final class SyncStateWriteValidatorTest extends TestCase
{
    public function testValidCustomerAndOrderRows(): void
    {
        $id = Uuid::randomBytes();

        static::assertCount(0, SyncStateWriteValidator::validateInsert(['entity_name' => 'customer', 'entity_id' => $id, 'customer_id' => $id, 'remote_type' => 'contact', 'status' => 'pending']));
        static::assertCount(0, SyncStateWriteValidator::validateInsert([
            'entity_name' => 'order',
            'entity_id' => $id,
            'order_id' => $id,
            'order_version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            'remote_type' => 'ecom_order',
        ]));
    }

    public function testMismatchingOrMissingForeignKeysAreRejected(): void
    {
        $id = Uuid::randomBytes();

        self::assertMessages(['The column customer_id must hold the entity id.'], SyncStateWriteValidator::validateInsert(['entity_name' => 'customer', 'entity_id' => $id, 'customer_id' => Uuid::randomBytes()]));
        self::assertMessages(['The column customer_id must hold the entity id.'], SyncStateWriteValidator::validateInsert(['entity_name' => 'customer', 'entity_id' => $id]));
        self::assertMessages(
            ['The column order_id must be empty for a customer sync state.'],
            SyncStateWriteValidator::validateInsert(['entity_name' => 'customer', 'entity_id' => $id, 'customer_id' => $id, 'order_id' => $id]),
        );
        self::assertMessages(
            ['Sync state must reference the live version.'],
            SyncStateWriteValidator::validateInsert(['entity_name' => 'product', 'entity_id' => $id, 'product_id' => $id, 'product_version_id' => Uuid::randomBytes()]),
        );
    }

    public function testUnknownValuesAreRejected(): void
    {
        self::assertMessages(['Unknown sync entity.'], SyncStateWriteValidator::validateInsert(['entity_name' => 'category']));
        self::assertMessages(['Unknown remote type.', 'Unknown sync status.'], SyncStateWriteValidator::validateUpdate(['remote_type' => 'invoice', 'status' => 'done']));
    }

    public function testIdentityCannotBeUpdated(): void
    {
        static::assertCount(0, SyncStateWriteValidator::validateUpdate(['status' => 'synced', 'payload_hash' => str_repeat('a', 64)]));
        self::assertMessages(['The record of a sync state cannot be changed.'], SyncStateWriteValidator::validateUpdate(['customer_id' => Uuid::randomBytes()]));
    }

    /**
     * @param list<string> $expected
     * @param iterable<\Symfony\Component\Validator\ConstraintViolationInterface> $violations
     */
    private static function assertMessages(array $expected, iterable $violations): void
    {
        $messages = [];
        foreach ($violations as $violation) {
            $messages[] = (string) $violation->getMessage();
        }

        static::assertSame($expected, $messages);
    }
}
