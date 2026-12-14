<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keyed hash (HMAC-SHA256 with the kernel secret) of an e-mail address. Unlike a plain hash it can
 * not be reversed with a list of known addresses without the shop's secret.
 */
final readonly class EmailHasher
{
    public function __construct(
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    public function hash(string $email): string
    {
        return hash_hmac('sha256', self::normalize($email), $this->secret);
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
