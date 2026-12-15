<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Lifecycle;

use Mvx\ActiveCampaign\MvxActiveCampaign;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Shopware Store review: installing, updating and activating the plugin must not call external
 * services. The plugin runs no code of its own in these steps except its migrations, and the
 * migrations use neither the API client nor any HTTP or socket function. Only the uninstall
 * contacts ActiveCampaign (removing the plugin's webhooks of existing connections).
 */
#[CoversClass(MvxActiveCampaign::class)]
final class NoNetworkOnLifecycleTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src';

    private const NETWORK_PATTERN = '/\\\\Api\\\\|HttpClient|curl_|file_get_contents|fopen\(|fsockopen|stream_socket_client|SoapClient/';

    public function testThePluginClassHasNoInstallUpdateOrActivateHook(): void
    {
        $hooks = ['install', 'postInstall', 'update', 'postUpdate', 'activate', 'deactivate'];
        $declared = array_map(
            static fn (\ReflectionMethod $method): string => $method->getName(),
            array_filter(
                (new \ReflectionClass(MvxActiveCampaign::class))->getMethods(),
                static fn (\ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === MvxActiveCampaign::class,
            ),
        );

        static::assertSame([], array_values(array_intersect($hooks, $declared)));
    }

    public function testMigrationsMakeNoNetworkCalls(): void
    {
        $files = glob(self::SRC . '/Migration/*.php');
        static::assertNotEmpty($files);

        foreach ($files as $file) {
            static::assertDoesNotMatchRegularExpression(self::NETWORK_PATTERN, (string) file_get_contents($file), basename($file));
        }
    }

    public function testNoServiceListensToPluginLifecycleEvents(): void
    {
        $listeners = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php'
                && preg_match('/Shopware\\\\Core\\\\Framework\\\\Plugin\\\\Event\\\\|PluginLifecycleService/', (string) file_get_contents($file->getPathname())) === 1) {
                $listeners[] = $file->getPathname();
            }
        }

        static::assertSame([], $listeners);
    }
}
