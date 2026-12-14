<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Cms\Resolver;

use Mvx\ActiveCampaign\Form\Definition\FormElement;

/**
 * "ActiveCampaign newsletter" element: a native form preset (e-mail, optional first name, a list).
 */
final class NewsletterFormCmsElementResolver extends AbstractNativeFormResolver
{
    public function getType(): string
    {
        return FormElement::NEWSLETTER;
    }
}
