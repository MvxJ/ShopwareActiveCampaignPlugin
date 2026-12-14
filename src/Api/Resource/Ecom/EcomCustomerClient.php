<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

final readonly class EcomCustomerClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    public function create(EcomCustomerPayload $payload): EcomCustomer
    {
        return EcomCustomer::fromArray($this->rest->post('ecomCustomers', $payload->toArray())->json()->requiredObject('ecomCustomer')->raw());
    }

    public function get(int $id): EcomCustomer
    {
        return EcomCustomer::fromArray($this->rest->get('ecomCustomers/' . $id)->json()->requiredObject('ecomCustomer')->raw());
    }

    public function update(int $id, EcomCustomerPayload $payload): EcomCustomer
    {
        return EcomCustomer::fromArray($this->rest->put('ecomCustomers/' . $id, $payload->toArray())->json()->requiredObject('ecomCustomer')->raw());
    }

    public function delete(int $id): void
    {
        $this->rest->delete('ecomCustomers/' . $id);
    }

    public function findByExternalId(int $connectionId, string $externalId): ?EcomCustomer
    {
        return $this->list(new ListQuery(limit: 1, filters: ['connectionid' => $connectionId, 'externalid' => $externalId]))->items[0] ?? null;
    }

    public function findByEmail(int $connectionId, string $email): ?EcomCustomer
    {
        return $this->list(new ListQuery(limit: 1, filters: ['connectionid' => $connectionId, 'email' => $email]))->items[0] ?? null;
    }

    /**
     * @return Page<EcomCustomer>
     */
    public function list(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page('ecomCustomers', 'ecomCustomers', $query)->map(EcomCustomer::fromArray(...));
    }
}
