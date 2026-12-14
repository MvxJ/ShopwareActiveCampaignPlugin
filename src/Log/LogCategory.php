<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Log;

/**
 * Area of an event log entry. Log calls may set it explicitly with the context key "category";
 * otherwise DatabaseLogHandler derives it from the context.
 */
enum LogCategory: string
{
    case Api = 'api';
    case Sync = 'sync';
    case Webhook = 'webhook';
    case Bulk = 'bulk';
    case Admin = 'admin';
    case Auth = 'auth';
    case Report = 'report';
    case Privacy = 'privacy';
}
