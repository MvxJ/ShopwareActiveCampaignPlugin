<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldCreator;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;

/**
 * ActiveCampaign field ids of the SW_SMS_CONSENT / SW_WHATSAPP_CONSENT fields (flag and date);
 * missing fields are created on demand (a field with the same personalization tag is reused).
 */
final readonly class ChannelConsentFieldProvider
{
    public function __construct(
        private RemoteFieldStore $fields,
        private RemoteFieldCreator $creator,
    ) {
    }

    /**
     * Creates the missing fields of the channels.
     *
     * @param list<ConsentChannel> $channels
     *
     * @return array<string, int> field id by personalization tag
     */
    public function ensure(string $connectionId, array $channels): array
    {
        $ids = [];
        $refresh = true;
        foreach ($channels as $channel) {
            foreach ($channel->fieldRequests() as $request) {
                $existing = $this->fields->findByPerstag($connectionId, $request->perstag);
                if ($existing === null) {
                    $existing = $this->creator->create($connectionId, $request, $refresh)['field'];
                    $refresh = false;
                }
                $ids[$request->perstag] = $existing->id;
            }
        }

        return $ids;
    }

    /**
     * @return array<string, int> ids of the fields that exist already (no request), by personalization tag
     */
    public function known(string $connectionId): array
    {
        $ids = [];
        foreach (ConsentChannel::perstags() as $perstag) {
            $existing = $this->fields->findByPerstag($connectionId, $perstag);
            if ($existing !== null) {
                $ids[$perstag] = $existing->id;
            }
        }

        return $ids;
    }
}
