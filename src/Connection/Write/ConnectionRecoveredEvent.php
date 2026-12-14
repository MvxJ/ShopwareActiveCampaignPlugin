<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Write;

/**
 * A connection test succeeded for a connection whose credentials were invalid, unreadable or whose
 * account was unreachable before.
 */
final readonly class ConnectionRecoveredEvent
{
    public function __construct(
        public string $connectionId,
    ) {
    }
}
