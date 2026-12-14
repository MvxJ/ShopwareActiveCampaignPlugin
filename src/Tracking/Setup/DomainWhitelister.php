<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Setup;

use Mvx\ActiveCampaign\Api\Exception\ClientErrorException;
use Mvx\ActiveCampaign\Api\Exception\PermanentApiException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Resource\Tracking\TrackingSetupClient;

/**
 * Adds the shop's hosts to the site tracking whitelist. Add-only: domains are never removed, the
 * merchant may track other sites with the same account. A forbidden answer (plan, permission or site
 * tracking off) stops the step; the status tells the administration.
 */
final class DomainWhitelister
{
    public const STATUS_LISTED = 'listed';
    public const STATUS_ADDED = 'added';
    public const STATUS_FORBIDDEN = 'forbidden';
    public const STATUS_FAILED = 'failed';

    private function __construct()
    {
    }

    /**
     * @param list<string> $hosts
     *
     * @return list<array{host: string, status: string}>
     */
    public static function whitelist(TrackingSetupClient $client, array $hosts): array
    {
        if ($hosts === []) {
            return [];
        }

        try {
            $listed = array_map(strtolower(...), $client->siteTrackingDomains());
        } catch (PermanentApiException $e) {
            return array_map(static fn (string $host): array => ['host' => $host, 'status' => self::isForbidden($e) ? self::STATUS_FORBIDDEN : self::STATUS_FAILED], $hosts);
        }

        $result = [];
        $forbidden = false;
        foreach ($hosts as $host) {
            if (\in_array($host, $listed, true)) {
                $result[] = ['host' => $host, 'status' => self::STATUS_LISTED];

                continue;
            }
            if ($forbidden) {
                $result[] = ['host' => $host, 'status' => self::STATUS_FORBIDDEN];

                continue;
            }

            try {
                $client->addSiteTrackingDomain($host);
                $status = self::STATUS_ADDED;
            } catch (ValidationException) {
                // 422: already listed
                $status = self::STATUS_LISTED;
            } catch (ClientErrorException $e) {
                $status = $e->getStatusCode() === 409 ? self::STATUS_LISTED : self::STATUS_FAILED;
            } catch (PermanentApiException $e) {
                $forbidden = self::isForbidden($e);
                $status = $forbidden ? self::STATUS_FORBIDDEN : self::STATUS_FAILED;
            }
            $result[] = ['host' => $host, 'status' => $status];
        }

        return $result;
    }

    private static function isForbidden(PermanentApiException $e): bool
    {
        return \in_array($e->getStatusCode(), [402, 403], true);
    }
}
