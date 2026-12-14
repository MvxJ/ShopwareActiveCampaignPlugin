<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Schema;

enum SchemaStatus: string
{
    /** Exists in ActiveCampaign with every field of the current version: records are sent. */
    case Ready = 'ready';
    /** Provisioning is queued (first time, version upgrade or the schema vanished). */
    case Pending = 'pending';
    /** Provisioning failed; last_error says why. No records are sent. */
    case Error = 'error';
    /** The plan of the account has no custom objects. */
    case Unavailable = 'unavailable';
}
