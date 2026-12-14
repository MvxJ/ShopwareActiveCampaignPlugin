<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Payload;

/**
 * A record that is deliberately not sent; the code is stored as last_error_code of a skipped row.
 */
final readonly class SkipReason
{
    public const CONNECTION_INACTIVE = 'connection_inactive';
    public const MODULE_DISABLED = 'module_disabled';
    public const CHANNEL_REASSIGNED = 'channel_reassigned';
    public const NO_BUILDER = 'no_builder';

    public function __construct(
        public string $code,
    ) {
    }
}
