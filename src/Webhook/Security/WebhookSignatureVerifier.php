<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Security;

/**
 * Checks the signature header of a delivery: HMAC-SHA256 of the raw body with the signing secret,
 * hex or base64 encoded, optionally prefixed with "sha256=".
 *
 * @todo sandbox: the encoding ActiveCampaign uses is not documented; both are accepted.
 */
final class WebhookSignatureVerifier
{
    public const HEADER = 'X-Mvx-Signature';

    public static function verify(string $body, string $signature, #[\SensitiveParameter] string $secret): bool
    {
        $signature = trim($signature);
        if (str_starts_with(strtolower($signature), 'sha256=')) {
            $signature = substr($signature, 7);
        }
        if ($signature === '') {
            return false;
        }

        $raw = hash_hmac('sha256', $body, $secret, true);

        return hash_equals(bin2hex($raw), strtolower($signature))
            || hash_equals(base64_encode($raw), $signature)
            || hash_equals(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), $signature);
    }

    private function __construct()
    {
    }
}
