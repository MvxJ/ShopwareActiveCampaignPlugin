<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

/**
 * Lock of one captured cart across workers: the cart send and its conversion by the order never
 * run at the same time.
 */
final readonly class CartLock
{
    public const TTL_SECONDS = 60.0;

    public function __construct(
        private LockFactory $lockFactory,
    ) {
    }

    public function acquire(string $cartId, bool $blocking = false): ?LockInterface
    {
        $lock = $this->lockFactory->createLock('mvx_ac_cart.' . $cartId, self::TTL_SECONDS);

        return $lock->acquire($blocking) ? $lock : null;
    }
}
