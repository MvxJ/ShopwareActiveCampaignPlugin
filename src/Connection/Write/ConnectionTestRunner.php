<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Write;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\BaseUrl;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTester;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTestResult;
use Mvx\ActiveCampaign\Api\ConnectionTest\FeatureAvailability;
use Mvx\ActiveCampaign\Api\Exception\InvalidCredentialsConfigurationException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionStatus;
use Mvx\ActiveCampaign\Connection\Exception\ConnectionException;
use Mvx\ActiveCampaign\Connection\Secret\ConnectionSecretStore;
use Mvx\ActiveCampaign\Connection\Secret\SecretField;
use Mvx\ActiveCampaign\Connection\Secret\SecretUnreadableException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;

/**
 * Runs the connection test with entered or stored credentials and records the outcome on the
 * connection when its stored credentials were tested.
 */
final readonly class ConnectionTestRunner
{
    public function __construct(
        private ConnectionTester $tester,
        private ConnectionSecretStore $secrets,
        private Connection $connection,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @throws ConnectionException when no API key is available or the URL is invalid
     */
    public function test(?string $connectionId, ?string $apiUrl, #[\SensitiveParameter] ?string $apiKey): ConnectionTestResult
    {
        $storedUrl = $connectionId !== null ? $this->storedUrl($connectionId) : null;
        if ($connectionId !== null && $storedUrl === null) {
            throw ConnectionException::notFound($connectionId);
        }

        $baseUrl = self::baseUrl($apiUrl ?? $storedUrl ?? '');
        $token = $apiKey ?? ($connectionId !== null ? $this->storedKey($connectionId) : null);
        if ($token === null) {
            throw ConnectionException::apiKeyRequired();
        }

        $result = $this->tester->test(new ConnectionCredentials($baseUrl, $token));

        $testedStoredCredentials = $connectionId !== null && $apiKey === null && $baseUrl->toString() === $storedUrl;
        if ($testedStoredCredentials) {
            $this->record($connectionId, $result);
        }

        return $result;
    }

    public static function baseUrl(string $url): BaseUrl
    {
        try {
            return BaseUrl::fromString($url);
        } catch (InvalidCredentialsConfigurationException $e) {
            throw ConnectionException::invalidApiUrl($e->getMessage(), $e);
        }
    }

    /**
     * Turns a failed test into the error that blocks saving credentials.
     */
    public static function assertSuccessful(ConnectionTestResult $result): void
    {
        if ($result->successful) {
            return;
        }

        $reason = (string) $result->errorMessage;

        throw match ($result->errorCode) {
            'authentication' => ConnectionException::invalidApiKey($reason),
            'unreachable', 'rate_limited' => ConnectionException::accountUnreachable($reason),
            default => ConnectionException::connectionTestFailed($reason),
        };
    }

    public static function status(ConnectionTestResult $result): ConnectionStatus
    {
        return match (true) {
            $result->successful => ConnectionStatus::Ok,
            $result->errorCode === 'authentication' => ConnectionStatus::InvalidCredentials,
            default => ConnectionStatus::Unreachable,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function features(ConnectionTestResult $result): array
    {
        return array_map(static fn (FeatureAvailability $availability): string => $availability->value, $result->features);
    }

    /**
     * Stored API key of the connection.
     *
     * @throws ConnectionException
     */
    public function storedKey(string $connectionId): ?string
    {
        try {
            return $this->secrets->read($connectionId, SecretField::ApiKey);
        } catch (SecretUnreadableException) {
            throw ConnectionException::credentialsUnreadable($connectionId);
        }
    }

    private function storedUrl(string $connectionId): ?string
    {
        $url = $this->connection->fetchOne(
            'SELECT `api_url` FROM `activecampaign_connection` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($connectionId)],
        );

        return \is_string($url) ? $url : null;
    }

    private function record(string $connectionId, ConnectionTestResult $result): void
    {
        $previous = $this->connection->fetchOne('SELECT `status` FROM `activecampaign_connection` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($connectionId)]);
        $values = [
            'status' => self::status($result)->value,
            'last_tested_at' => $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            'last_test_error' => $result->successful ? null : mb_substr((string) $result->errorMessage, 0, 1024),
        ];

        if ($result->successful) {
            $values['features'] = json_encode(self::features($result), \JSON_THROW_ON_ERROR);
            $values['account_name'] = $result->accountName;
        }

        $this->connection->update('activecampaign_connection', $values, ['id' => Uuid::fromHexToBytes($connectionId)]);

        if ($result->successful && \is_string($previous) && $previous !== ConnectionStatus::Ok->value && $previous !== ConnectionStatus::Untested->value) {
            $this->events?->dispatch(new ConnectionRecoveredEvent(strtolower($connectionId)));
        }
    }
}
