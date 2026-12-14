<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Security;

use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Mvx\ActiveCampaign\Connection\Secret\SecretUnreadableException;

/**
 * The random webhook token of a connection (32 bytes, base64url), stored encrypted like the API
 * key. It is part of the webhook URL; the signing secret of the webhook is derived from it.
 */
final readonly class WebhookTokenStore
{
    private const TOKEN_BYTES = 32;

    public function __construct(
        private ConnectionSecretStore $secrets,
    ) {
    }

    /**
     * The stored token, null when there is none or it cannot be decrypted.
     */
    public function read(string $connectionId): ?string
    {
        try {
            return $this->secrets->read($connectionId, SecretField::WebhookToken);
        } catch (SecretUnreadableException) {
            return null;
        }
    }

    /**
     * The stored token; a new one is generated when there is none or it cannot be decrypted.
     */
    public function ensure(string $connectionId): string
    {
        return $this->read($connectionId) ?? $this->rotate($connectionId);
    }

    public function rotate(string $connectionId): string
    {
        // CSPRNG; random_bytes() is declared without a return type by random_compat on older Shopware versions
        $token = rtrim(strtr(base64_encode(openssl_random_pseudo_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
        $this->secrets->store($connectionId, SecretField::WebhookToken, $token);

        return $token;
    }

    /**
     * Constant-time check of a token from a request against the stored one.
     */
    public function matches(string $connectionId, #[\SensitiveParameter] string $token): bool
    {
        $stored = $this->read($connectionId);

        return $stored !== null && $token !== '' && hash_equals($stored, $token);
    }

    /**
     * Secret of the HMAC-SHA256 signature that ActiveCampaign adds to every delivery.
     */
    public static function signingSecret(#[\SensitiveParameter] string $token): string
    {
        return hash_hmac('sha256', 'signature', $token);
    }
}
