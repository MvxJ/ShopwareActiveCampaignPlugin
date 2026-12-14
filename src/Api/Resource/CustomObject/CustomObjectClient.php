<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\CustomObject;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

/**
 * Custom object schemas (/customObjects/schemas). Records are added by the custom objects task.
 */
final readonly class CustomObjectClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    /**
     * @return Page<CustomObjectSchema>
     */
    public function listSchemas(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page('customObjects/schemas', 'schemas', $query)->map(CustomObjectSchema::fromArray(...));
    }

    public function getSchema(string $id): CustomObjectSchema
    {
        return CustomObjectSchema::fromArray($this->rest->get('customObjects/schemas/' . rawurlencode($id))->json()->requiredObject('schema')->raw());
    }
}
