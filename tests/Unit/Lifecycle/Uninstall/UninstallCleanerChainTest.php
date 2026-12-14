<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Lifecycle\Uninstall;

use Mvx\ActiveCampaign\Lifecycle\Uninstall\UninstallCleanerChain;
use Mvx\ActiveCampaign\Lifecycle\Uninstall\UninstallCleanerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

#[CoversClass(UninstallCleanerChain::class)]
final class UninstallCleanerChainTest extends TestCase
{
    public function testCleanersRunByDescendingPriority(): void
    {
        $calls = new \ArrayObject();
        $chain = new UninstallCleanerChain([
            $this->cleaner('local', 0, $calls),
            $this->cleaner('tables', -100, $calls),
            $this->cleaner('remote', 200, $calls),
            $this->cleaner('queue', 50, $calls),
        ], new NullLogger());

        $chain->clean($this->createStub(UninstallContext::class));

        static::assertSame(['remote', 'queue', 'local', 'tables'], $calls->getArrayCopy());
    }

    public function testRemoteFailureIsLoggedAndDoesNotStopUninstall(): void
    {
        $calls = new \ArrayObject();
        $logger = new class() extends NullLogger {
            /**
             * @var list<string>
             */
            public array $warnings = [];

            public function warning(\Stringable|string $message, array $context = []): void
            {
                $this->warnings[] = (string) $message;
            }
        };

        $chain = new UninstallCleanerChain([
            $this->cleaner('remote', UninstallCleanerInterface::REMOTE_PRIORITY, $calls, new \RuntimeException('API down')),
            $this->cleaner('local', 0, $calls),
        ], $logger);

        $chain->clean($this->createStub(UninstallContext::class));

        static::assertSame(['remote', 'local'], $calls->getArrayCopy());
        static::assertCount(1, $logger->warnings);
    }

    public function testLocalFailureAbortsUninstall(): void
    {
        $calls = new \ArrayObject();
        $chain = new UninstallCleanerChain([
            $this->cleaner('local', 0, $calls, new \RuntimeException('Database error')),
            $this->cleaner('tables', -100, $calls),
        ], new NullLogger());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Database error');

        try {
            $chain->clean($this->createStub(UninstallContext::class));
        } finally {
            static::assertSame(['local'], $calls->getArrayCopy());
        }
    }

    /**
     * @param \ArrayObject<int, string> $calls
     */
    private function cleaner(string $name, int $priority, \ArrayObject $calls, ?\Throwable $failure = null): UninstallCleanerInterface
    {
        return new class($name, $priority, $calls, $failure) implements UninstallCleanerInterface {
            /**
             * @param \ArrayObject<int, string> $calls
             */
            public function __construct(
                private readonly string $name,
                private readonly int $priority,
                private readonly \ArrayObject $calls,
                private readonly ?\Throwable $failure,
            ) {
            }

            public function clean(UninstallContext $context): void
            {
                $this->calls->append($this->name);

                if ($this->failure !== null) {
                    throw $this->failure;
                }
            }

            public function getPriority(): int
            {
                return $this->priority;
            }
        };
    }
}
