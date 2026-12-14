<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Admin;

use Mvx\ActiveCampaign\Admin\Controller\StatusController;
use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\Module;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\AdminApiTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\System\SystemConfig\SystemConfigService;

#[CoversClass(StatusController::class)]
final class StatusControllerTest extends TestCase
{
    use AdminApiTestBehaviour;
    use IntegrationTestBehaviour;

    public function testStatusListsVersionAndModules(): void
    {
        $systemConfig = static::getContainer()->get(SystemConfigService::class);
        static::assertInstanceOf(SystemConfigService::class, $systemConfig);
        $systemConfig->set(Module::Contacts->configKey(), false);
        $systemConfig->set(Module::DeepData->configKey(), true);

        $browser = $this->getBrowser();
        $browser->request('GET', '/api/_action/mvx-active-campaign/status');

        $response = $browser->getResponse();
        $content = (string) $response->getContent();
        static::assertSame(200, $response->getStatusCode(), $content);

        $body = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($body);
        static::assertIsString($body['version']);
        static::assertIsArray($body['modules']);
        static::assertCount(\count(Module::cases()), $body['modules']);
        static::assertFalse($body['modules']['contacts']);
        static::assertTrue($body['modules']['deepData']);
        static::assertIsArray($body['businessEvents']);
        static::assertCount(\count(BusinessEvent::cases()), $body['businessEvents']);
        static::assertSame(['name' => 'customer_registered', 'group' => 'customer', 'enabledByDefault' => true], $body['businessEvents'][0]);
    }
}
