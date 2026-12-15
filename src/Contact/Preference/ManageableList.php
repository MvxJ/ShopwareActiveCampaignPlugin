<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

/**
 * A list the customer may manage, with the label and description in the display language.
 */
final readonly class ManageableList
{
    public function __construct(
        public string $listId,
        public string $label,
        public ?string $description,
        public bool $offerAtSignup,
        public int $position,
        public bool $needsConsent,
    ) {
    }
}
