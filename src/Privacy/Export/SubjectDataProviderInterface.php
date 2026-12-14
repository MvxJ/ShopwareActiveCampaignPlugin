<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Export;

use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Local data of a person for the export (right of access), one implementation per table owner.
 * Extensions with their own tables add an implementation.
 */
#[AutoconfigureTag(self::EXPORT_TAG)]
interface SubjectDataProviderInterface
{
    public const EXPORT_TAG = 'mvx_active_campaign.privacy.subject_data_provider';

    /**
     * Key of the data in the "local" part of the export.
     */
    public function key(): string;

    /**
     * @return list<array<string, mixed>>
     */
    public function export(ErasureSubject $subject): array;
}
