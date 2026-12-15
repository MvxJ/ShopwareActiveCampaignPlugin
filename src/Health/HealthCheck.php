<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Health;

/**
 * One finding of a health check (a connection, a queue).
 */
final readonly class HealthCheck
{
    public function __construct(
        public string $name,
        public HealthLevel $level,
        public string $message,
        public int|string|null $value = null,
    ) {
    }

    /**
     * @return array{name: string, level: string, message: string, value: int|string|null}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'level' => $this->level->value, 'message' => $this->message, 'value' => $this->value];
    }
}
