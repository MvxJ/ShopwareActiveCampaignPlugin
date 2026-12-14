<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Secret;

/**
 * Authenticated encryption (XChaCha20-Poly1305) of connection secrets.
 *
 * Format: v1:<key id>:<base64(nonce || ciphertext)>. The additional data binds a ciphertext to its
 * row and field, so a value copied to another connection or column does not decrypt.
 */
final readonly class SecretCipher
{
    private const VERSION = 'v1';

    /** SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES */
    private const NONCE_BYTES = 24;

    public function __construct(
        private SecretKey $key,
    ) {
    }

    public function encrypt(#[\SensitiveParameter] string $plaintext, string $additionalData): string
    {
        // random_compat (a dependency of older Shopware versions) declares random_bytes() without a return type
        $nonce = random_bytes(self::NONCE_BYTES);
        if (!\is_string($nonce)) {
            throw new \RuntimeException('No random nonce available.');
        }
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $additionalData, $nonce, $this->key->bytes());

        return self::VERSION . ':' . $this->key->id() . ':' . base64_encode($nonce . $ciphertext);
    }

    /**
     * @throws SecretUnreadableException
     */
    public function decrypt(string $stored, string $additionalData): string
    {
        $parts = explode(':', $stored, 3);
        if (\count($parts) !== 3 || $parts[0] !== self::VERSION) {
            throw new SecretUnreadableException('The stored secret has an unknown format.');
        }

        if (!hash_equals($this->key->id(), $parts[1])) {
            throw new SecretUnreadableException('The stored secret was encrypted with another key (APP_SECRET or MVX_ACTIVE_CAMPAIGN_SECRET_KEY changed).');
        }

        $raw = base64_decode($parts[2], true);
        $nonceLength = self::NONCE_BYTES;
        if ($raw === false || \strlen($raw) <= $nonceLength) {
            throw new SecretUnreadableException('The stored secret is damaged.');
        }

        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($raw, $nonceLength),
            $additionalData,
            substr($raw, 0, $nonceLength),
            $this->key->bytes(),
        );

        if ($plaintext === false) {
            throw new SecretUnreadableException('The stored secret could not be decrypted.');
        }

        return $plaintext;
    }
}
