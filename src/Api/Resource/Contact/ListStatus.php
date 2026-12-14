<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Contact;

/**
 * Status of a contact on a list (POST /contactLists).
 */
enum ListStatus: int
{
    case Active = 1;
    case Unsubscribed = 2;
}
