<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy;

/**
 * Additional administration privilege of the role "ActiveCampaign > Privacy" (export and erase
 * personal data). Viewers and editors of the module do not have it.
 */
final class PrivacyPrivilege
{
    public const NAME = 'mvx_active_campaign:privacy';

    private function __construct()
    {
    }
}
