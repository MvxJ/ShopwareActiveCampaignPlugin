<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Contact;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Contact\Consent\ListCandidate;
use Mvx\ActiveCampaign\Contact\Consent\ListStatusPlanner;
use Mvx\ActiveCampaign\Contact\Preference\ListPreferenceStatus;
use Mvx\ActiveCampaign\Contact\Preference\ManageableListProvider;
use Mvx\ActiveCampaign\Contact\Preference\SignupConsentRecorder;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingMatcher;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Mapping\Validation\MappingWriteValidator;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;

/**
 * List preferences on top of the newsletter consent: the planner matrix (preference x consent x
 * consent requirement x remote opt-out), manageable lists with label fallback, the signup body
 * field and the mapping validation.
 */
#[CoversClass(ListStatusPlanner::class)]
#[CoversClass(ListCandidate::class)]
#[CoversClass(ManageableListProvider::class)]
#[CoversClass(SignupConsentRecorder::class)]
#[CoversClass(MappingWriteValidator::class)]
final class ListPreferencePlanningTest extends TestCase
{
    private const CONNECTION = '0190a0b0c0d0e0f00000000000000001';
    private const CHANNEL = '0190a0b0c0d0e0f00000000000000002';
    private const GERMAN = '0190a0b0c0d0e0f00000000000000003';

    /**
     * @return iterable<string, array{bool, ?string, ?ListPreferenceStatus, bool, ?ListStatus}>
     */
    public static function matrix(): iterable
    {
        // requiresConsent, newsletter status, preference, blocked remotely => planned status
        yield 'consent list, no preference, consent' => [true, 'optIn', null, false, ListStatus::Active];
        yield 'consent list, no preference, no consent' => [true, null, null, false, null];
        yield 'consent list, no preference, withdrawn' => [true, 'optOut', null, false, ListStatus::Unsubscribed];
        yield 'consent list, subscribed, consent' => [true, 'direct', ListPreferenceStatus::Subscribed, false, ListStatus::Active];
        yield 'consent list, subscribed, waiting for DOI' => [true, 'notSet', ListPreferenceStatus::Subscribed, false, null];
        yield 'consent list, subscribed, withdrawn' => [true, 'optOut', ListPreferenceStatus::Subscribed, false, ListStatus::Unsubscribed];
        yield 'consent list, unsubscribed wins over consent' => [true, 'optIn', ListPreferenceStatus::Unsubscribed, false, ListStatus::Unsubscribed];
        yield 'free list, no preference' => [false, null, null, false, ListStatus::Active];
        yield 'free list, no preference, opted out remotely' => [false, null, null, true, null];
        yield 'free list, subscribed again after remote opt-out' => [false, null, ListPreferenceStatus::Subscribed, true, ListStatus::Active];
        yield 'free list, unsubscribed' => [false, 'optIn', ListPreferenceStatus::Unsubscribed, false, ListStatus::Unsubscribed];
    }

    #[DataProvider('matrix')]
    public function testPlannerAppliesPreferencesOfManageableLists(bool $requiresConsent, ?string $newsletter, ?ListPreferenceStatus $preference, bool $blocked, ?ListStatus $expected): void
    {
        $planner = new ListStatusPlanner($this->resolver([self::row('5', 'customer', $requiresConsent, true)]));
        $record = $this->customer($newsletter);

        $plan = $planner->plan($record, self::CONNECTION, $blocked ? ['5' => true] : [], $preference === null ? [] : ['5' => $preference]);

        static::assertSame($expected, $plan['5'] ?? null);
    }

    public function testPreferencesOfListsThatAreNotManageableAreIgnored(): void
    {
        $planner = new ListStatusPlanner($this->resolver([self::row('5', 'customer', true, false)]));

        static::assertSame(['5' => ListStatus::Active], $planner->plan($this->customer('optIn'), self::CONNECTION, [], ['5' => ListPreferenceStatus::Unsubscribed]));
        static::assertSame([], $planner->plan(new ContactRecord(SyncEntity::Customer, 'c', self::CHANNEL, 'a@example.com', guest: true, newsletterStatus: 'optIn'), self::CONNECTION), 'guests get no lists');
    }

    public function testManageableListsAreDedupedSortedAndLabelledWithFallback(): void
    {
        $provider = new ManageableListProvider(new ListStatusPlanner($this->resolver([
            self::row('9', 'newsletter', true, true, position: 2, labels: [Defaults::LANGUAGE_SYSTEM => ['label' => 'Offers', 'description' => 'Deals']]),
            self::row('9', 'customer', false, true, position: 5),
            self::row('4', 'any', true, true, position: 1, labels: [self::GERMAN => ['label' => 'Neuheiten']], offer: true),
            self::row('3', 'customer', true, false),
            self::row('8', 'newsletter', true, true, position: 3),
        ])));

        $lists = $provider->lists(self::CONNECTION, self::CHANNEL, null, null, true, self::GERMAN);

        static::assertSame(['4', '9', '8'], array_map('strval', array_keys($lists)));
        $news = $lists[4] ?? null;
        $offers = $lists[9] ?? null;
        static::assertNotNull($news);
        static::assertNotNull($offers);
        static::assertSame(['Neuheiten', null, true, true], [$news->label, $news->description, $news->offerAtSignup, $news->needsConsent]);
        static::assertSame(['Offers', 'Deals', 2, false], [$offers->label, $offers->description, $offers->position, $offers->needsConsent], 'system language fallback; free wins');
        static::assertSame('List 8', ($lists[8] ?? null)?->label, 'list name fallback');
        $recipientLists = $provider->lists(self::CONNECTION, self::CHANNEL, null, null, false, Defaults::LANGUAGE_SYSTEM);
        static::assertTrue(($recipientLists[9] ?? null)?->needsConsent, 'recipients only match newsletter mappings');
    }

    public function testSignupFieldIsParsedStrictly(): void
    {
        static::assertNull(SignupConsentRecorder::parse(null));
        static::assertNull(SignupConsentRecorder::parse('yes'));
        static::assertSame(['consent' => true, 'lists' => ['4', '9']], SignupConsentRecorder::parse(['consent' => '1', 'lists' => ['4', 9, '4', 'x y', ['nested']]]));
        static::assertSame(['consent' => false, 'lists' => []], SignupConsentRecorder::parse(['consent' => 'off']));
    }

    public function testMappingValidationOfThePreferenceOptions(): void
    {
        $list = 'activecampaign_list_mapping';
        static::assertCount(0, MappingWriteValidator::validatePayload($list, ['customer_manageable' => 1, 'offer_at_signup' => 1, 'labels' => '{"' . self::GERMAN . '": {"label": "Neu", "description": "Text"}}']));
        static::assertCount(1, MappingWriteValidator::validatePayload($list, ['customer_manageable' => 0, 'offer_at_signup' => 1]));
        static::assertCount(1, MappingWriteValidator::validatePayload($list, ['labels' => '{"de": {"label": "x"}}']));
        static::assertCount(1, MappingWriteValidator::validatePayload($list, ['labels' => '{"' . self::GERMAN . '": {"label": "' . str_repeat('x', 256) . '"}}']));
        static::assertCount(1, MappingWriteValidator::validatePayload($list, ['labels' => '{"' . self::GERMAN . '": {"color": "red"}}']));
    }

    private function customer(?string $newsletter): ContactRecord
    {
        return new ContactRecord(SyncEntity::Customer, 'c', self::CHANNEL, 'a@example.com', newsletterStatus: $newsletter);
    }

    /**
     * @param array<string, array<string, string>> $labels
     *
     * @return array<string, mixed>
     */
    private static function row(string $listId, string $audience, bool $requiresConsent, bool $manageable, int $position = 0, array $labels = [], bool $offer = false): array
    {
        return [
            'list_id' => $listId,
            'audience' => $audience,
            'sales_channel_id' => null,
            'language_id' => null,
            'customer_group_id' => null,
            'requires_consent' => $requiresConsent ? 1 : 0,
            'customer_manageable' => $manageable ? 1 : 0,
            'offer_at_signup' => $offer ? 1 : 0,
            'position' => (string) $position,
            'list_name' => 'List ' . $listId,
            'labels' => $labels === [] ? null : json_encode($labels),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function resolver(array $rows): ListMappingResolver
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn($rows);
        $connection->method('fetchOne')->willReturn(null);

        return new ListMappingResolver($connection, new ListMappingMatcher());
    }
}
