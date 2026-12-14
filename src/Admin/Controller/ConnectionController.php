<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Exception\ConnectionException;
use Mvx\ActiveCampaign\Connection\Removal\ConnectionRemover;
use Mvx\ActiveCampaign\Connection\Write\ConnectionInput;
use Mvx\ActiveCampaign\Connection\Write\ConnectionTestRunner;
use Mvx\ActiveCampaign\Connection\Write\ConnectionWriter;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Write side of connections. Credentials can only be set here; reads use the regular Admin API
 * (/api/search/activecampaign-connection), which never contains a secret.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class ConnectionController
{
    private const CREATE_PRIVILEGE = 'activecampaign_connection:create';

    public function __construct(
        private ConnectionWriter $writer,
        private ConnectionTestRunner $testRunner,
        private ConnectionRemover $remover,
        private ConnectionResolver $resolver,
    ) {
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/connection',
        name: 'api.action.mvx-active-campaign.connection.save',
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function save(Request $request, Context $context): JsonResponse
    {
        $input = ConnectionInput::fromArray($request->request->all());

        if (($input->id === null || $this->resolver->get($input->id, $context) === null) && !$context->isAllowed(self::CREATE_PRIVILEGE)) {
            throw ConnectionException::permissionDenied(self::CREATE_PRIVILEGE);
        }

        $result = $this->writer->save($input, $context);
        $connection = $this->resolver->get($result->id, $context);

        return new JsonResponse([
            'id' => $result->id,
            'status' => $connection?->getStatus()->value,
            'apiKeyHint' => $connection?->getApiKeyHint(),
            'warnings' => $result->warnings,
        ]);
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/connection/test',
        name: 'api.action.mvx-active-campaign.connection.test',
        defaults: ['_acl' => ['activecampaign_connection:update']],
        methods: ['POST'],
    )]
    public function test(Request $request): JsonResponse
    {
        $id = self::optionalString($request->request->all(), 'id');
        $id = $id === null ? null : strtolower($id);
        if ($id !== null && !Uuid::isValid($id)) {
            throw ConnectionException::invalidInput('id', 'not a valid id');
        }

        $data = $request->request->all();
        $result = $this->testRunner->test($id, self::optionalString($data, 'apiUrl'), self::optionalString($data, 'apiKey'));

        return new JsonResponse($result->toArray() + ['status' => ConnectionTestRunner::status($result)->value]);
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/connection/{connectionId}',
        name: 'api.action.mvx-active-campaign.connection.delete',
        requirements: ['connectionId' => '[0-9a-fA-F]{32}'],
        defaults: ['_acl' => ['activecampaign_connection:delete']],
        methods: ['DELETE'],
    )]
    public function delete(string $connectionId, Request $request, Context $context): JsonResponse
    {
        $options = $request->request->all() + $request->query->all();

        $report = $this->remover->remove(
            strtolower($connectionId),
            filter_var($options['removeRemoteData'] ?? true, \FILTER_VALIDATE_BOOL),
            filter_var($options['force'] ?? false, \FILTER_VALIDATE_BOOL),
            $context,
        );

        return new JsonResponse($report->toArray());
    }

    /**
     * @param array<mixed> $data
     */
    private static function optionalString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
