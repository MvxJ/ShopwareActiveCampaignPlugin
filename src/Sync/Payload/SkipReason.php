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
    public const NO_EMAIL = 'no_email';
    public const OWNED_BY_CUSTOMER = 'owned_by_customer';
    public const GUEST_DISABLED = 'guest_disabled';
    public const NEWSLETTER_UNCONFIRMED = 'newsletter_unconfirmed';

    public const NO_DEEP_DATA_CONNECTION = 'no_deep_data_connection';

    public const BEFORE_IMPORT_WINDOW = 'before_import_window';

    public const ZERO_LINES = 'zero_lines';

    public const NO_CUSTOMER = 'no_customer';

    public const VARIANT_PARENT = 'variant_parent';
    public const ERASED = 'erased';

    /** The order is already in the DeepData connection of another integration (migration, parallel mode). */
    public const MIGRATED_LEGACY = 'migrated_legacy';

    public function __construct(
        public string $code,
    ) {
    }
}
