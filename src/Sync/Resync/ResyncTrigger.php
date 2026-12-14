<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Resync;

enum ResyncTrigger: string
{
    case Manual = 'manual';
    /** Module switched on, sales channel assigned or connection usable again. */
    case Auto = 'auto';
    case Setup = 'setup';
}
