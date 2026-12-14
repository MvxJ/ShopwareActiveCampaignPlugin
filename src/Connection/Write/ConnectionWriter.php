<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Write;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTester;
use Mvx\ActiveCampaign\Api\ConnectionTest\FeatureAvailability;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\DeepData\DeepDataConnectionSynchronizer;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionCollection;
use Mvx\ActiveCampaign\Connection\Exception\ConnectionException;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;

/**
 * Creates and updates connections. This is the only way to set credentials:
 *
 *  - new credentials (new connection, entered API key or changed URL) are tested first and the
 *    save is blocked when the test fails;
 *  - other fields (name, active, channels, defaults, module switches) are saved without calling
 *    ActiveCampaign;
 *  - secrets are encrypted and written next to the DAL data in the same transaction;
 *  - afterwards the DeepData connection is created when the module is on and the plan offers it.
 *    A failure there does not undo the save; it is returned as a warning and retried on the next
 *    save.
 */
final readonly class ConnectionWriter
{
    /**
     * @param EntityRepository<ConnectionCollection> $activecampaignConnectionRepository
     * @param EntityRepository<\Shopware\Core\Framework\DataAbstractionLayer\EntityCollection<\Shopware\Core\Framework\DataAbstractionLayer\Entity>> $activecampaignConnectionSalesChannelRepository
     */
    public function __construct(
        private Connection $connection,
        private EntityRepository $activecampaignConnectionRepository,
        private EntityRepository $activecampaignConnectionSalesChannelRepository,
        private ConnectionTester $tester,
        private ConnectionTestRunner $testRunner,
        private ConnectionSecretStore $secrets,
        private ConnectionClientProvider $clientProvider,
        private DeepDataConnectionSynchronizer $deepData,
        private ClockInterface $clock,
    ) {
    }

    public function save(ConnectionInput $input, Context $context): SaveResult
    {
        $existing = $input->id !== null ? $this->existing($input->id) : null;
        $id = $input->id ?? Uuid::randomHex();
        $baseUrl = ConnectionTestRunner::baseUrl($input->apiUrl);
        $urlChanged = $existing === null || $existing['apiUrl'] !== $baseUrl->toString();

        if ($existing === null && $input->apiKey === null) {
            throw ConnectionException::apiKeyRequired();
        }

        $this->assertSalesChannelsFree($id, $input->salesChannelIds);
        $this->assertCategoriesExist($input->catalogCategoryIds);

        $data = [
            'id' => $id,
            'name' => $input->name,
            'active' => $input->active,
            'apiUrl' => $baseUrl->toString(),
            'trackingAccountId' => $input->trackingAccountId,
            'defaultListId' => $input->defaultListId,
            'defaultTags' => $input->defaultTags === [] ? null : $input->defaultTags,
            'doubleOptInMode' => $input->doubleOptInMode->value,
            'moduleToggles' => $input->moduleToggles === [] ? null : $input->moduleToggles,
            'eventToggles' => $input->eventToggles === [] ? null : $input->eventToggles,
            'logoUrl' => $input->logoUrl,
            'syncGuests' => $input->syncGuests,
            'contactNote' => $input->contactNote,
            'contactDeleteMode' => $input->contactDeleteMode->value,
            'personalData' => $input->personalData->toArray(),
            'ecomCancelledMode' => $input->ecomCancelledMode->value,
            'ecomImportMonths' => $input->ecomImportMonths,
            'abandonedCartDelayMinutes' => $input->abandonedCartDelayMinutes,
            'abandonedCartMaxAgeDays' => $input->abandonedCartMaxAgeDays,
            'abandonedCartLinkDays' => $input->abandonedCartLinkDays,
            'abandonedCartConsent' => $input->abandonedCartConsent->value,
            'catalogSalesChannelId' => $input->catalogSalesChannelId,
            'catalogCategoryIds' => $input->catalogCategoryIds === [] ? null : $input->catalogCategoryIds,
            'catalogOnlyAvailable' => $input->catalogOnlyAvailable,
            'customTrackingEvents' => $input->customTrackingEvents === [] ? null : $input->customTrackingEvents,
            'webhookSubscribeSources' => $input->webhookSubscribeSources,
            'webhookBounceAction' => $input->webhookBounceAction->value,
            'contactFormSync' => $input->contactFormSync,
            'contactFormTag' => $input->contactFormTag,
            'salesChannels' => array_map(static fn (string $salesChannelId): array => ['id' => $salesChannelId], $input->salesChannelIds),
        ];

        if ($input->crmSettings !== null) {
            // absent in the request: the stored CRM options stay
            $data['crmSettings'] = $input->crmSettings->toArray();
        }
        if ($input->customObjectSettings !== null) {
            // absent in the request: the stored switches stay
            $data['customObjectSettings'] = $input->customObjectSettings->toArray();
        }
        $features = $existing['features'] ?? [];
        $deepDataConnectionId = $existing['deepDataConnectionId'] ?? null;

        if ($input->apiKey !== null || $urlChanged) {
            $token = $input->apiKey ?? $this->testRunner->storedKey($id) ?? throw ConnectionException::apiKeyRequired();
            $result = $this->tester->test(new ConnectionCredentials($baseUrl, $token));
            ConnectionTestRunner::assertSuccessful($result);

            $features = ConnectionTestRunner::features($result);
            $data += [
                'status' => ConnectionTestRunner::status($result)->value,
                'accountName' => $result->accountName,
                'features' => $features,
                'lastTestedAt' => $this->clock->now(),
                'lastTestError' => null,
            ];

            if ($urlChanged) {
                // a DeepData connection belongs to the previous account
                $data['deepDataConnectionId'] = $deepDataConnectionId = null;
            }
        }

        $catalogChanged = $existing !== null && $existing['catalog'] !== $input->catalogSettings();

        $this->connection->transactional(function () use ($id, $data, $input, $context, $catalogChanged): void {
            $context->scope(Context::SYSTEM_SCOPE, function (Context $systemContext) use ($id, $data, $input): void {
                $this->activecampaignConnectionRepository->upsert([$data], $systemContext);
                $this->removeOtherSalesChannels($id, $input->salesChannelIds, $systemContext);
            });

            if ($input->apiKey !== null) {
                $this->secrets->store($id, SecretField::ApiKey, $input->apiKey);
            }

            if ($input->eventKey !== null) {
                $this->secrets->store($id, SecretField::EventKey, $input->eventKey);
            }

            if ($catalogChanged) {
                // the administration offers a catalog resync until it is started
                $this->connection->executeStatement(
                    'UPDATE `activecampaign_connection` SET `catalog_settings_changed_at` = :now WHERE `id` = :id',
                    [
                        'now' => \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                        'id' => Uuid::fromHexToBytes($id),
                    ],
                );
            }
        });

        $warnings = $this->sharedApiUrlWarnings($id, $baseUrl->toString());

        // abandoned carts are e-commerce orders as well
        $deepDataOn = ($input->moduleToggles[Module::DeepData->value] ?? Module::DeepData->isEnabledByDefault())
            || ($input->moduleToggles[Module::AbandonedCart->value] ?? Module::AbandonedCart->isEnabledByDefault());
        $deepDataAvailable = ($features[AccountFeature::DeepData->value] ?? null) === FeatureAvailability::Available->value;
        if ($deepDataOn && $deepDataAvailable && $deepDataConnectionId === null) {
            $warning = $this->createDeepDataConnection($id, $input);
            if ($warning !== null) {
                $warnings[] = $warning;
            }
        }

        return new SaveResult($id, $warnings);
    }

    /**
     * @return array{code: string, message: string}|null
     */
    private function createDeepDataConnection(string $id, ConnectionInput $input): ?array
    {
        $shop = $this->shopUrl($input->salesChannelIds);
        if ($shop === null) {
            return ['code' => 'DEEP_DATA_NO_DOMAIN', 'message' => 'Assign a sales channel with a domain to create the DeepData connection.'];
        }

        try {
            $deepDataId = $this->deepData->ensure(
                $this->clientProvider->forConnection($id),
                $id,
                (string) (parse_url($shop, \PHP_URL_HOST) ?: $input->name),
                $shop,
                $input->logoUrl ?? '',
            );
        } catch (ActiveCampaignApiException|ConnectionUnavailableException $e) {
            return ['code' => 'DEEP_DATA_FAILED', 'message' => $e->getMessage()];
        }

        // orders placed before are historical: imported with source 0, so they start no automation
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `deep_data_connection_id` = :deepDataId, `deep_data_since` = :now WHERE `id` = :id',
            [
                'deepDataId' => $deepDataId,
                'now' => \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'id' => Uuid::fromHexToBytes($id),
            ],
        );

        return null;
    }

    /**
     * @return array{apiUrl: string, features: array<string, string>, deepDataConnectionId: ?string, catalog: array{catalogSalesChannelId: ?string, catalogCategoryIds: list<string>, catalogOnlyAvailable: bool}}|null
     */
    private function existing(string $id): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT `api_url`, `features`, `deep_data_connection_id`, LOWER(HEX(`catalog_sales_channel_id`)) AS `catalog_sales_channel_id`,
                `catalog_category_ids`, `catalog_only_available`
             FROM `activecampaign_connection` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($id)],
        );

        if ($row === false || !\is_string($row['api_url'])) {
            return null;
        }

        $decoded = \is_string($row['features']) ? json_decode($row['features'], true) : null;
        $features = [];
        foreach (\is_array($decoded) ? $decoded : [] as $feature => $availability) {
            if (\is_string($feature) && \is_string($availability)) {
                $features[$feature] = $availability;
            }
        }

        return [
            'apiUrl' => $row['api_url'],
            'features' => $features,
            'deepDataConnectionId' => \is_string($row['deep_data_connection_id']) ? $row['deep_data_connection_id'] : null,
            'catalog' => (new ConnectionInput(
                null,
                '',
                true,
                '',
                catalogSalesChannelId: \is_string($row['catalog_sales_channel_id']) && $row['catalog_sales_channel_id'] !== '' ? $row['catalog_sales_channel_id'] : null,
                catalogCategoryIds: self::idList($row['catalog_category_ids']),
                catalogOnlyAvailable: (bool) $row['catalog_only_available'],
            ))->catalogSettings(),
        ];
    }

    /**
     * @return list<string>
     */
    private static function idList(mixed $json): array
    {
        $decoded = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($decoded) ? array_values(array_map(strtolower(...), array_filter($decoded, 'is_string'))) : [];
    }

    /**
     * @param list<string> $categoryIds
     */
    private function assertCategoriesExist(array $categoryIds): void
    {
        if ($categoryIds === []) {
            return;
        }
        $found = $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT `id`) FROM `category` WHERE `id` IN (:ids) AND `version_id` = :live',
            ['ids' => Uuid::fromHexToBytesList($categoryIds), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ['ids' => ArrayParameterType::BINARY],
        );
        if ((int) (is_numeric($found) ? $found : 0) !== \count($categoryIds)) {
            throw ConnectionException::invalidInput('catalogCategoryIds', 'contains a category that does not exist');
        }
    }

    /**
     * @param list<string> $salesChannelIds
     */
    private function assertSalesChannelsFree(string $id, array $salesChannelIds): void
    {
        if ($salesChannelIds === []) {
            return;
        }

        $taken = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`sales_channel_id`)) FROM `activecampaign_connection_sales_channel`
             WHERE `sales_channel_id` IN (:salesChannelIds) AND `connection_id` <> :id',
            ['salesChannelIds' => Uuid::fromHexToBytesList($salesChannelIds), 'id' => Uuid::fromHexToBytes($id)],
            ['salesChannelIds' => ArrayParameterType::BINARY],
        );

        if ($taken !== []) {
            throw ConnectionException::salesChannelAlreadyAssigned(self::strings($taken));
        }
    }

    /**
     * @param list<string> $keep
     */
    private function removeOtherSalesChannels(string $id, array $keep, Context $context): void
    {
        $assigned = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`sales_channel_id`)) FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = :id',
            ['id' => Uuid::fromHexToBytes($id)],
        );

        $remove = array_diff(self::strings($assigned), $keep);
        if ($remove === []) {
            return;
        }

        $this->activecampaignConnectionSalesChannelRepository->delete(
            array_values(array_map(static fn (string $salesChannelId): array => ['connectionId' => $id, 'salesChannelId' => $salesChannelId], $remove)),
            $context,
        );
    }

    /**
     * @return list<array{code: string, message: string}>
     */
    private function sharedApiUrlWarnings(string $id, string $apiUrl): array
    {
        $others = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `activecampaign_connection` WHERE `api_url` = :url AND `id` <> :id',
            ['url' => $apiUrl, 'id' => Uuid::fromHexToBytes($id)],
        );

        return is_numeric($others) && (int) $others > 0
            ? [['code' => 'API_URL_SHARED', 'message' => 'Another connection uses the same ActiveCampaign account; they share its rate limit.']]
            : [];
    }

    /**
     * URL of the first domain of the first assigned sales channel.
     *
     * @param list<string> $salesChannelIds
     */
    private function shopUrl(array $salesChannelIds): ?string
    {
        if ($salesChannelIds === []) {
            return null;
        }

        $url = $this->connection->fetchOne(
            'SELECT `url` FROM `sales_channel_domain` WHERE `sales_channel_id` = :salesChannelId ORDER BY `created_at` LIMIT 1',
            ['salesChannelId' => Uuid::fromHexToBytes($salesChannelIds[0])],
        );

        return \is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, 'is_string'));
    }
}
