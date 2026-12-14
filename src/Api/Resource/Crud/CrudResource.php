<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Crud;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

/**
 * Generic list/get/create/update/delete over one v3 resource, returning arrays.
 */
final readonly class CrudResource
{
    public function __construct(
        private RestClient $rest,
        private CrudResourceType $type,
    ) {
    }

    public function type(): CrudResourceType
    {
        return $this->type;
    }

    /**
     * @return Page<array<mixed>>
     */
    public function list(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page($this->type->path(), $this->type->collectionKey(), $query);
    }

    /**
     * @return \Generator<int, array<mixed>>
     */
    public function iterate(?ListQuery $query = null): \Generator
    {
        return (new Paginator($this->rest))->iterate($this->type->path(), $this->type->collectionKey(), $query);
    }

    /**
     * @return array<mixed>
     */
    public function get(int $id): array
    {
        return $this->rest->get($this->type->path() . '/' . $id)->json()->requiredObject($this->type->singularKey())->raw();
    }

    /**
     * @param array<string, mixed> $attributes sent as {"<singular>": attributes}
     *
     * @return array<mixed>
     */
    public function create(array $attributes): array
    {
        return $this->rest->post($this->type->path(), [$this->type->singularKey() => $attributes])->json()->requiredObject($this->type->singularKey())->raw();
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<mixed>
     */
    public function update(int $id, array $attributes): array
    {
        return $this->rest->put($this->type->path() . '/' . $id, [$this->type->singularKey() => $attributes])->json()->requiredObject($this->type->singularKey())->raw();
    }

    public function delete(int $id): void
    {
        $this->rest->delete($this->type->path() . '/' . $id);
    }
}
