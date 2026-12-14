<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Query;

enum SortDirection: string
{
    case Asc = 'ASC';
    case Desc = 'DESC';
}
