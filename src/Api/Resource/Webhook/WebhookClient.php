<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Webhook;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

final readonly class WebhookClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    public function create(WebhookPayload $payload): Webhook
    {
        return Webhook::fromArray($this->rest->post('webhooks', $payload->toArray())->json()->requiredObject('webhook')->raw());
    }

    public function get(int $id): Webhook
    {
        return Webhook::fromArray($this->rest->get('webhooks/' . $id)->json()->requiredObject('webhook')->raw());
    }

    public function update(int $id, WebhookPayload $payload): Webhook
    {
        return Webhook::fromArray($this->rest->put('webhooks/' . $id, $payload->toArray())->json()->requiredObject('webhook')->raw());
    }

    public function delete(int $id): void
    {
        $this->rest->delete('webhooks/' . $id);
    }

    /**
     * @return Page<Webhook>
     */
    public function list(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page('webhooks', 'webhooks', $query)->map(Webhook::fromArray(...));
    }

    /**
     * Every webhook of the account (all pages).
     *
     * @return list<Webhook>
     */
    public function all(): array
    {
        $webhooks = [];
        foreach ((new Paginator($this->rest))->iterate('webhooks', 'webhooks', new ListQuery(limit: 100)) as $item) {
            $webhooks[] = Webhook::fromArray($item);
        }

        return $webhooks;
    }

    /**
     * @return list<string> event names that can be subscribed to
     */
    public function events(): array
    {
        return $this->rest->get('webhook/events')->json()->strings('webhookEvents');
    }
}
