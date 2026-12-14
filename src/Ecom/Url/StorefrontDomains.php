<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Url;

/**
 * Domains of some sales channels, see StorefrontUrlResolver. Ids are hex.
 */
final readonly class StorefrontDomains
{
    /**
     * @param list<array{id: string, channel: string, language: string, currency: string, url: string}> $domains
     */
    public function __construct(
        private array $domains,
    ) {
    }

    /**
     * @return array{id: string, url: string}|null
     */
    public function match(string $salesChannelId, string $languageId, ?string $currencyId = null): ?array
    {
        $language = $first = null;
        foreach ($this->domains as $domain) {
            if ($domain['channel'] !== $salesChannelId) {
                continue;
            }
            $first ??= $domain;
            if ($domain['language'] === $languageId) {
                if ($currencyId === null || $domain['currency'] === $currencyId) {
                    return ['id' => $domain['id'], 'url' => rtrim($domain['url'], '/')];
                }
                $language ??= $domain;
            }
        }
        $domain = $language ?? $first;

        return $domain === null ? null : ['id' => $domain['id'], 'url' => rtrim($domain['url'], '/')];
    }

    /**
     * @return list<string> URLs of the sales channel's domains, without a trailing slash
     */
    public function all(string $salesChannelId): array
    {
        $urls = [];
        foreach ($this->domains as $domain) {
            if ($domain['channel'] === $salesChannelId) {
                $urls[] = rtrim($domain['url'], '/');
            }
        }

        return $urls;
    }

    /**
     * @return array{id: string, url: string}|null
     */
    public function byId(string $domainId): ?array
    {
        foreach ($this->domains as $domain) {
            if ($domain['id'] === $domainId) {
                return ['id' => $domain['id'], 'url' => rtrim($domain['url'], '/')];
            }
        }

        return null;
    }
}
