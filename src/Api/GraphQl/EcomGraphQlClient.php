<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\GraphQl;

use Mvx\ActiveCampaign\Api\Exception\GraphQlException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Http\JsonObject;
use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Logging\Redactor;

/**
 * Ecommerce GraphQL API (POST /api/3/ecom/graphql: products, browse sessions). Uses the same
 * transport and rate limit bucket as REST. Typed operations are added by the product catalog and
 * abandoned cart tasks.
 *
 * Error handling is based on the GraphQL convention (HTTP 200 with errors[]); the error codes
 * ActiveCampaign uses are not confirmed yet (@todo sandbox).
 */
final readonly class EcomGraphQlClient
{
    public const PATH = 'ecom/graphql';

    private const THROTTLED_CODES = ['THROTTLED', 'RATE_LIMITED', 'TOO_MANY_REQUESTS'];

    private const SERVER_ERROR_CODES = ['INTERNAL_SERVER_ERROR', 'SERVICE_UNAVAILABLE'];

    public function __construct(
        private RestClient $rest,
        private Redactor $redactor = new Redactor(),
    ) {
    }

    /**
     * @param array<string, mixed> $variables
     * @param bool $idempotent true for upserts (e.g. bulkUpsertProducts) that may be repeated
     */
    public function execute(string $query, array $variables = [], ?string $operationName = null, bool $idempotent = false): GraphQlResult
    {
        $body = ['query' => $query];
        if ($variables !== []) {
            $body['variables'] = $variables;
        }
        if ($operationName !== null) {
            $body['operationName'] = $operationName;
        }

        $json = $this->rest->post(self::PATH, $body, $idempotent)->json();
        $errors = $json->objects('errors');
        if ($errors !== []) {
            throw $this->exception($errors, $operationName);
        }

        return new GraphQlResult($json->object('data')->raw(), $json->object('extensions')->raw());
    }

    /**
     * @param non-empty-list<JsonObject> $errors
     */
    private function exception(array $errors, ?string $operationName): GraphQlException|RateLimitedException|ServerErrorException
    {
        $titles = [];
        $codes = [];
        foreach ($errors as $error) {
            $titles[] = $this->redactor->redactString($error->string('message', 'GraphQL error'));
            $code = $error->object('extensions')->nullableString('code');
            if ($code !== null) {
                $codes[] = strtoupper($code);
            }
        }

        $message = \sprintf('ActiveCampaign GraphQL %s failed: %s', $operationName ?? 'operation', implode('; ', $titles));
        $path = '/' . self::PATH;

        if (array_intersect($codes, self::THROTTLED_CODES) !== []) {
            return new RateLimitedException($message, 1, null, 'POST', $path, $titles);
        }

        if (array_intersect($codes, self::SERVER_ERROR_CODES) !== []) {
            return new ServerErrorException($message, null, 'POST', $path, $titles);
        }

        return new GraphQlException($message, null, 'POST', $path, $titles);
    }
}
