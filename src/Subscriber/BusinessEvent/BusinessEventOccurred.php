<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\BusinessEvent;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;

/**
 * A Shopware event normalized for the plugin, dispatched only when the event is switched on for
 * the sales channel's usable connection (BusinessEventGate). Reactions listen to this class.
 *
 * Contract for listeners: dispatch queue messages only, never call ActiveCampaign, and check the
 * module of the target yourself (one event feeds several modules). A listener that throws is
 * logged and does not break the shop request.
 */
final readonly class BusinessEventOccurred
{
    /**
     * @param string                           $subjectId hex id of the record the event is about (live version)
     * @param array<string, scalar|null>       $data      event details (state names, flags, related ids)
     */
    public function __construct(
        public BusinessEvent $event,
        public string $salesChannelId,
        public string $connectionId,
        public SyncEntity $subject,
        public string $subjectId,
        public array $data,
        public Context $context,
    ) {
    }
}
