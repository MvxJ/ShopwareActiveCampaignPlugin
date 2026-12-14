<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Removal;

final readonly class RemovalReport
{
    public const REMOVED = 'removed';
    public const SKIPPED = 'skipped';
    public const FAILED = 'failed';

    /**
     * @param list<array{step: string, status: string, message: ?string}> $steps
     */
    public function __construct(
        public array $steps = [],
        public bool $deleted = false,
    ) {
    }

    public function hasFailures(): bool
    {
        foreach ($this->steps as $step) {
            if ($step['status'] === self::FAILED) {
                return true;
            }
        }

        return false;
    }

    public function withDeleted(): self
    {
        return new self($this->steps, true);
    }

    /**
     * @return array{deleted: bool, steps: list<array{step: string, status: string, message: ?string}>}
     */
    public function toArray(): array
    {
        return ['deleted' => $this->deleted, 'steps' => $this->steps];
    }
}
