<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

/**
 * Refresh state of a report kind (and of the whole run, kind "run").
 */
enum ReportStatus: string
{
    case Ok = 'ok';
    /** the account does not offer the data (HTTP 402, 403, 404), e.g. a plan without the feature */
    case Unavailable = 'unavailable';
    /** the last fetch failed; the previous rows are kept */
    case Error = 'error';
    /** not fetched in the last run (request budget used up, cooldown, bulk backlog) */
    case Skipped = 'skipped';
    /** a refresh is waiting on the bulk lane */
    case Queued = 'queued';
}
