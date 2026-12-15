<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\BaseUrl;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionStatus;
use Mvx\ActiveCampaign\Connection\Exception\ConnectionException;
use Mvx\ActiveCampaign\Connection\Write\ConnectionTestRunner;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Watches the active connections (scheduled task health_check, every 5 minutes). A connection is
 * probed with the connection test (one users/me call) only when it looks unhealthy: its status is
 * not "ok", or sync attempts failed with a network, 5xx or credential error after its last test.
 * Accounts in a rate limit pause are not probed.
 *
 * A failing connection gets unhealthy_since; once it fails longer than healthAlertMinutes the
 * administration is alerted once (health_alerted_at). When it works again both are cleared and,
 * if an alert was sent, a "recovered" notice follows.
 */
final readonly class ConnectionHealthMonitor
{
    public const OUTCOME_HEALTHY = 'healthy';
    public const OUTCOME_UNHEALTHY = 'unhealthy';
    public const OUTCOME_ALERTED = 'alerted';
    public const OUTCOME_RECOVERED = 'recovered';
    public const OUTCOME_SKIPPED = 'skipped';

    /** Sync error codes that point at the account or the network rather than at a record. */
    private const OUTAGE_CODES = ['transport', 'connection_unavailable', 'authentication'];

    public function __construct(
        private Connection $connection,
        private ConnectionTestRunner $tester,
        private CooldownRegistry $cooldowns,
        private OutageNotifier $notifier,
        private HealthChecker $checker,
    ) {
    }

    /**
     * @return array<string, string> outcome per connection id
     */
    public function run(\DateTimeImmutable $now): array
    {
        $alertMinutes = $this->checker->alertMinutes();
        $outcomes = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `id`, `name`, `status`, `api_url`, `last_tested_at`, `last_test_error`, `unhealthy_since`, `health_alerted_at`
             FROM `activecampaign_connection` WHERE `active` = 1',
        ) as $row) {
            $id = Uuid::fromBytesToHex(self::text($row['id']));
            $outcomes[$id] = $this->watch($id, $row, $alertMinutes, $now);
        }

        return $outcomes;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function watch(string $id, array $row, int $alertMinutes, \DateTimeImmutable $now): string
    {
        $status = self::text($row['status']);
        $error = \is_string($row['last_test_error']) ? $row['last_test_error'] : null;
        if ($status !== ConnectionStatus::Ok->value || $this->failedSinceLastTest($row)) {
            if ($this->inCooldown(self::text($row['api_url']))) {
                return self::OUTCOME_SKIPPED;
            }
            try {
                $result = $this->tester->test($id, null, null);
                if (!$result->successful && $result->errorCode === 'rate_limited') {
                    return self::OUTCOME_SKIPPED;
                }
                $status = ConnectionTestRunner::status($result)->value;
                $error = $result->successful ? null : (string) $result->errorMessage;
            } catch (ConnectionException $e) {
                $status = $status === ConnectionStatus::Ok->value ? ConnectionStatus::CredentialsUnreadable->value : $status;
                $error = $e->getMessage();
            }
        }

        $since = self::date($row['unhealthy_since']);
        $alertedAt = self::date($row['health_alerted_at']);
        if ($status === ConnectionStatus::Ok->value) {
            if ($since === null && $alertedAt === null) {
                return self::OUTCOME_HEALTHY;
            }
            $this->update($id, null, null);
            if ($alertedAt !== null) {
                $this->notifier->recovered($id, self::text($row['name']), self::minutes($since ?? $alertedAt, $now));

                return self::OUTCOME_RECOVERED;
            }

            return self::OUTCOME_HEALTHY;
        }

        if ($since === null) {
            $since = $now;
            $this->update($id, $since, null);
        }
        $minutes = self::minutes($since, $now);
        if ($alertMinutes > 0 && $alertedAt === null && $minutes >= $alertMinutes) {
            $this->update($id, $since, $now);
            $this->notifier->outage($id, self::text($row['name']), $minutes, $error ?? str_replace('_', ' ', $status));

            return self::OUTCOME_ALERTED;
        }

        return self::OUTCOME_UNHEALTHY;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function failedSinceLastTest(array $row): bool
    {
        $sql = 'SELECT 1 FROM `activecampaign_sync_state` WHERE `connection_id` = :id AND `status` = :failed
                AND (`last_error_code` IN (:codes) OR `last_error_code` LIKE \'http\_5%\')';
        $parameters = ['id' => $row['id'], 'failed' => SyncStatus::Failed->value, 'codes' => self::OUTAGE_CODES];
        if (\is_string($row['last_tested_at'])) {
            $sql .= ' AND `updated_at` > :tested';
            $parameters['tested'] = $row['last_tested_at'];
        }

        return $this->connection->fetchOne($sql . ' LIMIT 1', $parameters, ['codes' => \Doctrine\DBAL\ArrayParameterType::STRING]) !== false;
    }

    private function inCooldown(string $apiUrl): bool
    {
        try {
            return $this->cooldowns->remaining(BaseUrl::fromString($apiUrl)->accountKey()) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private function update(string $id, ?\DateTimeImmutable $since, ?\DateTimeImmutable $alertedAt): void
    {
        $this->connection->update('activecampaign_connection', [
            'unhealthy_since' => $since === null ? null : self::format($since),
            'health_alerted_at' => $alertedAt === null ? null : self::format($alertedAt),
        ], ['id' => Uuid::fromHexToBytes($id)]);
    }

    private static function minutes(\DateTimeImmutable $since, \DateTimeImmutable $now): int
    {
        return intdiv(max(0, $now->getTimestamp() - $since->getTimestamp()), 60);
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }

    private static function format(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
