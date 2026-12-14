<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Rule;

use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Anonymous sales channel contexts (no cart, no customer) per sales channel and language, created
 * once per process; the rule evaluator clones them per customer. A language that the channel does
 * not offer falls back to the channel's default language.
 */
final class BaseContextProvider implements ResetInterface
{
    /** @var array<string, SalesChannelContext|null> */
    private array $contexts = [];

    public function __construct(
        #[Autowire(service: 'Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory')]
        private readonly AbstractSalesChannelContextFactory $factory,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private readonly LoggerInterface $logger,
    ) {
    }

    public function get(string $salesChannelId, ?string $languageId): ?SalesChannelContext
    {
        $key = $salesChannelId . '|' . ($languageId ?? '');
        if (\array_key_exists($key, $this->contexts)) {
            return $this->contexts[$key];
        }

        $context = null;
        foreach ($languageId === null ? [[]] : [[SalesChannelContextService::LANGUAGE_ID => $languageId], []] as $options) {
            try {
                $context = $this->factory->create(Uuid::randomHex(), $salesChannelId, $options);

                break;
            } catch (\Throwable $error) {
                if ($options === []) {
                    $this->logger->warning('ActiveCampaign tag rules: no sales channel context', [
                        'salesChannelId' => $salesChannelId,
                        'error' => $error->getMessage(),
                    ]);
                }
            }
        }

        return $this->contexts[$key] = $context;
    }

    public function reset(): void
    {
        $this->contexts = [];
    }
}
