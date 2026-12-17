<?php

namespace App\Domain\Analytics;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use LogicException;
use RuntimeException;
use Throwable;

final class MatomoReportingClient
{
    private const METRICS = [
        'nb_visits',
        'nb_uniq_visitors',
        'nb_actions',
        'nb_actions_per_visit',
        'avg_time_on_site',
        'bounce_rate',
    ];

    public const PRESETS = ['today', '7d', '30d', '12m'];

    public const CACHE_SCHEMA = 13;

    public static function cacheKey(string $identity, string $preset, string $freshness): string
    {
        return 'analytics:matomo:v'.self::CACHE_SCHEMA.":{$identity}:{$preset}:{$freshness}";
    }

    public function cacheIdentity(?string $date = null): string
    {
        return $this->configuration->reportingIdentity().':'.($date ?? now($this->configuration->reportTimezone())->toDateString());
    }

    public static function isCurrentReport(mixed $report): bool
    {
        return is_array($report)
            && ($report['schema'] ?? null) === self::CACHE_SCHEMA
            && (
                ($report['status'] ?? null) === 'loading'
                || (in_array($report['status'] ?? null, ['available', 'stale'], true)
                    && is_array($report['report_availability'] ?? null))
            );
    }

    public function __construct(private readonly MatomoConfiguration $configuration) {}

    /** @return array<string, mixed> */
    public function report(string $preset = '30d'): array
    {
        if (! in_array($preset, self::PRESETS, true)) {
            throw new \InvalidArgumentException('Unsupported analytics range.');
        }

        if (! $this->configuration->reportingEnabled()) {
            return ['status' => 'disabled', 'message' => 'Matomo reporting is disabled.'];
        }

        try {
            $siteId = $this->configuration->siteId();
            $range = $this->range($preset);
            $identity = $this->cacheIdentity($range['end']);
            $freshKey = self::cacheKey($identity, $preset, 'fresh');
            $staleKey = self::cacheKey($identity, $preset, 'stale');

            $cached = Cache::get($freshKey);
            if (self::isCurrentReport($cached)) {
                $cached['cache'] = 'fresh';

                return $cached;
            }

            try {
                $report = $this->fetchReport($siteId, $range);
                $report['cache'] = 'live';
                Cache::put($freshKey, $report, $this->configuration->reportCacheSeconds());
                Cache::put($staleKey, $report, $this->configuration->reportStaleSeconds());

                return $report;
            } catch (Throwable $exception) {
                $stale = Cache::get($staleKey);
                if (self::isCurrentReport($stale)) {
                    $stale['status'] = 'stale';
                    $stale['cache'] = 'stale';
                    $stale['message'] = 'Live Matomo reporting is unavailable. Showing cached aggregate data.';

                    return $stale;
                }

                throw $exception;
            }
        } catch (ConnectionException) {
            return ['status' => 'unavailable', 'message' => 'Matomo Reporting API is unreachable.'];
        } catch (LogicException|RuntimeException) {
            return ['status' => 'unavailable', 'message' => 'Matomo reporting configuration or aggregate data is unavailable.'];
        } catch (Throwable) {
            return ['status' => 'unavailable', 'message' => 'Matomo Reporting API failed unexpectedly.'];
        }
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $report = $this->report('30d');

        if (! in_array($report['status'] ?? null, ['available', 'stale'], true)) {
            return $report;
        }

        return [
            'status' => $report['status'],
            'metrics' => $report['metrics'],
            'message' => $report['message'] ?? null,
        ];
    }

    /** @param array{preset:string,label:string,start:string,end:string,previous_start:string,previous_end:string} $range
     * @return array<string, mixed>
     */
    private function fetchReport(int $siteId, array $range): array
    {
        $date = $range['start'].','.$range['end'];
        $previousDate = $range['previous_start'].','.$range['previous_end'];
        $summaryPeriod = $range['preset'] === 'today' ? 'day' : 'range';
        $summaryDate = $range['preset'] === 'today' ? $range['end'] : $date;
        $previousSummaryDate = $range['preset'] === 'today' ? $range['previous_end'] : $previousDate;
        $eventSiteId = $this->configuration->eventSiteId();
        $artworkEventOptions = [
            'expanded' => 1,
            'secondaryDimension' => 'eventName',
            'filter_pattern' => '^artwork_',
            'filter_column' => 'label',
            'filter_limit' => -1,
            'filter_sort_column' => 'nb_events',
            'filter_sort_order' => 'desc',
        ];

        $definitions = [
            'summary' => $this->nestedRequest('VisitsSummary.get', $siteId, $summaryPeriod, $summaryDate),
            'previous_summary' => $this->nestedRequest('VisitsSummary.get', $siteId, $summaryPeriod, $previousSummaryDate),
            'series' => $this->nestedRequest('VisitsSummary.get', $siteId, 'day', $date),
            'content' => $this->nestedRequest('Actions.getPageUrls', $siteId, $summaryPeriod, $summaryDate, $this->topRows(-1, ['flat' => 1, 'filter_sort_column' => 'nb_hits'])),
            'entry_pages' => $this->nestedRequest('Actions.getEntryPageUrls', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12, ['flat' => 1, 'filter_sort_column' => 'nb_entrances'])),
            'exit_pages' => $this->nestedRequest('Actions.getExitPageUrls', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12, ['flat' => 1, 'filter_sort_column' => 'nb_exits'])),
            'downloads' => $eventSiteId === null ? null : $this->nestedRequest('Actions.getDownloads', $eventSiteId, $summaryPeriod, $summaryDate, $this->topRows(12, ['flat' => 1, 'filter_sort_column' => 'nb_hits'])),
            'outlinks' => $eventSiteId === null ? null : $this->nestedRequest('Actions.getOutlinks', $eventSiteId, $summaryPeriod, $summaryDate, $this->topRows(12, ['flat' => 1, 'filter_sort_column' => 'nb_hits'])),
            'site_searches' => $this->nestedRequest('Actions.getSiteSearchKeywords', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12)),
            'site_search_no_results' => $this->nestedRequest('Actions.getSiteSearchNoResultKeywords', $siteId, $summaryPeriod, $summaryDate, $this->topRows(8)),
            'events' => $eventSiteId === null ? null : $this->nestedRequest('Events.getAction', $eventSiteId, $summaryPeriod, $summaryDate, $this->topRows(-1, ['filter_sort_column' => 'nb_events', 'expanded' => 1, 'secondaryDimension' => 'eventName'])),
            'event_categories' => $eventSiteId === null ? null : $this->nestedRequest('Events.getCategory', $eventSiteId, $summaryPeriod, $summaryDate, $this->topRows(20, ['filter_sort_column' => 'nb_events'])),
            'event_names' => $eventSiteId === null ? null : $this->nestedRequest('Events.getName', $eventSiteId, $summaryPeriod, $summaryDate, $this->topRows(30, ['filter_sort_column' => 'nb_events'])),
            'referrers' => $this->nestedRequest('Referrers.getReferrerType', $siteId, $summaryPeriod, $summaryDate, $this->topRows(10)),
            'referrer_websites' => $this->nestedRequest('Referrers.getWebsites', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12, ['flat' => 1])),
            'socials' => $this->nestedRequest('Referrers.getSocials', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12, ['flat' => 1])),
            'search_engines' => $this->nestedRequest('Referrers.getSearchEngines', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12, ['flat' => 1])),
            'campaigns' => $this->nestedRequest('Referrers.getCampaigns', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12)),
            'ai_assistants' => $this->nestedRequest('Referrers.getAIAssistants', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12, ['flat' => 1])),
            'continents' => $this->nestedRequest('UserCountry.getContinent', $siteId, $summaryPeriod, $summaryDate, $this->topRows(10)),
            'countries' => $this->nestedRequest('UserCountry.getCountry', $siteId, $summaryPeriod, $summaryDate, $this->topRows(-1)),
            'previous_countries' => $this->nestedRequest('UserCountry.getCountry', $siteId, $summaryPeriod, $previousSummaryDate, $this->topRows(-1)),
            'devices' => $this->nestedRequest('DevicesDetection.getType', $siteId, $summaryPeriod, $summaryDate, $this->topRows(10)),
            'browsers' => $this->nestedRequest('DevicesDetection.getBrowsers', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12)),
            'operating_systems' => $this->nestedRequest('DevicesDetection.getOsFamilies', $siteId, $summaryPeriod, $summaryDate, $this->topRows(12)),
            'visit_duration' => $this->nestedRequest('VisitorInterest.getNumberOfVisitsPerVisitDuration', $siteId, $summaryPeriod, $summaryDate),
            'pages_per_visit' => $this->nestedRequest('VisitorInterest.getNumberOfVisitsPerPage', $siteId, $summaryPeriod, $summaryDate),
            'local_time' => $this->nestedRequest('VisitTime.getVisitInformationPerLocalTime', $siteId, $summaryPeriod, $summaryDate),
            'day_of_week' => $this->nestedRequest('VisitTime.getByDayOfWeek', $siteId, $summaryPeriod, $summaryDate),
            'returning' => $this->nestedRequest('VisitFrequency.get', $siteId, $summaryPeriod, $summaryDate),
            'artwork_event_series' => $eventSiteId === null ? null : $this->nestedRequest('Events.getAction', $eventSiteId, 'day', $date, $artworkEventOptions),
        ];

        // Keep unavailable event reports explicit, without querying the
        // log-import site or shifting the response-to-report mapping.
        $requests = array_filter($definitions, static fn (?string $request): bool => $request !== null);

        $response = Http::asForm()
            ->acceptJson()
            ->timeout($this->configuration->timeoutSeconds())
            ->post($this->configuration->baseUrl().'/index.php', [
                'module' => 'API',
                'method' => 'API.getBulkRequest',
                'format' => 'JSON',
                'token_auth' => $this->configuration->apiToken(),
                'urls' => array_values($requests),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Matomo Reporting API returned HTTP '.$response->status().'.');
        }

        $payload = $response->json();
        if (! is_array($payload) || ! array_is_list($payload)) {
            throw new RuntimeException('Matomo Reporting API returned malformed bulk JSON.');
        }

        $reports = array_fill_keys(array_keys($definitions), null);
        foreach (array_keys($requests) as $index => $name) {
            $reports[$name] = $this->reportPayload($payload, $index);
        }

        if ($reports['summary'] === null) {
            throw new RuntimeException('Matomo Reporting API omitted the required visit summary.');
        }

        $metrics = $this->normalizeSummary($reports['summary']);
        $previousMetrics = $reports['previous_summary'] === null
            ? null
            : $this->normalizeSummary($reports['previous_summary'], false);
        $series = $reports['series'] === null ? [] : $this->normalizeSeries($reports['series']);
        $artworkEvents = $this->normalizeNamedEvents($reports['events'], ['artwork_']);
        $contentEvents = $this->normalizeNamedEvents($reports['events'], ['gallery_', 'exhibition_', 'blog_']);
        $artworkEventSeries = $this->normalizeArtworkEventSeries($reports['artwork_event_series'], $range['end']);

        $rowMetrics = ['nb_visits', 'nb_uniq_visitors', 'nb_actions', 'nb_hits', 'nb_events', 'nb_entrances', 'nb_exits', 'bounce_rate', 'exit_rate', 'avg_time_on_page', 'avg_time_on_site'];
        $eventMetrics = ['nb_events', 'nb_visits', 'nb_uniq_visitors'];
        $visitMetrics = ['nb_visits', 'nb_uniq_visitors', 'nb_actions', 'bounce_rate', 'avg_time_on_site'];

        $sections = [
            'content' => $this->normalizeRows($reports['content'], $rowMetrics, 'content'),
            'entry_pages' => $this->normalizeRows($reports['entry_pages'], $rowMetrics, 'content'),
            'exit_pages' => $this->normalizeRows($reports['exit_pages'], $rowMetrics, 'content'),
            'downloads' => $this->normalizeRows($reports['downloads'], $rowMetrics, 'external'),
            'outlinks' => $this->normalizeRows($reports['outlinks'], $rowMetrics, 'external'),
            'site_searches' => $this->normalizeRows($reports['site_searches'], $rowMetrics),
            'site_search_no_results' => $this->normalizeRows($reports['site_search_no_results'], $rowMetrics),
            'events' => $this->normalizeRows($reports['events'], $eventMetrics),
            'event_categories' => $this->normalizeRows($reports['event_categories'], $eventMetrics),
            'event_names' => $this->normalizeRows($reports['event_names'], $eventMetrics),
            'referrers' => $this->normalizeRows($reports['referrers'], $visitMetrics),
            'referrer_websites' => $this->normalizeRows($reports['referrer_websites'], $visitMetrics, 'external'),
            'socials' => $this->normalizeRows($reports['socials'], $visitMetrics),
            'search_engines' => $this->normalizeRows($reports['search_engines'], $visitMetrics),
            'campaigns' => $this->normalizeRows($reports['campaigns'], $visitMetrics),
            'ai_assistants' => $this->normalizeRows($reports['ai_assistants'], $visitMetrics),
            'continents' => $this->normalizeRows($reports['continents'], $visitMetrics),
            'countries' => $this->normalizeRows($reports['countries'], $visitMetrics, 'country'),
            'previous_countries' => $this->normalizeRows($reports['previous_countries'], $visitMetrics, 'country'),
            'devices' => $this->normalizeRows($reports['devices'], $visitMetrics),
            'browsers' => $this->normalizeRows($reports['browsers'], $visitMetrics),
            'operating_systems' => $this->normalizeRows($reports['operating_systems'], $visitMetrics),
            'visit_duration' => $this->normalizeRows($reports['visit_duration'], ['nb_visits', 'nb_uniq_visitors']),
            'pages_per_visit' => $this->normalizeRows($reports['pages_per_visit'], ['nb_visits', 'nb_uniq_visitors']),
            'local_time' => $this->normalizeRows($reports['local_time'], ['nb_visits', 'nb_uniq_visitors']),
            'day_of_week' => $this->normalizeRows($reports['day_of_week'], ['nb_visits', 'nb_uniq_visitors']),
        ];

        // Keep availability independent of presentation text and distinguish
        // a successful empty report from a failed request.
        $reportAvailability = array_map(static fn (?array $report): bool => $report !== null, $reports);
        $reportAvailability['series'] = $series !== [];
        $reportAvailability['artwork_events'] = $this->namedEventsAvailable($reports['events'], ['artwork_']);
        $reportAvailability['content_events'] = $this->namedEventsAvailable($reports['events'], ['gallery_', 'exhibition_', 'blog_']);

        $warnings = [];
        if ($previousMetrics === null) {
            $warnings[] = 'Previous-period comparison is unavailable.';
        }
        if (($metrics['nb_uniq_visitors'] ?? null) === null) {
            $warnings[] = 'Range-level unique visitors are not enabled in Matomo; the remaining aggregate reports are still available.';
        }
        if ($series === []) {
            $warnings[] = 'Traffic time-series data is unavailable.';
        }
        foreach ($sections as $name => $rows) {
            if ($reports[$name] === null) {
                $warnings[] = ucfirst(str_replace('_', ' ', $name)).' report is unavailable.';
            }
        }
        if (! $reportAvailability['artwork_events']) {
            $warnings[] = 'Per-artwork interaction report is unavailable.';
        }
        if ($reports['artwork_event_series'] === null) {
            $warnings[] = 'Per-artwork interaction trend is unavailable.';
        }
        if ($reports['returning'] === null) {
            $warnings[] = 'Returning-visitor report is unavailable.';
        }

        return [
            'schema' => self::CACHE_SCHEMA,
            'status' => 'available',
            'generated_at' => now()->toIso8601String(),
            'range' => $range,
            'metrics' => $metrics,
            'comparison' => $this->comparison($metrics, $previousMetrics),
            'series' => $series,
            ...$sections,
            'artwork_events' => $artworkEvents,
            'content_events' => $contentEvents,
            'artwork_event_series' => $artworkEventSeries,
            'returning' => $this->normalizeNumericMap($reports['returning']),
            'report_availability' => $reportAvailability,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /** @param array<string, scalar> $extra
     * @return array<string, scalar>
     */
    private function topRows(int $limit, array $extra = []): array
    {
        return [
            'filter_limit' => $limit,
            'filter_sort_column' => 'nb_visits',
            'filter_sort_order' => 'desc',
            ...$extra,
        ];
    }

    /** @param array<string, scalar> $extra */
    private function nestedRequest(string $method, int $siteId, string $period, string $date, array $extra = []): string
    {
        return http_build_query([
            'method' => $method,
            'idSite' => $siteId,
            'period' => $period,
            'date' => $date,
            ...$extra,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<int, mixed> $payload */
    private function reportPayload(array $payload, int $index): ?array
    {
        $report = $payload[$index] ?? null;
        if (! is_array($report)) {
            return null;
        }
        if (($report['result'] ?? null) === 'error') {
            return null;
        }

        return $report;
    }

    /** @return array<string, float|null> */
    private function normalizeSummary(array $payload, bool $required = true): array
    {
        $metrics = [];
        foreach (self::METRICS as $metric) {
            $value = $this->numericValue($payload[$metric] ?? null);
            if ($value === null && $required && $metric === 'nb_visits') {
                throw new RuntimeException('Matomo Reporting API returned no valid visit count.');
            }
            $metrics[$metric] = $value;
        }

        return $metrics;
    }

    /** @return array<int, array{date:string,visits:float|null,actions:float|null}> */
    private function normalizeSeries(array $payload): array
    {
        $series = [];
        foreach ($payload as $key => $row) {
            if (! is_array($row) || ($row['result'] ?? null) === 'error') {
                continue;
            }

            $date = is_string($key) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $key) === 1
                ? $key
                : (is_string($row['date'] ?? null) ? $row['date'] : null);
            if ($date === null) {
                continue;
            }

            $series[] = [
                'date' => $date,
                'visits' => $this->numericValue($row['nb_visits'] ?? null),
                'actions' => $this->numericValue($row['nb_actions'] ?? null),
            ];
        }

        usort($series, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

        return $series;
    }

    /** @param list<string> $prefixes
     * @return list<array<string, float|string|null>>
     */
    private function normalizeNamedEvents(?array $payload, array $prefixes): array
    {
        if ($payload === null) {
            return [];
        }

        $rows = [];
        foreach ($payload as $actionRow) {
            if (! is_array($actionRow) || ! is_string($actionRow['label'] ?? null)) {
                continue;
            }

            $action = trim($actionRow['label']);
            if (! $this->matchesEventPrefix($action, $prefixes)) {
                continue;
            }

            $subtable = $actionRow['subtable'] ?? null;
            if (! is_array($subtable)) {
                continue;
            }

            foreach ($subtable as $nameRow) {
                if (! is_array($nameRow) || ! is_string($nameRow['label'] ?? null)) {
                    continue;
                }

                $analyticsKey = trim($nameRow['label']);
                if ($analyticsKey === '') {
                    continue;
                }

                $rows[] = [
                    'action' => $action,
                    'analytics_key' => $analyticsKey,
                    'nb_events' => $this->numericValue($nameRow['nb_events'] ?? null),
                    'nb_visits' => $this->numericValue($nameRow['nb_visits'] ?? null),
                    'nb_uniq_visitors' => $this->numericValue($nameRow['nb_uniq_visitors'] ?? null),
                    'nb_events_with_value' => $this->numericValue($nameRow['nb_events_with_value'] ?? null) ?? 0.0,
                    'sum_event_value' => $this->numericValue($nameRow['sum_event_value'] ?? null) ?? 0.0,
                    'avg_event_value' => $this->numericValue($nameRow['avg_event_value'] ?? null) ?? 0.0,
                ];
            }
        }

        return $rows;
    }

    /** @param list<string> $prefixes */
    private function matchesEventPrefix(string $action, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($action, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $prefixes */
    private function namedEventsAvailable(?array $payload, array $prefixes): bool
    {
        if ($payload === null) {
            return false;
        }
        foreach ($payload as $row) {
            if (is_array($row) && is_string($row['label'] ?? null)
                && $this->matchesEventPrefix($row['label'], $prefixes)
                && ($row['nb_events'] ?? 0) > 0
                && empty($row['subtable'])) {
                return false;
            }
        }

        return true;
    }

    /** @return list<array<string, float|string>> */
    private function normalizeArtworkEventSeries(?array $payload, string $fallbackDate): array
    {
        if ($payload === null || $payload === []) {
            return [];
        }

        $series = [];
        if (array_is_list($payload)) {
            foreach ($this->normalizeNamedEvents($payload, ['artwork_']) as $row) {
                $series[] = ['date' => $fallbackDate, ...$row];
            }

            return $series;
        }

        foreach ($payload as $date => $dayPayload) {
            if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ! is_array($dayPayload)) {
                continue;
            }

            foreach ($this->normalizeNamedEvents($dayPayload, ['artwork_']) as $row) {
                $series[] = ['date' => $date, ...$row];
            }
        }

        usort($series, static fn (array $a, array $b): int => strcmp((string) $a['date'], (string) $b['date']));

        return $series;
    }

    /** @param list<string> $metricNames
     * @return array<int, array<string, float|string|null>>
     */
    private function normalizeRows(?array $payload, array $metricNames, string $labelMode = 'generic'): array
    {
        if ($payload === null) {
            return [];
        }

        $rows = [];
        foreach ($payload as $row) {
            if (! is_array($row) || ! is_string($row['label'] ?? null)) {
                continue;
            }

            $normalized = ['label' => $this->sanitizeLabel($row['label'], $labelMode)];
            if ($labelMode === 'country') {
                $code = $row['code'] ?? null;
                $normalized['code'] = is_string($code) && preg_match('/^[a-z]{2}$/i', $code) === 1
                    ? strtolower($code)
                    : null;
            }
            foreach ($metricNames as $metric) {
                $normalized[$metric] = $this->numericValue($row[$metric] ?? null);
            }
            $rows[] = $normalized;
        }

        return $rows;
    }

    /** @return array<string, float> */
    private function normalizeNumericMap(?array $payload): array
    {
        if ($payload === null) {
            return [];
        }

        $normalized = [];
        foreach ($payload as $key => $value) {
            if (! is_string($key)) {
                continue;
            }
            $number = $this->numericValue($value);
            if ($number !== null) {
                $normalized[$key] = $number;
            }
        }

        return $normalized;
    }

    /** @param array<string, float|null> $current
     * @param  array<string, float|null>|null  $previous
     * @return array<string, float|null>
     */
    private function comparison(array $current, ?array $previous): array
    {
        $comparison = [];
        foreach (self::METRICS as $metric) {
            $currentValue = $current[$metric] ?? null;
            $previousValue = $previous[$metric] ?? null;
            if ($currentValue === null || $previousValue === null) {
                $comparison[$metric] = null;

                continue;
            }

            if ($previousValue == 0.0) {
                $comparison[$metric] = $currentValue == 0.0 ? 0.0 : null;

                continue;
            }

            $comparison[$metric] = (($currentValue - $previousValue) / abs($previousValue)) * 100;
        }

        return $comparison;
    }

    /** @return array{preset:string,label:string,start:string,end:string,previous_start:string,previous_end:string} */
    public function range(string $preset, ?string $timezone = null): array
    {
        $end = now($timezone ?? $this->configuration->reportTimezone())->startOfDay();
        $start = match ($preset) {
            'today' => $end->copy(),
            '7d' => $end->copy()->subDays(6),
            '30d' => $end->copy()->subDays(29),
            default => $end->copy()->subYear()->addDay(),
        };

        $days = $start->diffInDays($end) + 1;
        $previousEnd = $start->copy()->subDay();
        $previousStart = $previousEnd->copy()->subDays($days - 1);

        return [
            'preset' => $preset,
            'label' => match ($preset) {
                'today' => 'Today',
                '7d' => 'Last 7 days',
                '30d' => 'Last 30 days',
                default => 'Last 12 months',
            },
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'previous_start' => $previousStart->toDateString(),
            'previous_end' => $previousEnd->toDateString(),
        ];
    }

    private function numericValue(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (! is_string($value)) {
            return null;
        }

        $normalized = trim(str_replace(['%', ','], ['', '.'], $value));

        return is_numeric($normalized) ? (float) $normalized : null;
    }

    private function sanitizeLabel(string $label, string $mode = 'generic'): string
    {
        $label = trim($label);
        if ($label === '') {
            return 'Unknown';
        }

        if (filter_var($label, FILTER_VALIDATE_URL) !== false) {
            $host = parse_url($label, PHP_URL_HOST);
            $path = parse_url($label, PHP_URL_PATH);
            $path = is_string($path) && $path !== '' ? $path : '/';

            if ($mode === 'content') {
                return $path;
            }

            if ($mode === 'external' && is_string($host) && $host !== '') {
                return $host.($path === '/' ? '' : $path);
            }
        }

        $safe = preg_replace('/[?#].*$/', '', $label);

        return is_string($safe) && $safe !== '' ? $safe : 'Unknown';
    }
}
