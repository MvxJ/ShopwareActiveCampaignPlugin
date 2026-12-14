<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Definition;

/**
 * CMS element types of the plugin.
 */
final class FormElement
{
    public const NATIVE = 'mvx-ac-form';
    public const NEWSLETTER = 'mvx-ac-newsletter';
    public const EMBED = 'mvx-ac-form-embed';

    public const NATIVE_TYPES = [self::NATIVE, self::NEWSLETTER];

    private function __construct()
    {
    }
}
