<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Cms\Resolver;

use Mvx\ActiveCampaign\Form\Definition\FormElement;

final class NativeFormCmsElementResolver extends AbstractNativeFormResolver
{
    public function getType(): string
    {
        return FormElement::NATIVE;
    }
}
