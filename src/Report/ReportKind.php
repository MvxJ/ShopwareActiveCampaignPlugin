<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

/**
 * Kinds of the report snapshot, in the order a refresh fetches them.
 */
enum ReportKind: string
{
    case Campaign = 'campaign';
    case Automation = 'automation';
    case Goal = 'goal';
    case Conversion = 'conversion';
    case Revenue = 'revenue';
}
