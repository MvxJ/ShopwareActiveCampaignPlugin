<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Redemption;

use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\CouponModule;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Adds the campaign's "redeemed" tag (created on demand) to the contact the used code was given to,
 * also when the order was placed with another e-mail address (a shared code).
 */
#[AsMessageHandler]
final readonly class CouponRedeemedHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private CouponCampaignStore $campaigns,
        private CouponModule $module,
        private TagResolver $tags,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(CouponRedeemedMessage $message): void
    {
        $campaign = $this->campaigns->find($message->campaignId);
        if ($campaign === null || !$this->module->isOn($this->resolver->get($message->connectionId, Context::createCLIContext()))) {
            return;
        }

        $this->retrier->run($message, function () use ($message, $campaign): void {
            $client = $this->clients->forConnection($message->connectionId);
            $tagId = $this->tags->idFor($client->tags(), $message->connectionId, $campaign->redeemedTag());
            try {
                $client->contacts()->addTag($message->contactId, $tagId);
            } catch (ValidationException) {
                // the contact already has the tag
            }
        });
    }
}
