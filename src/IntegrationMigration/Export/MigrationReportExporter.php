<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Export;

use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItemStore;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRun;

/**
 * The dry run report as CSV (one line per report line, safe to open in a spreadsheet) or JSON
 * (run, totals and lines).
 */
final readonly class MigrationReportExporter
{
    public const COLUMNS = ['kind', 'outcome', 'email', 'order_number', 'activecampaign_id', 'shopware_id', 'reason', 'detail'];

    public function __construct(
        private MigrationItemStore $items,
    ) {
    }

    /**
     * @return \Generator<int, string> CSV lines with line breaks
     */
    public function csv(MigrationRun $run): \Generator
    {
        yield self::line(self::COLUMNS);
        foreach ($this->items->iterate($run->id) as $item) {
            yield self::line(self::row($item));
        }
    }

    /**
     * @return \Generator<int, string> chunks of one JSON document
     */
    public function json(MigrationRun $run): \Generator
    {
        $head = json_encode($run->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        yield '{"run":' . $head . ',"items":[';
        $first = true;
        foreach ($this->items->iterate($run->id) as $item) {
            unset($item['id'], $item['runId']);
            yield ($first ? '' : ',') . json_encode($item, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
            $first = false;
        }
        yield ']}';
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return list<string>
     */
    public static function row(array $item): array
    {
        $detail = \is_array($item['detail'] ?? null) ? $item['detail'] : [];

        return [
            self::text($item['kind'] ?? null),
            self::text($item['outcome'] ?? null),
            self::text($item['email'] ?? null),
            self::text($item['orderNumber'] ?? null),
            self::text($item['remoteId'] ?? null),
            self::text($item['shopwareEntityId'] ?? null),
            self::text($detail['reason'] ?? null),
            json_encode((object) array_diff_key($detail, ['reason' => true]), \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) ?: '{}',
        ];
    }

    /**
     * One CSV line; values a spreadsheet would run as a formula get a leading apostrophe.
     *
     * @param list<string> $values
     */
    public static function line(array $values): string
    {
        $cells = array_map(static function (string $value): string {
            if ($value !== '' && \in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $value = "'" . $value;
            }

            return '"' . str_replace('"', '""', $value) . '"';
        }, $values);

        return implode(',', $cells) . "\r\n";
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
