<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\CustomObject;

use Mvx\ActiveCampaign\Api\Exception\AuthenticationException;
use Mvx\ActiveCampaign\Api\Exception\FeatureUnavailableException;
use Mvx\ActiveCampaign\Api\Exception\PaymentRequiredException;
use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

/**
 * Custom object schemas (/customObjects/schemas) and records (/customObjects/records/{schemaId}).
 *
 * HTTP 402 and 403 on these paths mean that the plan lacks custom objects (records written through
 * the API need the Enterprise plan): they are thrown as FeatureUnavailableException, never as
 * AuthenticationException, so the connection is not marked as having invalid credentials. 401 stays
 * an authentication error.
 *
 * @todo sandbox the status code of plans without custom objects (assumed 402 or 403)
 * @todo sandbox records by external id on the API host (the reference shows the activehosted.com host)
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
        return self::guard(fn (): Page => (new Paginator($this->rest))->page('customObjects/schemas', 'schemas', $query)->map(CustomObjectSchema::fromArray(...)));
    }

    public function getSchema(string $id): CustomObjectSchema
    {
        return self::guard(fn (): CustomObjectSchema => CustomObjectSchema::fromArray(
            $this->rest->get('customObjects/schemas/' . rawurlencode($id), ['showFields' => 'all'])->json()->requiredObject('schema')->raw(),
        ));
    }

    /**
     * @param array<string, mixed> $schema slug, labels, description, fields, relationships
     */
    public function createSchema(array $schema): CustomObjectSchema
    {
        return self::guard(fn (): CustomObjectSchema => CustomObjectSchema::fromArray(
            $this->rest->post('customObjects/schemas', ['schema' => $schema])->json()->requiredObject('schema')->raw(),
        ));
    }

    /**
     * Replaces the schema definition; ActiveCampaign rejects removed fields and changed field types.
     *
     * @param array<string, mixed> $schema
     */
    public function updateSchema(string $id, array $schema): CustomObjectSchema
    {
        return self::guard(fn (): CustomObjectSchema => CustomObjectSchema::fromArray(
            $this->rest->put('customObjects/schemas/' . rawurlencode($id), ['schema' => $schema])->json()->requiredObject('schema')->raw(),
        ));
    }

    /**
     * Creates or updates the record with the external id (upsert).
     *
     * @param list<array{id: string, value: mixed}> $fields
     * @param array<string, list<string>>           $relationships e.g. ["primary-contact" => ["12"]]
     *
     * @return string id of the record
     */
    public function upsertRecord(string $schemaId, string $externalId, array $fields, array $relationships): string
    {
        return self::guard(function () use ($schemaId, $externalId, $fields, $relationships): string {
            $record = $this->rest->post(
                'customObjects/records/' . rawurlencode($schemaId),
                ['record' => ['externalId' => $externalId, 'fields' => $fields, 'relationships' => $relationships]],
                true,
            )->json()->object('record');

            return $record->nullableString('id') ?? (string) ($record->nullableInt('id') ?? '');
        });
    }

    /**
     * Deletes the record with the external id; throws NotFoundException when it does not exist.
     */
    public function deleteRecordByExternalId(string $schemaId, string $externalId): void
    {
        self::guard(fn () => $this->rest->delete('customObjects/records/' . rawurlencode($schemaId) . '/external/' . rawurlencode($externalId)));
    }

    /**
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    private static function guard(\Closure $call): mixed
    {
        try {
            return $call();
        } catch (PaymentRequiredException $error) {
            throw FeatureUnavailableException::from($error);
        } catch (AuthenticationException $error) {
            if ($error->getStatusCode() === 403) {
                throw FeatureUnavailableException::from($error);
            }

            throw $error;
        }
    }
}
