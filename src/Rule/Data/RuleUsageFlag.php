<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Data;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Rule\Condition\ActiveCampaignContactRule;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Whether any rule uses an ActiveCampaign condition. Cached in cache.object and invalidated when
 * rule conditions are written or deleted, so shops without such rules never load ActiveCampaign
 * data into their contexts.
 */
final class RuleUsageFlag implements EventSubscriberInterface, ResetInterface
{
    public const CACHE_KEY = 'mvx_active_campaign.rule_usage';

    private ?bool $used = null;

    public function __construct(
        private readonly Connection $connection,
        #[Autowire(service: 'cache.object')]
        private readonly CacheInterface $cache,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'rule_condition.written' => 'invalidate',
            'rule_condition.deleted' => 'invalidate',
            'rule.deleted' => 'invalidate',
        ];
    }

    public function anyRuleUsesAcConditions(): bool
    {
        return $this->used ??= $this->cache->get(self::CACHE_KEY, fn (): bool => $this->connection->fetchOne(
            'SELECT 1 FROM `rule_condition` WHERE `type` LIKE :prefix LIMIT 1',
            ['prefix' => ActiveCampaignContactRule::PREFIX . '%'],
        ) !== false);
    }

    public function invalidate(): void
    {
        $this->used = null;
        $this->cache->delete(self::CACHE_KEY);
    }

    public function reset(): void
    {
        $this->used = null;
    }
}
