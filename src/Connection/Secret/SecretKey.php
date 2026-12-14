<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Secret;

/**
 * The 32-byte key that encrypts connection secrets. Taken from the environment variable
 * MVX_ACTIVE_CAMPAIGN_SECRET_KEY (base64) when set, otherwise derived from the APP_SECRET of the
 * shop. Changing either makes stored secrets unreadable, so production shops should set the
 * dedicated variable and keep it when APP_SECRET is rotated.
 */
final readonly class SecretKey
{
    private const DERIVATION_INFO = 'mvx_active_campaign.connection_secret.v1';

    /** SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES */
    private const KEY_BYTES = 32;

    private function __construct(
        #[\SensitiveParameter]
        private string $bytes,
    ) {
    }

    public static function fromConfiguration(
        #[\SensitiveParameter]
        ?string $environmentKey,
        #[\SensitiveParameter]
        string $appSecret,
    ): self {
        $environmentKey = trim((string) $environmentKey);
        if ($environmentKey !== '') {
            return self::fromBase64($environmentKey);
        }

        if ($appSecret === '') {
            throw new \InvalidArgumentException('Neither MVX_ACTIVE_CAMPAIGN_SECRET_KEY nor APP_SECRET is set.');
        }

        return new self(hash_hkdf('sha256', $appSecret, self::KEY_BYTES, self::DERIVATION_INFO));
    }

    public static function fromBase64(#[\SensitiveParameter] string $key): self
    {
        $bytes = base64_decode($key, true);
        if ($bytes === false || \strlen($bytes) !== self::KEY_BYTES) {
            throw new \InvalidArgumentException('MVX_ACTIVE_CAMPAIGN_SECRET_KEY must be 32 random bytes, base64 encoded (e.g. openssl rand -base64 32).');
        }

        return new self($bytes);
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    /**
     * Short public identifier of the key, stored with every ciphertext to detect a changed key.
     */
    public function id(): string
    {
        return substr(hash('sha256', $this->bytes), 0, 8);
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['id' => $this->id()];
    }
}
