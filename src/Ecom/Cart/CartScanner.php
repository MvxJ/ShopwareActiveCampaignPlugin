<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Mvx\ActiveCampaign\Config\ConfigKey;
use Mvx\ActiveCampaign\Privacy\Retention\RetentionSettings;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;

/**
 * The abandoned cart scan: housekeeping, then open carts past their connection's delay are marked
 * queued and sent with SyncCartMessage (live lane), in keyset pages of 500.
 */
final readonly class CartScanner
{
    public const PAGE_SIZE = 500;

    public function __construct(
        private CartStore $store,
        private SyncDispatcher $dispatcher,
        private RetentionSettings $retention,
    ) {
    }

    /**
     * @return int number of queued carts
     */
    public function scan(\DateTimeImmutable $now): int
    {
        $this->store->housekeeping($now, $this->retention->days(ConfigKey::CART_HISTORY_DAYS));

        $queued = 0;
        $after = null;
        do {
            $due = $this->store->findDue($now, $after, self::PAGE_SIZE);
            $byConnection = [];
            foreach ($due as $cart) {
                $byConnection[$cart['connectionId']][] = $cart['id'];
                $after = $cart['id'];
            }
            foreach ($byConnection as $connectionId => $ids) {
                $this->store->markQueued($ids, $now);
                foreach (array_chunk($ids, SyncCartMessage::MAX_IDS) as $chunk) {
                    $this->dispatcher->dispatch(new SyncCartMessage($connectionId, $chunk));
                }
                $queued += \count($ids);
            }
        } while (\count($due) === self::PAGE_SIZE);

        return $queued;
    }
}
