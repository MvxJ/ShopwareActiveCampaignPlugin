<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Removes the personal data of a person from the plugin tables it owns (one implementation per
 * owner). Extensions with their own tables add an implementation; every plugin table must be covered
 * by an eraser or be listed in Privacy\NoPersonalData (unit test).
 */
#[AutoconfigureTag(self::ERASER_TAG)]
interface LocalDataEraserInterface
{
    public const ERASER_TAG = 'mvx_active_campaign.privacy.local_eraser';

    /**
     * Tables this eraser cleans.
     *
     * @return list<string>
     */
    public static function tables(): array;

    /**
     * @return int affected rows
     */
    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int;
}
