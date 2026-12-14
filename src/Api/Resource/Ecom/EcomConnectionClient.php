<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

final readonly class EcomConnectionClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    public function create(EcomConnectionPayload $payload): EcomConnection
    {
        return EcomConnection::fromArray($this->rest->post('connections', $payload->toArray())->json()->requiredObject('connection')->raw());
    }

    public function get(int $id): EcomConnection
    {
        return EcomConnection::fromArray($this->rest->get('connections/' . $id)->json()->requiredObject('connection')->raw());
    }

    public function update(int $id, EcomConnectionPayload $payload): EcomConnection
    {
        return EcomConnection::fromArray($this->rest->put('connections/' . $id, $payload->toArray())->json()->requiredObject('connection')->raw());
    }

    public function delete(int $id): void
    {
        $this->rest->delete('connections/' . $id);
    }

    /**
     * @return Page<EcomConnection>
     */
    public function list(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page('connections', 'connections', $query)->map(EcomConnection::fromArray(...));
    }

    public function findByExternalId(string $service, string $externalId): ?EcomConnection
    {
        $page = $this->list(new ListQuery(limit: 1, filters: ['service' => $service, 'externalid' => $externalId]));

        return $page->items[0] ?? null;
    }
}
