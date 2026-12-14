<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Form;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Form\Abuse\FormRateLimiter;
use Mvx\ActiveCampaign\Form\ContactForm\ContactFormSubscriber;
use Mvx\ActiveCampaign\Form\FormException;
use Mvx\ActiveCampaign\Form\Queue\SubmitFormHandler;
use Mvx\ActiveCampaign\Form\Queue\SubmitFormMessage;
use Mvx\ActiveCampaign\Form\Submission\SubmissionPruner;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Mvx\ActiveCampaign\StoreApi\Route\FormSubmitRoute;
use Mvx\ActiveCampaign\Sync\Queue\QueueName;
use Mvx\ActiveCampaign\Tests\Integration\Connection\ConnectionTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\IndexerTestBehaviour;
use Mvx\ActiveCampaign\Tests\Integration\Sync\SyncTestBehaviour;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\ContactForm\Event\ContactFormEvent;
use Shopware\Core\Content\Flow\Dispatching\CachedFlowLoader;
use Shopware\Core\Content\MailTemplate\Service\Event\MailBeforeValidateEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexerRegistry;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\RateLimiter\RateLimiter;
use Shopware\Core\Framework\RateLimiter\RateLimiterFactory;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Test\TestCaseBase\SalesChannelApiTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\DataBag\DataBag;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Integration\Traits\OrderFixture;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/**
 * CMS forms against a fake ActiveCampaign: the Store API submit with the slot config read on the
 * server, per-field errors, honeypot and rate limit, double opt-in (nothing to ActiveCampaign before
 * the confirmation), the queue handler, the captcha of the storefront route, the rendered page, the
 * contact form switch and the retention.
 */
#[CoversClass(FormSubmitRoute::class)]
#[CoversClass(SubmitFormHandler::class)]
#[CoversClass(ContactFormSubscriber::class)]
#[CoversClass(SubmissionPruner::class)]
final class FormTest extends TestCase
{
    use ConnectionTestBehaviour;
    use IndexerTestBehaviour;
    use IntegrationTestBehaviour;
    use OrderFixture;
    use SalesChannelApiTestBehaviour;
    use SyncTestBehaviour;

    private KernelBrowser $browser;

    private string $channelId;

    /** @var list<array<string, mixed>> */
    private array $mails = [];

    private ?\Closure $mailListener = null;

    private string $cmsPageId = '';

    protected function setUp(): void
    {
        $this->channelId = Uuid::randomHex();
        $this->browser = $this->createCustomSalesChannelBrowser(['id' => $this->channelId]);
        $this->setUpIndexing([$this->channelId], false);
        $this->config()->set(Module::CmsForms->configKey(), true);
        $this->setModuleToggles($this->connectionId, ['contacts' => true, 'cmsForms' => true]);
        $this->setDoubleOptIn('shopware');

        $registry = static::getContainer()->get(EntityIndexerRegistry::class);
        static::assertInstanceOf(EntityIndexerRegistry::class, $registry);
        $registry->index(false, [], ['flow.indexer']);
        $flowLoader = static::getContainer()->get(CachedFlowLoader::class);
        if (method_exists($flowLoader, 'reset')) {
            $flowLoader->reset();
        }
        $this->mailListener = function (MailBeforeValidateEvent $event): void {
            $this->mails[] = $event->getTemplateData();
        };
        $this->dispatcher()->addListener(MailBeforeValidateEvent::class, $this->mailListener);
    }

    protected function tearDown(): void
    {
        if ($this->mailListener !== null) {
            $this->dispatcher()->removeListener(MailBeforeValidateEvent::class, $this->mailListener);
        }
        $this->tearDownIndexing();
    }

    public function testDoubleOptInSendsTheMailAndNothingReachesActiveCampaignBeforeTheConfirmation(): void
    {
        $slotId = $this->createForm(['listId' => '3', 'tags' => ['cms-form'], 'automationId' => '8']);

        $answer = $this->submit($slotId, [
            'fields' => ['email' => ' Ann@Example.com ', 'firstName' => 'Ann'],
            'consent' => true,
            // never taken from the request
            'listId' => 99,
            'tags' => ['evil'],
            'automationId' => 77,
        ]);

        static::assertSame(200, $answer['status'], (string) json_encode($answer['body']));
        static::assertSame('pending_confirmation', $answer['body']['status']);
        $row = $this->onlySubmission();
        static::assertSame('pending_confirmation', $row['status']);
        static::assertSame('ann@example.com', $row['email']);
        static::assertSame(['email' => 'ann@example.com', 'firstName' => 'Ann'], $row['payload']['fields']);
        static::assertSame(3, $row['payload']['listId']);
        static::assertSame(['cms-form'], $row['payload']['tags']);
        static::assertSame(8, $row['payload']['automationId']);
        static::assertNotEmpty($row['consent_text']);
        static::assertNotNull($row['ip_hash']);
        static::assertSame([], $this->formMessages(), 'nothing is queued before the confirmation');

        static::assertCount(1, $this->mails, 'the default flow sends the double opt-in mail');
        $url = $this->mails[0]['url'] ?? null;
        static::assertIsString($url);
        static::assertMatchesRegularExpression('#^http://localhost/mvx-active-campaign/form/confirm/([0-9a-f]{32})/([A-Za-z0-9_-]+)$#', $url);
        preg_match('#/confirm/([0-9a-f]{32})/([A-Za-z0-9_-]+)$#', $url, $match);
        $id = $match[1] ?? '';
        $token = $match[2] ?? '';

        static::assertSame(404, $this->confirm($id, 'wrong-token-' . $token)['status']);
        static::assertSame([], $this->formMessages());

        $confirmed = $this->confirm($id, $token);
        static::assertSame(200, $confirmed['status']);
        static::assertSame('confirmed', $confirmed['body']['status']);
        static::assertCount(1, $this->formMessages());
        static::assertSame('queued', $this->onlySubmission()['status']);

        static::assertSame(200, $this->confirm($id, $token)['status'], 'a second click shows the same success');
        static::assertCount(1, $this->formMessages(), 'and queues nothing again');
        static::assertSame([], $this->activeCampaign->requests);
    }

    public function testDoubleOptInModeNoneQueuesAtOnce(): void
    {
        $this->setDoubleOptIn('none');
        $slotId = $this->createForm(['listId' => '3']);

        $answer = $this->submit($slotId, ['fields' => ['email' => 'bob@example.com', 'firstName' => 'Bob'], 'consent' => true]);

        static::assertSame('accepted', $answer['body']['status']);
        static::assertSame('queued', $this->onlySubmission()['status']);
        static::assertCount(1, $this->formMessages());
        static::assertSame([], $this->mails);
    }

    public function testValidationErrorsPointAtTheFields(): void
    {
        $slotId = $this->createForm(['listId' => '3']);

        $answer = $this->submit($slotId, ['fields' => ['email' => 'not-an-address', 'firstName' => '  ']]);

        static::assertSame(400, $answer['status']);
        static::assertSame(['/consent', '/fields/email', '/fields/firstName'], self::pointers($answer['body']));
        static::assertSame(0, $this->submissionCount());
    }

    public function testUnknownForeignOrDisabledFormsAreNotFound(): void
    {
        static::assertSame(404, $this->submit(Uuid::randomHex(), ['fields' => ['email' => 'a@example.com']])['status']);

        $foreign = $this->createForm(['connectionId' => Uuid::randomHex()]);
        static::assertSame(404, $this->submit($foreign, ['fields' => ['email' => 'a@example.com'], 'consent' => true])['status']);

        $slotId = $this->createForm([]);
        $this->setModuleToggles($this->connectionId, ['contacts' => true]);
        static::assertSame(404, $this->submit($slotId, ['fields' => ['email' => 'a@example.com', 'firstName' => 'A'], 'consent' => true])['status']);
        static::assertSame(0, $this->submissionCount());
    }

    public function testFilledHoneypotAnswersLikeASubmitButStoresNothing(): void
    {
        $slotId = $this->createForm([]);

        $answer = $this->submit($slotId, ['fields' => ['email' => 'bot@example.com', 'firstName' => 'Bot'], 'consent' => true, 'hp' => 'http://spam']);

        static::assertSame(200, $answer['status']);
        static::assertSame('pending_confirmation', $answer['body']['status']);
        static::assertSame(0, $this->submissionCount());
        static::assertSame([], $this->mails);
    }

    public function testSubmitsAreRateLimitedPerClientAndForm(): void
    {
        $this->setDoubleOptIn('none');
        $slotId = $this->createForm([]);
        // the test environment replaces every limiter by a no-limit one: register the real policy again
        $this->enableRateLimit(FormRateLimiter::ROUTE_IP, 5, '10 minutes');

        $route = static::getContainer()->get(FormSubmitRoute::class);
        static::assertInstanceOf(FormSubmitRoute::class, $route);
        $factory = static::getContainer()->get(SalesChannelContextFactory::class);
        static::assertInstanceOf(AbstractSalesChannelContextFactory::class, $factory);
        $context = $factory->create(Uuid::randomHex(), $this->channelId);
        $request = Request::create('/store-api/mvx-active-campaign/form/' . $slotId, 'POST', server: ['REMOTE_ADDR' => '203.0.113.9']);
        $submit = static fn (int $i) => $route->submit($slotId, new RequestDataBag(['fields' => ['email' => 'r' . $i . '-' . $slotId . '@example.com', 'firstName' => 'R'], 'consent' => true]), $context, $request);

        for ($i = 0; $i < 5; ++$i) {
            static::assertSame('accepted', $submit($i)->getStatus());
        }
        try {
            $submit(6);
            static::fail('the sixth submit is refused');
        } catch (FormException $e) {
            static::assertSame(429, $e->getStatusCode());
            static::assertSame(FormException::TOO_MANY_REQUESTS, $e->getErrorCode());
            static::assertGreaterThan(0, $e->retryAfter());
        }
        static::assertSame(5, $this->submissionCount());
    }

    public function testHandlerSendsContactListTagsAndAutomationAndContinuesAfterAFailure(): void
    {
        $this->setDoubleOptIn('none');
        $slotId = $this->createForm(['listId' => '3', 'tags' => ['cms-form'], 'automationId' => '8']);
        $this->submit($slotId, ['fields' => ['email' => 'cara@example.com', 'firstName' => 'Cara', 'lastName' => ''], 'consent' => true]);
        $message = $this->formMessages()[0];
        $this->activeCampaign->override('POST', 'contactAutomations', FakeActiveCampaign::json(['message' => 'down'], 503));

        $this->handler()($message);

        static::assertSame(['contact/sync', 'contactLists', 'tags', 'tags', 'tags', 'contactTags', 'contactAutomations'], $this->paths(), 'the tag is looked up, then created');
        $sync = json_decode((string) $this->activeCampaign->requests[0]['body'], true);
        static::assertSame(['contact' => ['email' => 'cara@example.com', 'firstName' => 'Cara']], $sync, 'empty values are not sent');
        $row = $this->onlySubmission();
        static::assertSame('queued', $row['status'], 'a temporary error keeps the row for the retry');
        static::assertSame(['contact', 'list', 'tag:cms-form'], $row['payload']['done']);

        $this->activeCampaign = FakeActiveCampaign::install(static::getContainer())->account((string) parse_url($this->apiUrl(), \PHP_URL_HOST), self::TOKEN);
        $this->handler()($message->withAttempt(1));

        static::assertSame(['contactAutomations'], $this->paths(), 'finished steps are skipped');
        $body = json_decode((string) $this->activeCampaign->requests[0]['body'], true);
        $automation = \is_array($body) ? ($body['contactAutomation'] ?? null) : null;
        static::assertIsArray($automation);
        static::assertSame(8, $automation['automation'] ?? null);
        static::assertIsInt($automation['contact'] ?? null);
        static::assertSame('sent', $this->onlySubmission()['status']);
    }

    public function testStorefrontRouteRejectsAWrongCaptcha(): void
    {
        $this->setDoubleOptIn('none');
        $slotId = $this->createForm([]);
        $this->config()->set('core.basicInformation.activeCaptchasV2', ['basicCaptcha' => ['name' => 'basicCaptcha', 'isActive' => true]]);

        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->request('POST', 'http://localhost/mvx-active-campaign/form/' . $slotId, [
            'fields' => ['email' => 'dan@example.com', 'firstName' => 'Dan'],
            'consent' => '1',
            'shopware_basic_captcha_confirm' => 'wrong',
        ], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        $body = json_decode((string) $browser->getResponse()->getContent(), true);
        $first = \is_array($body) ? ($body[0] ?? null) : null;
        static::assertIsArray($first);
        static::assertSame('invalid_captcha', $first['error'] ?? null);
        static::assertSame(0, $this->submissionCount());
    }

    public function testStorefrontRouteMapsErrorsToFields(): void
    {
        $slotId = $this->createForm([]);
        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->request('POST', 'http://localhost/mvx-active-campaign/form/' . $slotId, ['fields' => ['email' => 'x']], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        static::assertSame(400, $browser->getResponse()->getStatusCode());
        $body = json_decode((string) $browser->getResponse()->getContent(), true);
        $errors = \is_array($body) && \is_array($body['errors'] ?? null) ? array_column($body['errors'], 'message', 'pointer') : [];
        static::assertSame('Please enter a valid e-mail address.', $errors['/fields/email'] ?? null);
        static::assertSame('Please confirm your consent.', $errors['/consent'] ?? null);
        static::assertSame('Please fill in this field.', $errors['/fields/firstName'] ?? null);
    }

    public function testRenderedPageHasNoVisitorDataNoEmbedScriptAndOneCookieEntry(): void
    {
        $slotId = $this->createForm(['listId' => '3'], true);
        $landingPageId = $this->landingPage($slotId);
        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->followRedirects();

        $browser->request('GET', 'http://localhost/landingPage/' . $landingPageId);
        $html = (string) $browser->getResponse()->getContent();
        static::assertSame(200, $browser->getResponse()->getStatusCode());
        static::assertStringContainsString('data-mvx-ac-form-options', $html);
        static::assertStringContainsString('name="fields[email]"', $html);
        static::assertStringContainsString('data-mvx-ac-embed-placeholder', $html);
        static::assertDoesNotMatchRegularExpression('#<script[^>]+activehosted\.com#', $html, 'no embed script before consent');

        $this->browser->request('POST', '/store-api/cms/' . $this->cmsPageId, ['landingPageId' => $landingPageId]);
        $page = (string) $this->browser->getResponse()->getContent();
        static::assertStringContainsString('"apiAlias":"mvx_active_campaign_native_form"', $page, 'headless clients get the field definitions');
        static::assertStringContainsString('"apiAlias":"mvx_active_campaign_embed_form"', $page);

        $browser->request('GET', 'http://localhost/cookie/offcanvas');
        static::assertSame(1, substr_count((string) $browser->getResponse()->getContent(), 'id="cookie_mvx-active-campaign-forms"'));
    }

    public function testContactFormIsSentOnlyWhenTheConnectionSwitchIsOn(): void
    {
        $event = new ContactFormEvent(Context::createDefaultContext(), $this->channelId, new MailRecipientStruct([]), new DataBag(['email' => 'eve@example.com', 'firstName' => 'Eve', 'comment' => 'Hello']));

        $this->dispatcher()->dispatch($event, ContactFormEvent::EVENT_NAME);
        static::assertSame(0, $this->submissionCount(), 'off by default');

        $this->db()->executeStatement('UPDATE activecampaign_connection SET contact_form_sync = 1, contact_form_tag = ? WHERE id = ?', ['contact-request', Uuid::fromHexToBytes($this->connectionId)]);
        $this->resetConnections();
        $this->dispatcher()->dispatch($event, ContactFormEvent::EVENT_NAME);

        $row = $this->onlySubmission();
        static::assertSame('queued', $row['status']);
        static::assertSame(['email' => 'eve@example.com', 'firstName' => 'Eve'], $row['payload']['fields'], 'the message is not sent');
        static::assertNull($row['payload']['listId'], 'no list: a contact request is no marketing consent');
        static::assertSame(['contact-request'], $row['payload']['tags']);
        static::assertCount(1, $this->formMessages());
    }

    public function testRetentionBlanksPersonalValuesAndDeletingTheContactReducesTheConsentProof(): void
    {
        $this->setDoubleOptIn('none');
        $slotId = $this->createForm([]);
        $this->submit($slotId, ['fields' => ['email' => 'fay@example.com', 'firstName' => 'Fay'], 'consent' => true]);
        $this->setDoubleOptIn('shopware');
        $this->submit($slotId, ['fields' => ['email' => 'gil@example.com', 'firstName' => 'Gil'], 'consent' => true]);
        $this->db()->executeStatement("UPDATE activecampaign_form_submission SET status = IF(status = 'queued', 'sent', status), created_at = ?", [(new \DateTimeImmutable('-40 days'))->format(Defaults::STORAGE_DATE_TIME_FORMAT)]);

        $pruner = static::getContainer()->get(SubmissionPruner::class);
        static::assertInstanceOf(SubmissionPruner::class, $pruner);
        $pruner->run(new \DateTimeImmutable());

        $rows = $this->db()->fetchAllAssociative('SELECT status, email, payload, confirm_hash, email_hash, ip_hash, consent_text, blanked_at FROM activecampaign_form_submission ORDER BY status');
        static::assertSame(['expired', 'sent'], array_column($rows, 'status'), 'unconfirmed submissions expire');
        foreach ($rows as $row) {
            static::assertNull($row['email']);
            static::assertNull($row['payload']);
            static::assertNull($row['confirm_hash']);
            static::assertNotNull($row['blanked_at']);
            static::assertIsString($row['email_hash']);
            static::assertSame(64, \strlen($row['email_hash']), 'proof kept');
            static::assertNotNull($row['ip_hash']);
            static::assertNotEmpty($row['consent_text']);
        }

        $customerId = $this->newCustomerId();
        $this->db()->executeStatement('UPDATE customer SET email = ? WHERE id = ?', ['FAY@example.com', Uuid::fromHexToBytes($customerId)]);
        $this->repo('customer')->delete([['id' => $customerId]], Context::createDefaultContext());

        $hasher = static::getContainer()->get(EmailHasher::class);
        static::assertInstanceOf(EmailHasher::class, $hasher);
        $reduced = $this->db()->fetchAssociative('SELECT status, email_hash, ip_hash, consent_text FROM activecampaign_form_submission WHERE email_hash = ?', [$hasher->hash('fay@example.com')]);
        static::assertIsArray($reduced, 'deleting the contact keeps a reduced proof with the keyed hash');
        static::assertSame('sent', $reduced['status']);
        static::assertNull($reduced['ip_hash']);
        static::assertNotEmpty($reduced['consent_text']);
        static::assertSame([], $this->db()->fetchFirstColumn('SELECT id FROM activecampaign_form_submission WHERE email_hash = ?', [hash('sha256', 'fay@example.com')]), 'the plain hash is gone');
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createForm(array $config, bool $withEmbed = false): string
    {
        $slotId = Uuid::randomHex();
        $this->cmsPageId = Uuid::randomHex();
        $values = $config + [
            'connectionId' => $this->connectionId,
            'fields' => [
                ['target' => 'email', 'label' => 'E-mail', 'required' => true],
                ['target' => 'firstName', 'label' => 'First name', 'required' => true],
                ['target' => 'lastName', 'label' => 'Last name'],
            ],
            'consent' => true,
            'title' => 'Newsletter',
        ];
        $slotConfig = [];
        foreach ($values as $name => $value) {
            $slotConfig[$name] = ['source' => 'static', 'value' => $value];
        }

        $blocks = [[
            'position' => 0,
            'type' => 'mvx-ac-form',
            'sectionPosition' => 'main',
            'slots' => [['id' => $slotId, 'type' => 'mvx-ac-form', 'slot' => 'content', 'config' => $slotConfig]],
        ]];
        if ($withEmbed) {
            $blocks[] = [
                'position' => 1,
                'type' => 'mvx-ac-form-embed',
                'sectionPosition' => 'main',
                'slots' => [['type' => 'mvx-ac-form-embed', 'slot' => 'content', 'config' => [
                    'connectionId' => ['source' => 'static', 'value' => $this->connectionId],
                    'formId' => ['source' => 'static', 'value' => '5'],
                    'embedHost' => ['source' => 'static', 'value' => 'shop.activehosted.com'],
                ]]],
            ];
        }

        $this->repo('cms_page')->create([[
            'id' => $this->cmsPageId,
            'name' => 'Form test',
            'type' => 'landingpage',
            'sections' => [['position' => 0, 'type' => 'default', 'blocks' => $blocks]],
        ]], Context::createDefaultContext());

        return $slotId;
    }

    private function landingPage(string $slotId): string
    {
        $id = Uuid::randomHex();
        $this->repo('landing_page')->create([[
            'id' => $id,
            'name' => 'Form landing page ' . $slotId,
            'url' => 'form-' . $slotId,
            'active' => true,
            'cmsPageId' => $this->cmsPageId,
            'salesChannels' => [['id' => $this->channelId]],
        ]], Context::createDefaultContext());

        return $id;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{status: int, body: array<mixed>}
     */
    private function submit(string $slotId, array $body): array
    {
        $this->browser->request('POST', '/store-api/mvx-active-campaign/form/' . $slotId, [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($body));

        return $this->answer();
    }

    /**
     * @return array{status: int, body: array<mixed>}
     */
    private function confirm(string $id, string $token): array
    {
        $this->browser->request('POST', '/store-api/mvx-active-campaign/form/confirm', [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode(['id' => $id, 'token' => $token]));

        return $this->answer();
    }

    /**
     * @return array{status: int, body: array<mixed>}
     */
    private function answer(): array
    {
        $body = json_decode((string) $this->browser->getResponse()->getContent(), true);

        return ['status' => $this->browser->getResponse()->getStatusCode(), 'body' => \is_array($body) ? $body : []];
    }

    /**
     * @return array{status: mixed, email: mixed, consent_text: mixed, ip_hash: mixed, payload: array<string, mixed>}
     */
    private function onlySubmission(): array
    {
        $rows = $this->db()->fetchAllAssociative('SELECT * FROM ' . SubmissionStore::TABLE);
        static::assertCount(1, $rows);
        $row = $rows[0];
        $payload = \is_string($row['payload']) ? json_decode($row['payload'], true) : null;
        static::assertIsArray($payload);
        $typed = [];
        foreach ($payload as $key => $value) {
            $typed[(string) $key] = $value;
        }

        return ['status' => $row['status'], 'email' => $row['email'], 'consent_text' => $row['consent_text'], 'ip_hash' => $row['ip_hash'], 'payload' => $typed];
    }

    /**
     * @param array<mixed> $body
     *
     * @return list<string> sorted violation pointers of a Store API error answer
     */
    private static function pointers(array $body): array
    {
        $pointers = [];
        foreach (\is_array($body['errors'] ?? null) ? $body['errors'] : [] as $error) {
            $pointer = \is_array($error) && \is_array($error['source'] ?? null) ? ($error['source']['pointer'] ?? null) : null;
            if (\is_string($pointer)) {
                $pointers[] = $pointer;
            }
        }
        sort($pointers);

        return $pointers;
    }

    private function submissionCount(): int
    {
        return $this->countRows('SELECT COUNT(*) FROM ' . SubmissionStore::TABLE);
    }

    /**
     * @return list<SubmitFormMessage>
     */
    private function formMessages(): array
    {
        $messages = [];
        foreach ($this->memoryTransport(QueueName::LIVE)->getSent() as $envelope) {
            if ($envelope->getMessage() instanceof SubmitFormMessage) {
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

    private function handler(): SubmitFormHandler
    {
        $handler = static::getContainer()->get(SubmitFormHandler::class);
        static::assertInstanceOf(SubmitFormHandler::class, $handler);

        return $handler;
    }

    private function apiUrl(): string
    {
        $url = $this->db()->fetchOne('SELECT api_url FROM activecampaign_connection WHERE id = ?', [Uuid::fromHexToBytes($this->connectionId)]);
        static::assertIsString($url);

        return $url;
    }

    private function enableRateLimit(string $route, int $limit, string $interval): void
    {
        $rateLimiter = static::getContainer()->get(RateLimiter::class);
        static::assertInstanceOf(RateLimiter::class, $rateLimiter);
        $arguments = [['id' => $route, 'enabled' => true, 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => $interval], new CacheStorage(new ArrayAdapter()), $this->config()];
        $parameters = (new \ReflectionMethod(RateLimiterFactory::class, '__construct'))->getParameters();
        if (($parameters[3] ?? null)?->getName() === 'clock') {
            // Shopware 6.7 adds the clock
            $arguments[] = new NativeClock();
        }
        $factory = (new \ReflectionClass(RateLimiterFactory::class))->newInstanceArgs($arguments);
        $rateLimiter->registerLimiterFactory($route, $factory);
    }

    private function setDoubleOptIn(string $mode): void
    {
        $this->db()->executeStatement('UPDATE activecampaign_connection SET double_opt_in_mode = ? WHERE id = ?', [$mode, Uuid::fromHexToBytes($this->connectionId)]);
        $this->resetConnections();
    }

    private function config(): SystemConfigService
    {
        $config = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $config);

        return $config;
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = static::getContainer()->get('event_dispatcher');
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }
}
