<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Source;

/**
 * Money amount in integer cents; formatted with integer math, so hashes never depend on floats.
 */
final readonly class Cents
{
    public function __construct(
        public int $value,
    ) {
    }

    public function toDecimal(): string
    {
        $sign = $this->value < 0 ? '-' : '';
        $abs = abs($this->value);

        return $sign . intdiv($abs, 100) . '.' . str_pad((string) ($abs % 100), 2, '0', \STR_PAD_LEFT);
    }
}
