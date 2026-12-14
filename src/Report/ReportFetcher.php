<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\SortDirection;

/**
 * Reads one report kind from ActiveCampaign and normalises it to snapshot rows. Every request is
 * taken from the request budget; a kind stops paging when the budget is used up (the rows read so
 * far are kept). Counts are lifetime totals as ActiveCampaign reports them.
 */
final readonly class ReportFetcher
{
    public const CAMPAIGN_PAGES = 2;
    public const AUTOMATION_PAGES = 5;
    public const GOAL_PAGES = 2;
    public const CAMPAIGN_MAX_AGE_DAYS = 365;
    /** periods of the e-commerce revenue summary, in days */
    public const REVENUE_PERIODS = ['7d' => 7, '30d' => 30, '90d' => 90, '365d' => 365];

    private const CAMPAIGN_METRICS = [
        'sent' => 'send_amt',
        'opens' => 'opens',
        'uniqueOpens' => 'uniqueopens',
        'clicks' => 'linkclicks',
        'uniqueClicks' => 'uniquelinkclicks',
        'unsubscribes' => 'unsubscribes',
        'hardBounces' => 'hardbounces',
        'softBounces' => 'softbounces',
    ];

    /**
     * @return list<ReportRow>
     */
    public function fetch(ReportKind $kind, RestClient $rest, RequestBudget $budget, \DateTimeImmutable $now, ?int $deepDataConnectionId = null): array
    {
        return match ($kind) {
            ReportKind::Campaign => $this->campaigns($rest, $budget, $now),
            ReportKind::Automation => $this->automations($rest, $budget),
            ReportKind::Goal => $this->goals($rest, $budget),
            ReportKind::Conversion => $this->conversions($rest, $budget),
            ReportKind::Revenue => $deepDataConnectionId === null ? [] : $this->revenue($rest, $budget, $now, $deepDataConnectionId),
        };
    }

    /**
     * Latest campaigns first, sent within the last year.
     * @todo sandbox the status and type codes of GET /campaigns (undocumented)
     *
     * @return list<ReportRow>
     */
    private function campaigns(RestClient $rest, RequestBudget $budget, \DateTimeImmutable $now): array
    {
        $rows = [];
        $oldest = $now->modify('-' . self::CAMPAIGN_MAX_AGE_DAYS . ' days');
        $query = new ListQuery(100, 0, [], ['sdate' => SortDirection::Desc]);
        foreach ($this->pages($rest, 'campaigns', 'campaigns', $query, self::CAMPAIGN_PAGES, $budget) as $campaigns) {
            foreach ($campaigns as $campaign) {
                $sentAt = self::date($campaign['sdate'] ?? null);
                if ($sentAt !== null && $sentAt < $oldest) {
                    return $rows;
                }
                $metrics = ['type' => self::text($campaign['type'] ?? '')];
                foreach (self::CAMPAIGN_METRICS as $metric => $field) {
                    $metrics[$metric] = self::int($campaign[$field] ?? 0);
                }
                $rows[] = new ReportRow(self::text($campaign['id'] ?? ''), self::text($campaign['name'] ?? ''), $metrics, self::text($campaign['status'] ?? ''), $sentAt);
            }
        }

        return $rows;
    }

    /**
     * @return list<ReportRow>
     */
    private function automations(RestClient $rest, RequestBudget $budget): array
    {
        $rows = [];
        foreach ($this->pages($rest, 'automations', 'automations', new ListQuery(100), self::AUTOMATION_PAGES, $budget) as $automations) {
            foreach ($automations as $automation) {
                $rows[] = new ReportRow(
                    self::text($automation['id'] ?? ''),
                    self::text($automation['name'] ?? ''),
                    ['entered' => self::int($automation['entered'] ?? 0), 'exited' => self::int($automation['exited'] ?? 0)],
                    self::text($automation['status'] ?? ''),
                );
            }
        }

        return $rows;
    }

    /**
     * Goal counts come from meta.success (with_success=1), keyed by goal id.
     *
     * @return list<ReportRow>
     */
    private function goals(RestClient $rest, RequestBudget $budget): array
    {
        $rows = [];
        $query = (new ListQuery(100))->withExtra(['with_success' => 1]);
        foreach ($this->pages($rest, 'goals', 'goals', $query, self::GOAL_PAGES, $budget, $meta) as $goals) {
            $success = \is_array($meta['success'] ?? null) ? $meta['success'] : [];
            foreach ($goals as $goal) {
                $id = self::text($goal['id'] ?? '');
                $counts = \is_array($success[$id] ?? null) ? $success[$id] : [];
                $rows[] = new ReportRow(
                    $id,
                    self::text($goal['name'] ?? ''),
                    ['completed' => self::int($counts['completed'] ?? 0), 'entered' => self::int($counts['entered'] ?? 0)],
                    null,
                    null,
                    '',
                    self::nullableText($goal['seriesid'] ?? null),
                );
            }
        }

        return $rows;
    }

    /**
     * Conversions are a legacy, plan dependent feature.
     * @todo sandbox the list path (GET /conversions) and the with_counts fields
     *
     * @return list<ReportRow>
     */
    private function conversions(RestClient $rest, RequestBudget $budget): array
    {
        $rows = [];
        $query = (new ListQuery(100))->withExtra(['with_counts' => 1]);
        foreach ($this->pages($rest, 'conversions', 'conversions', $query, 1, $budget) as $conversions) {
            foreach ($conversions as $conversion) {
                $rows[] = new ReportRow(
                    self::text($conversion['id'] ?? ''),
                    self::text($conversion['name'] ?? ''),
                    ['total' => self::int($conversion['total'] ?? 0), 'last30Days' => self::int($conversion['total_last_30days'] ?? 0)],
                );
            }
        }

        return $rows;
    }

    /**
     * Revenue recorded in ActiveCampaign (not attributed to campaigns) per currency and period.
     * @todo sandbox GET /ai/ecom/revenueSummary: the response shape is assumed (entries with currency, revenue in minor units, orders, customers)
     *
     * @return list<ReportRow>
     */
    private function revenue(RestClient $rest, RequestBudget $budget, \DateTimeImmutable $now, int $deepDataConnectionId): array
    {
        $rows = [];
        foreach (self::REVENUE_PERIODS as $period => $days) {
            if (!$budget->take()) {
                break;
            }
            $data = $rest->get('ai/ecom/revenueSummary', [
                'startDate' => $now->modify('-' . $days . ' days')->format('Y-m-d'),
                'endDate' => $now->format('Y-m-d'),
                'connectionId' => $deepDataConnectionId,
            ])->data;
            foreach (self::revenueEntries($data) as $entry) {
                $currency = strtoupper(self::text($entry['currency'] ?? ''));
                if ($currency === '') {
                    continue;
                }
                $rows[] = new ReportRow($currency, null, [
                    'currency' => $currency,
                    'revenue' => self::int($entry['revenue'] ?? $entry['totalRevenue'] ?? $entry['total_revenue'] ?? 0),
                    'orders' => self::int($entry['orders'] ?? $entry['orderCount'] ?? $entry['totalOrders'] ?? 0),
                    'customers' => self::int($entry['customers'] ?? $entry['customerCount'] ?? $entry['totalCustomers'] ?? 0),
                ], null, null, $period);
            }
        }

        return $rows;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<array<mixed>>
     */
    public static function revenueEntries(array $data): array
    {
        if (isset($data['currency'])) {
            return [$data];
        }
        foreach ($data as $value) {
            if (\is_array($value) && $value !== []) {
                if (array_is_list($value)) {
                    return array_values(array_filter($value, '\is_array'));
                }
                $nested = self::revenueEntries($value);
                if ($nested !== []) {
                    return $nested;
                }
            }
        }

        return [];
    }

    /**
     * @param array<mixed>|null $meta set to the meta object of the last page
     *
     * @return \Generator<int, list<array<mixed>>>
     */
    private function pages(RestClient $rest, string $path, string $collectionKey, ListQuery $query, int $maxPages, RequestBudget $budget, ?array &$meta = null): \Generator
    {
        for ($page = 0; $page < $maxPages && $budget->take(); ++$page) {
            $offset = $page * $query->limit;
            $data = $rest->get($path, $query->withOffset($offset))->data;
            $meta = \is_array($data['meta'] ?? null) ? $data['meta'] : [];
            $items = \is_array($data[$collectionKey] ?? null) ? array_values(array_filter($data[$collectionKey], '\is_array')) : [];
            yield $items;

            $total = is_numeric($meta['total'] ?? null) ? (int) $meta['total'] : null;
            if (\count($items) < $query->limit || ($total !== null && $offset + $query->limit >= $total)) {
                return;
            }
        }
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || $value === '' || str_starts_with($value, '0000')) {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) round((float) $value) : 0;
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function nullableText(mixed $value): ?string
    {
        return \is_scalar($value) && (string) $value !== '' && (string) $value !== '0' ? (string) $value : null;
    }
}
