<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Alert;

enum AlertSource: string
{
    case Storefront = 'storefront';
    case StoreApi = 'store_api';
    case Cms = 'cms';
}
