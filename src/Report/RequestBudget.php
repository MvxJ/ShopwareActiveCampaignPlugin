<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

/**
 * Maximum number of ActiveCampaign requests of one report refresh, so that the snapshot never
 * starves the sync of the shared account rate limit.
 */
final class RequestBudget
{
    private int $used = 0;

    public function __construct(
        private readonly int $limit,
    ) {
    }

    /**
     * Reserves one request; false when the budget is used up.
     */
    public function take(): bool
    {
        if ($this->used >= $this->limit) {
            return false;
        }
        ++$this->used;

        return true;
    }

    public function used(): int
    {
        return $this->used;
    }

    public function exhausted(): bool
    {
        return $this->used >= $this->limit;
    }
}
