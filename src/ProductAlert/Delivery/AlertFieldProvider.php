<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldCreator;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;

/**
 * ActiveCampaign field ids of the SW_ALERT_* fields; missing fields are created (a field with the
 * same personalization tag is reused).
 */
final readonly class AlertFieldProvider
{
    public function __construct(
        private RemoteFieldStore $fields,
        private RemoteFieldCreator $creator,
    ) {
    }

    /**
     * @return array<string, int> field id by personalization tag
     */
    public function ensure(string $connectionId): array
    {
        $ids = [];
        $refresh = true;
        foreach (AlertField::cases() as $field) {
            $existing = $this->fields->findByPerstag($connectionId, $field->value);
            if ($existing === null) {
                $existing = $this->creator->create($connectionId, $field->request(), $refresh)['field'];
                $refresh = false;
            }
            $ids[$field->value] = $existing->id;
        }

        return $ids;
    }

    /**
     * @return list<int> ids of the fields that exist already (no request)
     */
    public function known(string $connectionId): array
    {
        $ids = [];
        foreach (AlertField::cases() as $field) {
            $existing = $this->fields->findByPerstag($connectionId, $field->value);
            if ($existing !== null) {
                $ids[] = $existing->id;
            }
        }

        return $ids;
    }
}
