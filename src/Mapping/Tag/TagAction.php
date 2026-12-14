<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Tag;

enum TagAction: string
{
    case Add = 'add';
    case Remove = 'remove';
}
