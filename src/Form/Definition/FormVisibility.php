<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Definition;

/**
 * Who sees a form element. Applied in the browser from the private form state, so cached pages
 * never depend on the visitor.
 */
enum FormVisibility: string
{
    case All = 'all';
    case Guests = 'guests';
    case NotSubscribed = 'notSubscribed';
}
