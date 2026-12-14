<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Write;

final readonly class SaveResult
{
    /**
     * @param list<array{code: string, message: string}> $warnings problems that did not prevent the save
     */
    public function __construct(
        public string $id,
        public array $warnings = [],
    ) {
    }
}
