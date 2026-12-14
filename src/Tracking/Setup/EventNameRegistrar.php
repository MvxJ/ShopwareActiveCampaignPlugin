<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Setup;

use Mvx\ActiveCampaign\Api\Exception\ClientErrorException;
use Mvx\ActiveCampaign\Api\Exception\PermanentApiException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Resource\Tracking\TrackingSetupClient;

/**
 * Registers the event names in ActiveCampaign, so that automations can start on them (tracking
 * itself works without). Add-only: names are never removed.
 */
final class EventNameRegistrar
{
    public const STATUS_REGISTERED = 'registered';
    public const STATUS_ADDED = 'added';
    public const STATUS_FAILED = 'failed';

    private function __construct()
    {
    }

    /**
     * @param list<string> $names
     *
     * @return list<array{name: string, status: string}>
     */
    public static function register(TrackingSetupClient $client, array $names): array
    {
        if ($names === []) {
            return [];
        }
        $registered = $client->eventNames();

        $result = [];
        foreach ($names as $name) {
            if (\in_array($name, $registered, true)) {
                $result[] = ['name' => $name, 'status' => self::STATUS_REGISTERED];

                continue;
            }

            try {
                $client->addEventName($name);
                $status = self::STATUS_ADDED;
            } catch (ValidationException) {
                $status = self::STATUS_REGISTERED;
            } catch (ClientErrorException $e) {
                $status = $e->getStatusCode() === 409 ? self::STATUS_REGISTERED : self::STATUS_FAILED;
            } catch (PermanentApiException) {
                $status = self::STATUS_FAILED;
            }
            $result[] = ['name' => $name, 'status' => $status];
        }

        return $result;
    }
}
