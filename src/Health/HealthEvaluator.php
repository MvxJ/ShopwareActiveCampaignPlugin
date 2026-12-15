<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionStatus;

/**
 * Turns the connection states and queue figures into health checks (pure, no I/O):
 *
 * - credentials invalid or unreadable: CRITICAL
 * - account unreachable: WARNING, CRITICAL once it has failed longer than the outage threshold
 * - more retryable failed records than allowed: WARNING; given-up records: WARNING
 * - oldest queued message older than the maximum age: WARNING, four times older: CRITICAL
 *
 * @phpstan-import-type ConnectionState from ConnectionStateReader
 */
final class HealthEvaluator
{
    /**
     * @param list<ConnectionState>                                                 $connections active connections
     * @param array<string, array{depth: int|null, oldestAgeSeconds: int|null}> $queues
     */
    public static function evaluate(array $connections, array $queues, HealthThresholds $thresholds, \DateTimeImmutable $now): HealthReport
    {
        $checks = [];
        if ($connections === []) {
            $checks[] = new HealthCheck('connections', HealthLevel::Ok, 'no active connection');
        }
        foreach ($connections as $connection) {
            $checks[] = self::connection($connection, $thresholds, $now);
            $retrying = $connection['totals']['failed'] - $connection['totals']['givenUp'];
            $checks[] = new HealthCheck(
                'failed:' . $connection['id'],
                $retrying > $thresholds->maxFailed ? HealthLevel::Warning : HealthLevel::Ok,
                \sprintf('%s: %d failed records retrying (max %d)', $connection['name'], $retrying, $thresholds->maxFailed),
                $retrying,
            );
            $checks[] = new HealthCheck(
                'given_up:' . $connection['id'],
                $connection['totals']['givenUp'] > 0 ? HealthLevel::Warning : HealthLevel::Ok,
                \sprintf('%s: %d records given up', $connection['name'], $connection['totals']['givenUp']),
                $connection['totals']['givenUp'],
            );
        }
        foreach ($queues as $name => $queue) {
            if ($name === 'failed') {
                continue;
            }
            $age = $queue['oldestAgeSeconds'];
            $maxAge = $thresholds->maxAgeMinutes * 60;
            $level = match (true) {
                $age === null => HealthLevel::Ok,
                $age > $maxAge * HealthThresholds::CRITICAL_AGE_FACTOR => HealthLevel::Critical,
                $age > $maxAge => HealthLevel::Warning,
                default => HealthLevel::Ok,
            };
            $checks[] = new HealthCheck(
                'queue:' . $name,
                $level,
                $age === null
                    ? \sprintf('queue %s: %s messages, age unknown', $name, $queue['depth'] ?? 'n/a')
                    : \sprintf('queue %s: %s messages, oldest waiting %d min (max %d)', $name, $queue['depth'] ?? 'n/a', intdiv($age, 60), $thresholds->maxAgeMinutes),
                $age,
            );
        }

        return new HealthReport($checks, $now);
    }

    /**
     * @param ConnectionState $connection
     */
    private static function connection(array $connection, HealthThresholds $thresholds, \DateTimeImmutable $now): HealthCheck
    {
        $name = 'connection:' . $connection['id'];
        $status = ConnectionStatus::tryFrom($connection['status']) ?? ConnectionStatus::Untested;
        $since = $connection['unhealthySince'] === null ? null : new \DateTimeImmutable($connection['unhealthySince']);
        $minutes = $since === null ? null : intdiv(max(0, $now->getTimestamp() - $since->getTimestamp()), 60);
        $error = $connection['lastTestError'] === null ? '' : ' (' . $connection['lastTestError'] . ')';

        return match ($status) {
            ConnectionStatus::InvalidCredentials, ConnectionStatus::CredentialsUnreadable => new HealthCheck(
                $name,
                HealthLevel::Critical,
                \sprintf('%s: %s%s', $connection['name'], str_replace('_', ' ', $status->value), $error),
                $status->value,
            ),
            ConnectionStatus::Unreachable => new HealthCheck(
                $name,
                $thresholds->outageMinutes > 0 && $minutes !== null && $minutes >= $thresholds->outageMinutes ? HealthLevel::Critical : HealthLevel::Warning,
                \sprintf('%s: unreachable%s%s', $connection['name'], $minutes === null ? '' : ' for ' . $minutes . ' min', $error),
                $status->value,
            ),
            default => new HealthCheck($name, HealthLevel::Ok, \sprintf('%s: %s', $connection['name'], $status->value), $status->value),
        };
    }
}
