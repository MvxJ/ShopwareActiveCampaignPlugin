<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Settings;

/**
 * Marketing consent of the alert form:
 *
 *  - transactional: no checkbox; the contact only joins the notification list (consent to the
 *    notification, not to marketing);
 *  - marketing_optional: an optional checkbox; ticked, the person also subscribes to the newsletter
 *    (Shopware's newsletter consent and its double opt-in);
 *  - marketing_required: the form can only be sent with the ticked checkbox.
 */
enum AlertConsentMode: string
{
    case Transactional = 'transactional';
    case MarketingOptional = 'marketing_optional';
    case MarketingRequired = 'marketing_required';

    public function showsCheckbox(): bool
    {
        return $this !== self::Transactional;
    }

    /**
     * Whether the newsletter subscription follows from the submitted checkbox.
     */
    public function subscribesNewsletter(bool $checked): bool
    {
        return $this !== self::Transactional && $checked;
    }

    public function accepts(bool $checked): bool
    {
        return $this !== self::MarketingRequired || $checked;
    }
}
