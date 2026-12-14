<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Tracking;

use Mvx\ActiveCampaign\Api\Http\RestClient;

/**
 * Site and event tracking settings of the account (v3 API).
 *
 * @todo sandbox response shapes of siteTracking/code (assumed: {code: "<script>..."}), of the
 *       domain list (assumed: siteTrackingDomains[].name) and of the event name list (assumed:
 *       eventTrackingEvents[].name); the answer to a duplicate event name
 */
final readonly class TrackingSetupClient
{
    private const PAGE_SIZE = 100;
    private const MAX_PAGES = 20;

    public function __construct(
        private RestClient $rest,
    ) {
    }

    public function enableSiteTracking(): void
    {
        $this->rest->put('siteTracking', ['siteTracking' => ['enabled' => true]]);
    }

    /**
     * The tracking script of the account (HTML), empty when the answer has none.
     */
    public function siteTrackingCode(): string
    {
        $json = $this->rest->get('siteTracking/code')->json();

        return $json->nullableString('code') ?? $json->object('siteTracking')->string('code');
    }

    /**
     * @return list<string> whitelisted domains
     */
    public function siteTrackingDomains(): array
    {
        return $this->names('siteTrackingDomains', 'siteTrackingDomains');
    }

    /**
     * POST siteTrackingDomains; ActiveCampaign answers 422 for a domain that is already listed
     * and 403 while site tracking is off.
     */
    public function addSiteTrackingDomain(string $domain): void
    {
        $this->rest->post('siteTrackingDomains', ['siteTrackingDomain' => ['name' => $domain]]);
    }

    public function enableEventTracking(): void
    {
        $this->rest->put('eventTracking', ['eventTracking' => ['enabled' => true]]);
    }

    /**
     * @return list<string> registered event names
     */
    public function eventNames(): array
    {
        return $this->names('eventTrackingEvents', 'eventTrackingEvents');
    }

    public function addEventName(string $name): void
    {
        $this->rest->post('eventTrackingEvents', ['eventTrackingEvent' => ['name' => $name]]);
    }

    /**
     * @return list<string>
     */
    private function names(string $path, string $key): array
    {
        $names = [];
        for ($page = 0; $page < self::MAX_PAGES; ++$page) {
            $objects = $this->rest->get($path, ['limit' => self::PAGE_SIZE, 'offset' => $page * self::PAGE_SIZE])->json()->objects($key);
            foreach ($objects as $object) {
                $name = $object->string('name');
                if ($name !== '') {
                    $names[] = $name;
                }
            }
            if (\count($objects) < self::PAGE_SIZE) {
                break;
            }
        }

        return $names;
    }
}
