<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\RateLimit;

/**
 * Rate limit buckets of an ActiveCampaign account. Every request takes a slot from Default; the
 * bulk import endpoint has its own, additional limits.
 */
enum RateLimitBucket: string
{
    /** 5 requests per second per account (REST and GraphQL). */
    case Default = 'default';

    /** POST /import/bulk_import with several contacts: 100 requests per minute. */
    case BulkImportMulti = 'bulk_import_multi';

    /** POST /import/bulk_import with a single contact: 20 requests per minute. */
    case BulkImportSingle = 'bulk_import_single';
}
