<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Coupon;

use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStore;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponSource;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignStatus;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Controller\CouponWebhookController;
use Mvx\ActiveCampaign\Coupon\Issue\CouponIssuer;
use Mvx\ActiveCampaign\Coupon\Issue\CouponSubject;
use Mvx\ActiveCampaign\Coupon\Issue\IssueCouponHandler;
use Mvx\ActiveCampaign\Coupon\Issue\IssueCouponMessage;
use Mvx\ActiveCampaign\Coupon\Issue\IssueResult;
use Mvx\ActiveCampaign\Coupon\Issue\PoolExhaustedException;
use Mvx\ActiveCampaign\Coupon\Pool\CouponMaintenance;
use Mvx\ActiveCampaign\Coupon\Pool\PoolRefiller;
use Mvx\ActiveCampaign\Coupon\Privacy\CouponAssignmentData;
use Mvx\ActiveCampaign\Coupon\Redemption\CouponRedeemedHandler;
use Mvx\ActiveCampaign\Coupon\Redemption\CouponRedeemedMessage;
use Mvx\ActiveCampaign\Coupon\Redemption\CouponRedemptionSubscriber;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionHandler;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;
use Mvx\ActiveCampaign\Form\Queue\SubmitFormHandler;
use Mvx\ActiveCampaign\Form\Queue\SubmitFormMessage;
use Mvx\ActiveCampaign\Form\Submission\NewSubmission;
use Mvx\ActiveCampaign\Form\Submission\SubmissionSource;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStatus;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Health\HealthChecker;
use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizeRemoteDataHandler;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataExporter;
use Mvx\ActiveCampaign\Sync\Engine\PermanentSyncException;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingCookie;
use Mvx\ActiveCampaign\Tracking\Event\TrackEventMessage;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventHandler;
use Mvx\ActiveCampaign\Webhook\Queue\ProcessWebhookEventMessage;
use Mvx\ActiveCampaign\Webhook\Security\WebhookTokenStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Order\Aggregate\OrderCustomer\OrderCustomerEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Api\Context\AdminSalesChannelApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Shopware\Core\Test\TestDefaults;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * Coupon codes against the fake ActiveCampaign, one test per acceptance criterion: the automation
 * endpoint (auth, inbox, 202), one code per contact and campaign, reissue rules, the form step before
 * the automation, the flow action, pool top-up and exhaustion (status, health), redemption (tag and
 * event, admin orders do not count) and erasure, export and anonymisation.
 */
#[CoversClass(CouponIssuer::class)]
#[CoversClass(AssignmentStore::class)]
#[CoversClass(PoolRefiller::class)]
#[CoversClass(CouponWebhookController::class)]
#[CoversClass(CouponRedemptionSubscriber::class)]
#[CoversClass(CouponAssignmentData::class)]
final class CouponTest extends TestCase
{
    use AdminApiTestBehaviour;
    use ConnectionTestBehaviour;
    use CouponTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SyncTestBehaviour;

    /** @var array<string, int> handled envelopes per transport */
    private array $handled = [];

    private int $consentRequests = 0;

    protected function setUp(): void
    {
        $this->setUpIndexing([TestDefaults::SALES_CHANNEL], false);
        $this->enableCoupons();
        $this->handled = [];
        foreach ([QueueName::LIVE, QueueName::BULK] as $name) {
            $this->memoryTransport($name)->reset();
        }
    }

    protected function tearDown(): void
    {
        for (; $this->consentRequests > 0; --$this->consentRequests) {
            $this->service(RequestStack::class)->pop();
        }
        $this->tearDownIndexing();
    }

    public function testAutomationEndpointChecksTheTokenStoresTheRequestAndWritesTheField(): void
    {
        $campaign = $this->newCampaign($this->newPromotion(5));
        $token = $this->service(WebhookTokenStore::class)->ensure($this->connectionId);
        $contactId = $this->activeCampaignContact('anna@example.com');

        static::assertSame(Response::HTTP_FORBIDDEN, $this->post('welcome', ['contact' => ['id' => $contactId]], 'wrong-token')->getStatusCode());
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_webhook_event`'));

        $unknown = $this->post('unknown', ['contact' => ['id' => $contactId]], $token);
        static::assertSame([Response::HTTP_ACCEPTED, 'ignored'], [$unknown->getStatusCode(), self::answerStatus($unknown)], 'an unknown campaign is never 410');

        $accepted = $this->post('welcome', ['contact' => ['id' => $contactId, 'email' => 'anna@example.com', 'fields' => ['x' => 'y']]], $token);
        static::assertSame([Response::HTTP_ACCEPTED, 'accepted'], [$accepted->getStatusCode(), self::answerStatus($accepted)]);
        $duplicate = $this->post('welcome', ['contact' => ['id' => $contactId, 'email' => 'anna@example.com', 'fields' => ['x' => 'y']]], $token);
        static::assertSame('duplicate', self::answerStatus($duplicate), 'the same request within a minute is stored once');
        $row = $this->db()->fetchAssociative('SELECT `type`, `payload` FROM `activecampaign_webhook_event`');
        static::assertIsArray($row);
        static::assertSame('coupon_request', $row['type']);
        static::assertStringNotContainsString('fields', self::str($row['payload']), 'only the contact and the campaign are stored');

        $this->runQueue();
        $code = $this->activeCampaign->fieldValues[$contactId][self::FIELD_ID] ?? null;
        static::assertIsString($code);
        static::assertSame('sent', $this->assignmentOf($code)['status']);
        static::assertSame('webhook', $this->assignmentOf($code)['source']);
        static::assertSame(64, \strlen(self::str($this->assignmentOf($code)['email_hash'])), 'only the keyed hash is stored');

        // module switched off: the endpoint answers 202 "ignored"
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'coupons' => false]);
        static::assertSame('ignored', self::answerStatus($this->post('welcome', ['contact' => ['id' => $contactId]], $token)));
        static::assertSame($campaign->id, $this->campaigns()->findByKey($this->connectionId, 'welcome')?->id);
    }

    public function testRequestWithOnlyTheContactIdReadsTheEmailFromActiveCampaign(): void
    {
        $campaign = $this->newCampaign($this->newPromotion(3));
        $contactId = $this->activeCampaignContact('ben@example.com');

        $this->service(IssueCouponHandler::class)(new IssueCouponMessage($this->connectionId, $campaign->id, $contactId, null, CouponSource::Webhook->value));

        static::assertSame(['contacts/' . $contactId, 'fieldValues'], $this->paths());
        static::assertIsString($this->activeCampaign->fieldValues[$contactId][self::FIELD_ID] ?? null);
    }

    public function testOneCodePerContactAndCampaignAndANewCodeOnlyWhenTheOldOneIsUnusable(): void
    {
        $campaign = $this->newCampaign($this->newPromotion(10), ['codeTtlDays' => 30]);

        $first = $this->issue($campaign, 'cara@example.com');
        $again = $this->issue($campaign, 'CARA@example.com ');
        static::assertSame($first->code, $again->code, 'the same contact keeps its code');
        static::assertTrue($again->reused);
        static::assertSame(1, $this->countRows('SELECT COUNT(*) FROM `activecampaign_coupon_assignment`'));
        static::assertNotNull($this->assignmentOf($first->code)['expires_at'], 'per-code validity');
        static::assertNotSame($first->code, $this->issue($campaign, 'dan@example.com')->code, 'another contact gets another code');

        // the code was used in Shopware (core payload): a new code
        $this->db()->executeStatement('UPDATE `promotion_individual_code` SET `payload` = ? WHERE `code` = ?', ['{"orderId":"x"}', $first->code]);
        $used = $this->issue($campaign, 'cara@example.com');
        static::assertNotSame($first->code, $used->code);
        static::assertSame('void', $this->assignmentOf($first->code)['status']);

        // the code was deleted in Shopware: a new code
        $this->db()->executeStatement('DELETE FROM `promotion_individual_code` WHERE `code` = ?', [$used->code]);
        $missing = $this->issue($campaign, 'cara@example.com');
        static::assertNotSame($used->code, $missing->code);

        // the code's own validity ended: the maintenance blocks it in Shopware and a new code follows
        $this->db()->executeStatement('UPDATE `activecampaign_coupon_assignment` SET `expires_at` = ? WHERE `code` = ?', ['2020-01-01 00:00:00.000', $missing->code]);
        static::assertSame(1, $this->service(CouponMaintenance::class)->run(new \DateTimeImmutable())['expired']);
        static::assertSame('expired', $this->assignmentOf($missing->code)['status']);
        static::assertNotNull($this->db()->fetchOne('SELECT `payload` FROM `promotion_individual_code` WHERE `code` = ?', [$missing->code]), 'the checkout refuses the code');
        static::assertNotSame($missing->code, $this->issue($campaign, 'cara@example.com')->code);
    }

    public function testFormSubmissionWritesTheCodeBeforeTheContactEntersTheAutomation(): void
    {
        $campaign = $this->newCampaign($this->newPromotion(3));
        $store = $this->service(SubmissionStore::class);
        $id = $store->insert(new NewSubmission(
            $this->connectionId,
            TestDefaults::SALES_CHANNEL,
            null,
            null,
            SubmissionSource::Cms,
            'eva@example.com',
            ['fields' => ['email' => 'eva@example.com'], 'listId' => null, 'tags' => [], 'automationId' => 8, 'couponCampaignId' => $campaign->id, 'done' => []],
            true,
            'I agree',
            SubmissionStatus::Queued,
            null,
            null,
        ), new \DateTimeImmutable());
        $started = microtime(true);

        $this->service(SubmitFormHandler::class)(new SubmitFormMessage($this->connectionId, $id));

        static::assertSame(['contact/sync', 'fieldValues', 'contactAutomations'], $this->paths(), 'the field is written before the automation starts');
        static::assertLessThan(60, microtime(true) - $started);
        $contactId = (int) array_search('eva@example.com', $this->activeCampaign->contacts, true);
        static::assertSame('form', $this->assignmentOf($this->activeCampaign->fieldValues[$contactId][self::FIELD_ID] ?? '')['source']);
    }

    public function testFlowActionGivesTheCode(): void
    {
        $campaign = $this->newCampaign($this->newPromotion(3));
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'coupons' => true, 'flowBuilder' => true]);

        $this->service(FlowActionHandler::class)(new FlowActionMessage($this->connectionId, 'issue_coupon', 'finn@example.com', null, ['connectionId' => $this->connectionId, 'campaignId' => $campaign->id], time()));

        static::assertSame(['contact/sync', 'fieldValues'], $this->paths());
    }

    public function testPoolIsToppedUpBelowTheWatermarkAndMarkedWhenItCannotBe(): void
    {
        $promotionId = $this->newPromotion();
        $campaign = $this->newCampaign($promotionId, ['lowWatermark' => 5, 'refillBatch' => 10, 'maxCodes' => 12]);
        $maintenance = $this->service(CouponMaintenance::class);

        $maintenance->run(new \DateTimeImmutable());
        static::assertSame(10, $this->service(AssignmentStore::class)->freeCodes($promotionId), 'an empty pool gets one batch');
        static::assertSame(CampaignStatus::Ok, $this->reload($campaign)->status);

        for ($i = 0; $i < 8; ++$i) {
            $this->issue($campaign, 'person' . $i . '@example.com');
        }
        $maintenance->run(new \DateTimeImmutable());
        static::assertSame(12, $this->service(AssignmentStore::class)->totalCodes($promotionId), 'max_codes is respected');
        static::assertSame(CampaignStatus::Low, $this->reload($campaign)->status);
        static::assertSame('max_codes_reached', $this->reload($campaign)->statusReason);

        for ($i = 8; $i < 12; ++$i) {
            $this->issue($campaign, 'person' . $i . '@example.com');
        }
        try {
            $this->issue($campaign, 'late@example.com');
            static::fail('An exhausted pool must throw.');
        } catch (PoolExhaustedException) {
        }
        static::assertSame(CampaignStatus::Exhausted, $this->reload($campaign)->status);
        $report = $this->service(HealthChecker::class)->check(100, 60, null, new \DateTimeImmutable());
        static::assertStringContainsString('coupon campaign welcome: exhausted', $report->summary());
        static::assertSame('critical', $report->level->value);

        // a pattern without room for further codes marks the campaign broken
        $tight = $this->newCampaign($this->newPromotion(0, 'T%d'), ['key' => 'tight', 'refillBatch' => 200]);
        $maintenance->run(new \DateTimeImmutable());
        static::assertSame([CampaignStatus::Broken, 'pattern_exhausted'], [$this->reload($tight)->status, $this->reload($tight)->statusReason]);

        // an inactive promotion: broken, the issuer refuses without touching ActiveCampaign
        $this->repo('promotion')->update([['id' => $promotionId, 'active' => false]], Context::createDefaultContext());
        $this->activeCampaign->requests = [];
        try {
            $this->issue($this->reload($campaign), 'new@example.com');
            static::fail('A broken campaign must refuse.');
        } catch (PermanentSyncException $error) {
            static::assertSame('coupon_campaign_broken', $error->errorCode);
        }
        static::assertSame([CampaignStatus::Broken, 'promotion_inactive'], [$this->reload($campaign)->status, $this->reload($campaign)->statusReason]);
        static::assertSame([], $this->paths());
    }

    public function testUsedCodeIsRedeemedTaggedAndTrackedButAdminOrdersDoNotCount(): void
    {
        $promotionId = $this->newPromotion(3);
        $campaign = $this->newCampaign($promotionId);
        $issued = $this->issue($campaign, 'gina@example.com');
        $this->enableEventTracking();
        $this->giveTrackingConsent();

        $adminContext = $this->salesChannelContext();
        $adminContext->getContext()->assign(['source' => new AdminSalesChannelApiSource(TestDefaults::SALES_CHANNEL, Context::createDefaultContext())]);
        $this->service(CouponRedemptionSubscriber::class)->onOrderPlaced(new CheckoutOrderPlacedEvent($adminContext, $this->order(strtolower($issued->code), $promotionId, 'other@example.com')));
        static::assertSame('sent', $this->assignmentOf($issued->code)['status'], 'orders created in the administration do not count');

        $this->service(CouponRedemptionSubscriber::class)->onOrderPlaced(new CheckoutOrderPlacedEvent($this->salesChannelContext(), $this->order(strtolower($issued->code), $promotionId, 'other@example.com')));

        $row = $this->assignmentOf($issued->code);
        static::assertSame(['redeemed', '10001'], [$row['status'], $row['order_number']]);
        $tracked = $this->messages(TrackEventMessage::class);
        static::assertCount(1, $tracked);
        static::assertSame(['coupon_redeemed', 'other@example.com'], [$tracked[0]->event, $tracked[0]->email]);
        static::assertStringContainsString($issued->code, (string) $tracked[0]->eventData);

        $redeemed = $this->messages(CouponRedeemedMessage::class);
        static::assertCount(1, $redeemed);
        static::assertSame($issued->contactId, $redeemed[0]->contactId, 'the tag goes to the contact the code was given to');
        $this->activeCampaign->requests = [];
        $this->service(CouponRedeemedHandler::class)($redeemed[0]);
        static::assertContains('coupon-redeemed-welcome', $this->activeCampaign->tags);
        static::assertContains('contactTags', $this->paths());

        // the same order again changes nothing
        $this->service(CouponRedemptionSubscriber::class)->onOrderPlaced(new CheckoutOrderPlacedEvent($this->salesChannelContext(), $this->order($issued->code, $promotionId, 'other@example.com')));
        static::assertCount(1, $this->messages(CouponRedeemedMessage::class));
    }

    public function testErasureExportAndAnonymisationCoverTheCodes(): void
    {
        $campaign = $this->newCampaign($this->newPromotion(3));
        $issued = $this->issue($campaign, 'hugo@example.com');
        $subject = new ErasureSubject(['hugo@example.com']);

        $export = $this->service(SubjectDataExporter::class)->export($subject, false);
        $coupon = self::arr(self::arr(self::arr(self::arr($export)['local'] ?? null)['coupons'] ?? null)[0] ?? null);
        static::assertSame([$issued->code, 'welcome', 'sent'], [$coupon['code'] ?? null, $coupon['campaign'] ?? null, $coupon['status'] ?? null]);

        static::assertSame(1, $this->service(CouponAssignmentData::class)->erase($subject, new \DateTimeImmutable()));
        $row = $this->assignmentOf($issued->code);
        static::assertSame(['void', null, null], [$row['status'], $row['email_hash'], $row['remote_contact_id']]);
        static::assertSame([], $this->service(CouponAssignmentData::class)->export($subject));
        static::assertSame(2, $this->service(AssignmentStore::class)->freeCodes((string) $campaign->promotionId), 'the code is not given to anyone else');

        static::assertContains(self::FIELD_ID, $this->service(AnonymizeRemoteDataHandler::class)->fieldIds($this->connectionId), 'anonymisation blanks the coupon field');
    }

    public function testAdministrationRoutesAndCommands(): void
    {
        $promotionId = $this->newPromotion();
        $browser = $this->getBrowser();
        $base = '/api/_action/mvx-active-campaign/coupons/' . $this->connectionId;

        $browser->request('POST', $base, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['key' => 'Win Back', 'name' => 'Win-back', 'promotionId' => $promotionId, 'refillBatch' => 5, 'lowWatermark' => 2], \JSON_THROW_ON_ERROR));
        static::assertSame(Response::HTTP_CREATED, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
        $campaign = self::arr(self::json($browser->getResponse())['campaign'] ?? null);
        $campaignId = self::str($campaign['id'] ?? null);
        static::assertSame(['win-back', 'ok', 5], [$campaign['key'] ?? null, $campaign['status'] ?? null, self::arr($campaign['stats'] ?? null)['free'] ?? null], 'the first batch is generated on save');

        $browser->request('POST', $base, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['key' => 'win-back', 'name' => 'Again'], \JSON_THROW_ON_ERROR));
        static::assertSame(Response::HTTP_BAD_REQUEST, $browser->getResponse()->getStatusCode(), 'keys are unique per connection');

        $browser->request('POST', $base . '/' . $campaignId . '/field');
        static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode(), (string) $browser->getResponse()->getContent());
        static::assertContains('SW_COUPON_WIN_BACK', array_column($this->activeCampaign->fields, 'perstag'));

        $browser->request('GET', $base . '/' . $campaignId . '/url');
        $url = self::str(self::json($browser->getResponse())['url'] ?? null);
        $token = self::str($this->service(WebhookTokenStore::class)->read($this->connectionId));
        static::assertStringEndsWith('/win-back', $url);
        static::assertStringContainsString($token, $url);

        $browser->request('GET', $base);
        $list = self::json($browser->getResponse());
        static::assertSame([true, '%SW_COUPON_WIN_BACK%'], [$list['moduleOn'] ?? null, self::arr(self::arr($list['campaigns'] ?? null)[0] ?? null)['perstag'] ?? null]);
        static::assertStringNotContainsString($token, (string) $browser->getResponse()->getContent());

        $application = new Application(KernelLifecycleManager::getKernel());
        $issue = new CommandTester($application->find('mvx-active-campaign:coupons:issue'));
        static::assertSame(0, $issue->execute(['campaign' => 'win-back', 'email' => 'ivy@example.com', '--format' => 'json']));
        $result = self::arr(json_decode($issue->getDisplay(), true));
        static::assertFalse($result['reused'] ?? null);
        static::assertSame(0, $issue->execute(['campaign' => 'win-back', 'email' => 'ivy@example.com', '--dry-run' => true]));
        static::assertStringContainsString('keeps the code ' . self::str($result['code'] ?? null), $issue->getDisplay());
        static::assertSame(2, $issue->execute(['campaign' => 'unknown', 'email' => 'ivy@example.com']));

        $status = new CommandTester($application->find('mvx-active-campaign:coupons:status'));
        static::assertSame(0, $status->execute(['--format' => 'json']));
        $row = self::arr(self::arr(json_decode($status->getDisplay(), true))[0] ?? null);
        static::assertSame(['win-back', 1, 5], [$row['campaign'] ?? null, $row['sent'] ?? null, $row['total'] ?? null]);

        $refill = new CommandTester($application->find('mvx-active-campaign:coupons:refill'));
        static::assertSame(0, $refill->execute(['campaign' => 'win-back', '--force' => true, '--format' => 'json']));
        static::assertSame(10, $this->service(AssignmentStore::class)->totalCodes($promotionId));

        $browser->request('DELETE', $base . '/' . $campaignId);
        static::assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode());
        static::assertSame(0, $this->countRows('SELECT COUNT(*) FROM `activecampaign_coupon_assignment`'), 'assignments go with the campaign');
    }

    private function issue(CouponCampaign $campaign, string $email): IssueResult
    {
        return $this->service(CouponIssuer::class)->issue(
            $this->service(ConnectionClientProvider::class)->forConnection($this->connectionId),
            $this->reload($campaign),
            new CouponSubject(trim(mb_strtolower($email))),
            CouponSource::Cli,
        );
    }

    private function reload(CouponCampaign $campaign): CouponCampaign
    {
        $reloaded = $this->campaigns()->find($campaign->id);
        static::assertNotNull($reloaded);

        return $reloaded;
    }

    private function activeCampaignContact(string $email): int
    {
        $id = $this->service(ConnectionClientProvider::class)->forConnection($this->connectionId)->contacts()->sync(new ContactPayload($email))->id;
        $this->activeCampaign->requests = [];

        return $id;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function post(string $key, array $data, string $token): Response
    {
        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->setServerParameters([]);
        $browser->request(
            'POST',
            '/api/mvx-active-campaign/coupon/' . $this->connectionId . '/' . $token . '/' . $key,
            $data,
            [],
            ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'REMOTE_ADDR' => '203.0.113.' . random_int(1, 250)],
            http_build_query($data),
        );

        return $browser->getResponse();
    }

    /**
     * @return array<mixed>
     */
    private static function json(Response $response): array
    {
        return self::arr(json_decode((string) $response->getContent(), true));
    }

    /**
     * @return array<mixed>
     */
    private static function arr(mixed $value): array
    {
        static::assertIsArray($value);

        return $value;
    }

    private static function str(mixed $value): string
    {
        static::assertIsString($value);

        return $value;
    }

    private static function answerStatus(Response $response): ?string
    {
        $body = json_decode((string) $response->getContent(), true);

        return \is_array($body) && \is_string($body['status'] ?? null) ? $body['status'] : null;
    }

    /**
     * Handles queued webhook events and coupon requests until the queue is empty.
     */
    private function runQueue(): void
    {
        $this->activeCampaign->requests = [];
        for ($i = 0; $i < 50; ++$i) {
            $sent = array_values([...$this->memoryTransport(QueueName::LIVE)->getSent()]);
            $envelope = $sent[$this->handled[QueueName::LIVE] ?? 0] ?? null;
            if ($envelope === null) {
                return;
            }
            $this->handled[QueueName::LIVE] = ($this->handled[QueueName::LIVE] ?? 0) + 1;
            $message = $envelope->getMessage();
            match (true) {
                $message instanceof ProcessWebhookEventMessage => $this->service(ProcessWebhookEventHandler::class)($message),
                $message instanceof IssueCouponMessage => $this->service(IssueCouponHandler::class)($message),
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
     * @return list<T>
     */
    private function messages(string $class): array
    {
        $messages = [];
        foreach ($this->memoryTransport(QueueName::LIVE)->getSent() as $envelope) {
            if ($envelope->getMessage() instanceof $class) {
                $messages[] = $envelope->getMessage();
            }
        }

        return $messages;
    }

    /**
     * @return list<string>
     */
    private function paths(): array
    {
        return array_map(static fn (array $request): string => $request['path'], $this->activeCampaign->requests);
    }

    private function order(string $code, string $promotionId, string $email): OrderEntity
    {
        $lineItem = new OrderLineItemEntity();
        $lineItem->setId(Uuid::randomHex());
        $lineItem->setType('promotion');
        $lineItem->setPayload(['code' => $code, 'promotionId' => $promotionId]);
        $customer = new OrderCustomerEntity();
        $customer->setEmail($email);
        $order = new OrderEntity();
        $order->setId(Uuid::randomHex());
        $order->setOrderNumber('10001');
        $order->setSalesChannelId(TestDefaults::SALES_CHANNEL);
        $order->setLineItems(new OrderLineItemCollection([$lineItem]));
        $order->setOrderCustomer($customer);

        return $order;
    }

    private function salesChannelContext(): SalesChannelContext
    {
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);

        return $factory->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL);
    }

    private function enableEventTracking(): void
    {
        $config = $this->service(SystemConfigService::class);
        $config->set(Module::EventTracking->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'coupons' => true, 'eventTracking' => true]);
        $this->db()->executeStatement('UPDATE `activecampaign_connection` SET `tracking_account_id` = ? WHERE `id` = ?', ['650000123', Uuid::fromHexToBytes($this->connectionId)]);
        $this->service(ConnectionSecretStore::class)->store($this->connectionId, SecretField::EventKey, 'event-key-0000000000000000000000');
        $this->resetConnections();
    }

    private function giveTrackingConsent(): void
    {
        $this->service(RequestStack::class)->push(new Request([], [], [], [TrackingCookie::NAME => TrackingCookie::VALUE]));
        ++$this->consentRequests;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = static::getContainer()->get($class);
        static::assertInstanceOf($class, $service);

        return $service;
    }
}
