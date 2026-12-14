<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api;

use Mvx\ActiveCampaign\Api\Exception\InvalidCredentialsConfigurationException;

/**
 * Everything needed to talk to one ActiveCampaign account. Built by the connection layer from its
 * stored (decrypted) settings; the API layer never reads credentials from the configuration.
 */
final readonly class ConnectionCredentials
{
    public function __construct(
        public BaseUrl $baseUrl,
        #[\SensitiveParameter]
        public string $apiToken,
        public ?string $connectionId = null,
    ) {
    }

    public static function fromStrings(
        string $url,
        #[\SensitiveParameter]
        string $apiToken,
        ?string $connectionId = null,
    ): self {
        $apiToken = trim($apiToken);
        if ($apiToken === '') {
            throw new InvalidCredentialsConfigurationException('The API token must not be empty.');
        }

        return new self(BaseUrl::fromString($url), $apiToken, $connectionId);
    }

    /**
     * @return array<string, string|null>
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl->toString(),
            'apiToken' => '***',
            'connectionId' => $this->connectionId,
        ];
    }
}
