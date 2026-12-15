<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Sync\Queue\QueueInspector;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Health check of the integration (command mvx-active-campaign:health, admin API route health):
 * active connections, failed records, the age of the oldest queued message and the checks of
 * HealthCheckContributorInterface implementations (coupon pools). Database only, no
 * ActiveCampaign call. A database error gives UNKNOWN.
 */
final readonly class HealthChecker
{
    public const DEFAULT_ALERT_MINUTES = 30;

    public function __construct(
        private ConnectionStateReader $states,
        private QueueInspector $queues,
        private SystemConfigService $config,
        /** @var iterable<HealthCheckContributorInterface> */
        #[AutowireIterator(HealthCheckContributorInterface::TAG)]
        private iterable $contributors = [],
    ) {
    }

    /**
     * @param string|null $connectionId only this connection (also when inactive)
     */
    public function check(int $maxFailed, int $maxAgeMinutes, ?string $connectionId, \DateTimeImmutable $now): HealthReport
    {
        try {
            $connections = $this->states->read($connectionId === null ? null : [strtolower($connectionId)]);
            if ($connectionId === null) {
                $connections = array_values(array_filter($connections, static fn (array $connection): bool => $connection['active']));
            }
            $queues = $this->queues->inspect($now);
            $extra = [];
            foreach ($this->contributors as $contributor) {
                $extra = [...$extra, ...$contributor->checks($connectionId === null ? null : [strtolower($connectionId)])];
            }
        } catch (\Throwable $e) {
            return HealthReport::unknown('health data unavailable: ' . $e->getMessage(), $now);
        }

        $report = HealthEvaluator::evaluate($connections, $queues, new HealthThresholds($maxFailed, $maxAgeMinutes, $this->alertMinutes()), $now);

        return $extra === [] ? $report : new HealthReport([...$report->checks, ...$extra], $now);
    }

    public function alertMinutes(): int
    {
        $value = $this->config->get(ConfigKey::HEALTH_ALERT_MINUTES);

        return is_numeric($value) && (int) $value >= 0 ? (int) $value : self::DEFAULT_ALERT_MINUTES;
    }
}
