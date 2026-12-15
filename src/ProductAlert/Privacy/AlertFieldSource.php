<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Privacy;

use Mvx\ActiveCampaign\Privacy\Erasure\AnonymizedFieldSourceInterface;
use Mvx\ActiveCampaign\ProductAlert\Delivery\AlertFieldProvider;

/**
 * The SW_ALERT_* fields (last alert of the contact) are blanked when a contact is anonymised.
 */
final readonly class AlertFieldSource implements AnonymizedFieldSourceInterface
{
    public function __construct(
        private AlertFieldProvider $fields,
    ) {
    }

    public function fieldIds(string $connectionId): array
    {
        return $this->fields->known($connectionId);
    }
}
