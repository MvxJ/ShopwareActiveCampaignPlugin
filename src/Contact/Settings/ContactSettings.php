<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Settings;

use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Connection\Entity\PersonalDataOptions;

/**
 * Contact options of one connection, including the tag options (prefix, default tags, event tag
 * options as stored).
 */
final readonly class ContactSettings
{
    /**
     * @param list<string>        $defaultTags
     * @param array<mixed>        $eventTags
     */
    public function __construct(
        public bool $syncGuests = false,
        public bool $contactNote = true,
        public ContactDeleteMode $deleteMode = ContactDeleteMode::Delete,
        public string $tagPrefix = '',
        public array $defaultTags = [],
        public array $eventTags = [],
        public PersonalDataOptions $personalData = new PersonalDataOptions(),
    ) {
    }
}
