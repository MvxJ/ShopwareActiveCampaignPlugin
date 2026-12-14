<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Abuse;

/**
 * Hidden field that people leave empty. A filled honeypot gets the normal success answer, but
 * nothing is stored or sent.
 */
final class Honeypot
{
    public const FIELD = 'hp';

    private function __construct()
    {
    }

    public static function isTriggered(mixed $value): bool
    {
        return $value !== null && (!\is_string($value) || trim($value) !== '');
    }
}
