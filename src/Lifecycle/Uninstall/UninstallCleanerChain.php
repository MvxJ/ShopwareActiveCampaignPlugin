<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

final readonly class UninstallCleanerChain
{
    /**
     * @var list<UninstallCleanerInterface>
     */
    private array $cleaners;

    /**
     * @param iterable<UninstallCleanerInterface> $cleaners
     */
    public function __construct(
        iterable $cleaners,
        private LoggerInterface $logger,
    ) {
        $sorted = [];
        foreach ($cleaners as $cleaner) {
            $sorted[] = $cleaner;
        }

        usort(
            $sorted,
            static fn (UninstallCleanerInterface $a, UninstallCleanerInterface $b): int => $b->getPriority() <=> $a->getPriority(),
        );

        $this->cleaners = $sorted;
    }

    public function clean(UninstallContext $context): void
    {
        foreach ($this->cleaners as $cleaner) {
            if ($cleaner->getPriority() < UninstallCleanerInterface::REMOTE_PRIORITY) {
                $cleaner->clean($context);

                continue;
            }

            try {
                $cleaner->clean($context);
            } catch (\Throwable $exception) {
                $this->logger->warning('ActiveCampaign uninstall cleaner {cleaner} failed: {message}', [
                    'cleaner' => $cleaner::class,
                    'message' => $exception->getMessage(),
                    'exception' => $exception,
                ]);
            }
        }
    }

    /**
     * @return list<UninstallCleanerInterface>
     */
    public function getCleaners(): array
    {
        return $this->cleaners;
    }
}
