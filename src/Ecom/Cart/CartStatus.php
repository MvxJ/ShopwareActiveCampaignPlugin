<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

/**
 * Life of a captured cart: open (changing) → queued (scan found it abandoned) → abandoned (sent to
 * ActiveCampaign; a new change opens it again) → converted (an order was placed) or expired.
 */
enum CartStatus: string
{
    case Open = 'open';
    case Queued = 'queued';
    case Abandoned = 'abandoned';
    case Converted = 'converted';
    case Expired = 'expired';
}
