<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

/**
 * Overall result of a health check: the worst level of its checks.
 */
final readonly class HealthReport
{
    public HealthLevel $level;

    /**
     * @param list<HealthCheck> $checks
     */
    public function __construct(
        public array $checks,
        public \DateTimeImmutable $checkedAt,
    ) {
        $this->level = HealthLevel::worst(...array_map(static fn (HealthCheck $check): HealthLevel => $check->level, $checks));
    }

    public static function unknown(string $message, \DateTimeImmutable $checkedAt): self
    {
        return new self([new HealthCheck('health', HealthLevel::Unknown, $message)], $checkedAt);
    }

    /**
     * One line for monitoring systems: "ACTIVECAMPAIGN WARNING - <messages of the failing checks>".
     */
    public function summary(): string
    {
        $problems = array_map(
            static fn (HealthCheck $check): string => $check->message,
            array_values(array_filter($this->checks, static fn (HealthCheck $check): bool => $check->level !== HealthLevel::Ok)),
        );

        return \sprintf('ACTIVECAMPAIGN %s - %s', $this->level->label(), $problems === [] ? 'all checks passed' : implode('; ', $problems));
    }

    /**
     * @return array{level: string, summary: string, checkedAt: string, checks: list<array{name: string, level: string, message: string, value: int|string|null}>}
     */
    public function toArray(): array
    {
        return [
            'level' => $this->level->value,
            'summary' => $this->summary(),
            'checkedAt' => $this->checkedAt->format(\DATE_ATOM),
            'checks' => array_map(static fn (HealthCheck $check): array => $check->toArray(), $this->checks),
        ];
    }
}
