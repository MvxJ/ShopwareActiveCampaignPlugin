<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Setup;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Tracking\Event\CustomEventName;

/**
 * Event names of the track event flow actions, registered in ActiveCampaign by the tracking setup
 * so that automations can start on them.
 */
final readonly class FlowEventNameCollector
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = [];
        foreach ($this->connection->fetchFirstColumn('SELECT `config` FROM `flow_sequence` WHERE `action_name` = ?', [FlowActionType::TrackEvent->actionName()]) as $config) {
            $decoded = \is_string($config) ? json_decode($config, true) : null;
            $name = \is_array($decoded) && \is_string($decoded['eventName'] ?? null) ? CustomEventName::normalize($decoded['eventName']) : null;
            if ($name !== null) {
                $names[$name] = true;
            }
        }

        return array_map('strval', array_keys($names));
    }
}
