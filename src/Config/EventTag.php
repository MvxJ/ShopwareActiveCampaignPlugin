<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Config;

/**
 * Tags a contact earns once by an event (sticky: never removed by the tag rules' diff). Options per
 * connection in activecampaign_connection.event_tags: {key: {enabled: bool, name: string}}; a
 * missing entry is enabled with the key as name. The connection's tag prefix is prepended.
 */
enum EventTag: string
{
    case Registered = 'registered';
    case FirstOrder = 'first-order';
    case Newsletter = 'newsletter';

    /**
     * @param array<mixed> $options stored event tag options of a connection
     */
    public function isEnabledIn(array $options): bool
    {
        $option = \is_array($options[$this->value] ?? null) ? $options[$this->value] : [];

        return ($option['enabled'] ?? true) !== false;
    }

    /**
     * @param array<mixed> $options stored event tag options of a connection
     *
     * @return string tag name without prefix
     */
    public function nameIn(array $options): string
    {
        $option = \is_array($options[$this->value] ?? null) ? $options[$this->value] : [];
        $name = \is_string($option['name'] ?? null) ? trim($option['name']) : '';

        return $name === '' ? $this->value : $name;
    }
}
