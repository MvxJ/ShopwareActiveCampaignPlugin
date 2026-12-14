<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Aware;

use Shopware\Core\Content\Flow\Dispatching\StorableFlow;
use Shopware\Core\Content\Flow\Dispatching\Storer\FlowStorer;
use Shopware\Core\Framework\Event\FlowEventAware;

/**
 * Stores the ActiveCampaign contact and connection id of ActiveCampaignContactAware events, so they
 * survive delayed actions. Auto-tagged flow.storer by Shopware.
 */
final class ActiveCampaignContactStorer extends FlowStorer
{
    /**
     * @param array<string, mixed> $stored
     *
     * @return array<string, mixed>
     */
    public function store(FlowEventAware $event, array $stored): array
    {
        if (!$event instanceof ActiveCampaignContactAware || isset($stored[ActiveCampaignContactAware::CONTACT_ID])) {
            return $stored;
        }

        $stored[ActiveCampaignContactAware::CONTACT_ID] = $event->getActiveCampaignContactId();
        $stored[ActiveCampaignContactAware::CONNECTION_ID] = $event->getActiveCampaignConnectionId();

        return $stored;
    }

    public function restore(StorableFlow $storable): void
    {
        foreach ([ActiveCampaignContactAware::CONTACT_ID, ActiveCampaignContactAware::CONNECTION_ID] as $key) {
            if ($storable->hasStore($key)) {
                $storable->setData($key, $storable->getStore($key));
            }
        }
    }
}
