<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

/**
 * Result of a health check. The exit codes follow the monitoring plugin convention (Nagios,
 * Icinga, check_by_ssh): 0 OK, 1 WARNING, 2 CRITICAL, 3 UNKNOWN.
 */
enum HealthLevel: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Critical = 'critical';
    case Unknown = 'unknown';

    public function exitCode(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Warning => 1,
            self::Critical => 2,
            self::Unknown => 3,
        };
    }

    public function label(): string
    {
        return strtoupper($this->value);
    }

    /**
     * The most severe level; CRITICAL wins over UNKNOWN (a known outage is more important), UNKNOWN
     * over WARNING.
     */
    public static function worst(self ...$levels): self
    {
        $rank = static fn (self $level): int => match ($level) {
            self::Ok => 0,
            self::Warning => 1,
            self::Unknown => 2,
            self::Critical => 3,
        };
        $worst = self::Ok;
        foreach ($levels as $level) {
            if ($rank($level) > $rank($worst)) {
                $worst = $level;
            }
        }

        return $worst;
    }
}
