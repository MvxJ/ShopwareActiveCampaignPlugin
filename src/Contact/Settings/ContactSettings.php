<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Settings;

use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;

/**
 * Contact options of one connection.
 */
final readonly class ContactSettings
{
    public function __construct(
        public bool $syncGuests = false,
        public bool $contactNote = true,
        public ContactDeleteMode $deleteMode = ContactDeleteMode::Delete,
    ) {
    }
}
