<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Connection\Write;

use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTestResult;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Connection\Entity\DoubleOptInMode;
use Mvx\ActiveCampaign\Connection\Exception\ConnectionException;
use Mvx\ActiveCampaign\Connection\Write\ConnectionInput;
use Mvx\ActiveCampaign\Connection\Write\ConnectionTestRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConnectionInput::class)]
#[CoversClass(ConnectionTestRunner::class)]
#[CoversClass(ConnectionException::class)]
final class ConnectionInputTest extends TestCase
{
    public function testParsesAndNormalisesInput(): void
    {
        $input = ConnectionInput::fromArray([
            'name' => ' Shop ',
            'apiUrl' => 'https://shop.api-us1.com',
            'apiKey' => '',
            'salesChannelIds' => ['0190A1B2C3D4E5F60718293A4B5C6D7E', '0190a1b2c3d4e5f60718293a4b5c6d7e'],
            'defaultTags' => ['shop', 'shop', 'b2c'],
            'doubleOptInMode' => 'none',
            'syncGuests' => true,
            'contactNote' => false,
            'contactDeleteMode' => 'keep',
            'moduleToggles' => ['deepData' => true],
            'eventToggles' => ['order_placed' => false],
        ]);

        static::assertSame('Shop', $input->name);
        static::assertTrue($input->active);
        static::assertNull($input->apiKey, 'an empty key keeps the stored one');
        static::assertSame(['0190a1b2c3d4e5f60718293a4b5c6d7e'], $input->salesChannelIds);
        static::assertSame(['shop', 'b2c'], $input->defaultTags);
        static::assertSame(DoubleOptInMode::None, $input->doubleOptInMode);
        static::assertTrue($input->syncGuests);
        static::assertFalse($input->contactNote);
        static::assertSame(ContactDeleteMode::Keep, $input->contactDeleteMode);
        $defaults = ConnectionInput::fromArray(['name' => 'n']);
        static::assertFalse($defaults->syncGuests, 'guests are off by default');
        static::assertTrue($defaults->contactNote);
        static::assertSame(ContactDeleteMode::Delete, $defaults->contactDeleteMode);
        static::assertSame(['deepData' => true], $input->moduleToggles);
        static::assertSame(['order_placed' => false], $input->eventToggles);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidInput(): iterable
    {
        yield 'no name' => [['apiUrl' => 'https://a.api-us1.com']];
        yield 'bad id' => [['name' => 'n', 'id' => 'nope']];
        yield 'bad channel' => [['name' => 'n', 'salesChannelIds' => ['x']]];
        yield 'unknown module' => [['name' => 'n', 'moduleToggles' => ['fax' => true]]];
        yield 'unknown event' => [['name' => 'n', 'eventToggles' => ['customer_login' => true]]];
        yield 'non-boolean event switch' => [['name' => 'n', 'eventToggles' => ['order_placed' => 'yes']]];
        yield 'event toggles not an object' => [['name' => 'n', 'eventToggles' => 'all']];
        yield 'unknown mode' => [['name' => 'n', 'doubleOptInMode' => 'maybe']];
        yield 'reserved ActiveCampaign double opt-in' => [['name' => 'n', 'doubleOptInMode' => 'activecampaign']];
        yield 'unknown delete mode' => [['name' => 'n', 'contactDeleteMode' => 'unsubscribe']];
        yield 'http logo' => [['name' => 'n', 'logoUrl' => 'http://shop.example.com/logo.png']];
        yield 'catalog channel not assigned' => [['name' => 'n', 'salesChannelIds' => [str_repeat('a', 32)], 'catalogSalesChannelId' => str_repeat('b', 32)]];
        yield 'bad catalog category' => [['name' => 'n', 'catalogCategoryIds' => ['shoes']]];
        yield 'bad custom event name' => [['name' => 'n', 'customTrackingEvents' => ['Popup shown']]];
        yield 'reserved custom event name' => [['name' => 'n', 'customTrackingEvents' => ['product_viewed']]];
        yield 'too many custom events' => [['name' => 'n', 'customTrackingEvents' => array_map(static fn (int $i): string => 'event_' . $i, range(1, 21))]];
    }

    public function testCustomTrackingEventsAreNormalized(): void
    {
        $input = ConnectionInput::fromArray(['name' => 'n', 'customTrackingEvents' => ['Popup_Shown', 'popup_shown', 'size_guide']]);

        static::assertSame(['popup_shown', 'size_guide'], $input->customTrackingEvents);
    }

    public function testCatalogSettings(): void
    {
        $channel = str_repeat('A', 32);
        $input = ConnectionInput::fromArray([
            'name' => 'n',
            'salesChannelIds' => [$channel],
            'catalogSalesChannelId' => $channel,
            'catalogCategoryIds' => [str_repeat('c', 32), str_repeat('B', 32), str_repeat('c', 32)],
            'catalogOnlyAvailable' => true,
        ]);

        static::assertSame([
            'catalogSalesChannelId' => strtolower($channel),
            'catalogCategoryIds' => [str_repeat('b', 32), str_repeat('c', 32)],
            'catalogOnlyAvailable' => true,
        ], $input->catalogSettings(), 'normalised and sorted, so a reorder is no change');
        static::assertSame(['catalogSalesChannelId' => null, 'catalogCategoryIds' => [], 'catalogOnlyAvailable' => false], ConnectionInput::fromArray(['name' => 'n'])->catalogSettings());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidInput')]
    public function testRejectsInvalidInput(array $data): void
    {
        $this->expectException(ConnectionException::class);
        ConnectionInput::fromArray($data);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function failedTests(): iterable
    {
        yield 'authentication' => ['authentication', ConnectionException::INVALID_API_KEY];
        yield 'unreachable' => ['unreachable', ConnectionException::ACCOUNT_UNREACHABLE];
        yield 'rate limited' => ['rate_limited', ConnectionException::ACCOUNT_UNREACHABLE];
        yield 'payment required' => ['payment_required', ConnectionException::CONNECTION_TEST_FAILED];
    }

    #[DataProvider('failedTests')]
    public function testFailedConnectionTestBlocksSaving(string $errorCode, string $expected): void
    {
        try {
            ConnectionTestRunner::assertSuccessful(ConnectionTestResult::failed($errorCode, 'reason'));
            static::fail('Expected an exception');
        } catch (ConnectionException $e) {
            static::assertSame($expected, $e->getErrorCode());
        }
    }

    public function testActiveHostedUrlIsRejected(): void
    {
        $this->expectException(ConnectionException::class);
        ConnectionTestRunner::baseUrl('https://shop.activehosted.com');
    }
}
