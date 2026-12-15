<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Run;

/**
 * One line of the dry run report. $refKey identifies the line within its run and kind (remote id
 * or field id), so a page that is processed twice writes the same lines.
 */
final readonly class MigrationItem
{
    public const KIND_CONTACT = 'contact';
    public const KIND_CUSTOMER = 'ecom_customer';
    public const KIND_ORDER = 'order';
    public const KIND_FIELD = 'field';

    public const MATCHED = 'matched';
    public const CONFLICT = 'conflict';
    public const AC_ONLY = 'ac_only';
    public const UNMAPPED = 'unmapped';

    /**
     * @param array<string, mixed> $detail
     */
    public function __construct(
        public string $kind,
        public string $outcome,
        public string $refKey,
        public ?string $email = null,
        public ?string $shopwareEntityId = null,
        public ?string $orderNumber = null,
        public ?string $remoteId = null,
        public array $detail = [],
    ) {
    }
}
