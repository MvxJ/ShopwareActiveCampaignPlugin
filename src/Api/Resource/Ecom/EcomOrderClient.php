<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

final readonly class EcomOrderClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    public function create(EcomOrderPayload $payload): EcomOrder
    {
        return EcomOrder::fromArray($this->rest->post('ecomOrders', $payload->toArray())->json()->requiredObject('ecomOrder')->raw());
    }

    public function get(int $id): EcomOrder
    {
        return EcomOrder::fromArray($this->rest->get('ecomOrders/' . $id)->json()->requiredObject('ecomOrder')->raw());
    }

    public function update(int $id, EcomOrderPayload $payload): EcomOrder
    {
        return EcomOrder::fromArray($this->rest->put('ecomOrders/' . $id, $payload->toArray())->json()->requiredObject('ecomOrder')->raw());
    }

    public function delete(int $id): void
    {
        $this->rest->delete('ecomOrders/' . $id);
    }

    public function findByExternalId(int $connectionId, string $externalId): ?EcomOrder
    {
        return $this->list(new ListQuery(limit: 1, filters: ['connectionid' => $connectionId, 'externalid' => $externalId]))->items[0] ?? null;
    }

    /**
     * @return Page<EcomOrder>
     */
    public function list(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page('ecomOrders', 'ecomOrders', $query)->map(EcomOrder::fromArray(...));
    }
}
