<?php

namespace App\Domain\Analytics;

use App\Models\BlogPost;
use App\Models\Exhibition;
use App\Models\SiteSection;

final class ArtistReportingService
{
    public function __construct(
        private readonly MatomoReportingClient $matomo,
        private readonly ArtworkAttentionReport $artworkAttention,
    ) {}

    /** Read a numeric metric without conflating unavailable values with zero. */
    public static function availableMetricValue(mixed $metric): ?float
    {
        if (! is_array($metric) || ($metric['state'] ?? null) !== 'available' || ! is_numeric($metric['value'] ?? null)) {
            return null;
        }

        return (float) $metric['value'];
    }

    /** @return array<string, mixed> */
    public function dashboard(string $range = '30d'): array
    {
        $report = $this->matomo->report($range);

        return [
            ...$this->base($report),
            'metrics' => [
                'visits' => $this->summaryMetric($report, 'nb_visits'),
                'visitors' => $this->summaryMetric($report, 'nb_uniq_visitors', unsupportedWhenMissing: true),
                'actions' => $this->summaryMetric($report, 'nb_actions'),
                'actions_per_visit' => $this->summaryMetric($report, 'nb_actions_per_visit'),
                'duration' => $this->summaryMetric($report, 'avg_time_on_site'),
                'bounce_rate' => $this->summaryMetric($report, 'bounce_rate'),
            ],
            'comparison' => [
                'visits' => $this->comparisonMetric($report, 'nb_visits'),
                'actions' => $this->comparisonMetric($report, 'nb_actions'),
            ],
            'trend' => $this->dataset($report, 'series'),
            'content' => $this->dataset($report, 'content'),
        ];
    }

    /**
     * Canonical Gallery snippet. Pass the public category path (for example `/paintings`)
     * and the stable analytics keys of the artworks currently belonging to that Gallery.
     *
     * @param  list<string>  $artworkAnalyticsKeys
     * @return array<string, mixed>
     */
    public function gallery(string $publicPath, array $artworkAnalyticsKeys, string $range = '30d', ?int $sectionId = null): array
    {
        $report = $this->matomo->report($range);
        $keys = array_values(array_unique(array_filter(
            $artworkAnalyticsKeys,
            static fn (string $key): bool => trim($key) !== '',
        )));
        $attention = $this->artworkDataset($report, $keys);
        $rows = $attention['rows'];

        $interactions = null;
        if ($attention['state'] !== 'unavailable') {
            $interactions = array_sum(array_map(
                static fn (array $row): int => array_sum([
                    (int) ($row['viewer_opens'] ?? 0),
                    (int) ($row['zooms'] ?? 0),
                    (int) ($row['navigation'] ?? 0),
                    (int) ($row['attention_events'] ?? 0),
                ]),
                $rows,
            ));
        }

        return [
            ...$this->base($report),
            'page' => $this->pageMetrics($report, $publicPath),
            'artworks' => $attention,
            'gallery_views' => $sectionId === null ? $this->unavailableMetric() : $this->namedEventMetric($report, 'gallery_view', ['gallery:'.$sectionId]),
            'hero_navigation' => $sectionId === null ? $this->unavailableMetric() : $this->namedEventMetric($report, 'gallery_hero_navigation', ['gallery:'.$sectionId]),
            'artwork_interactions' => $interactions === null
                ? $this->unavailableMetric()
                : $this->availableMetric((float) $interactions),
            'trend' => $this->artworkTrend($attention),
        ];
    }

    /**
     * Canonical Custom Page snippet. Page visits/views are path-scoped. Contact success
     * events currently come from the site-wide event dataset, so callers must not present
     * them as attributable to this page.
     *
     * @return array<string, mixed>
     */
    public function customPage(string $publicPath, string $range = '30d'): array
    {
        $report = $this->matomo->report($range);

        return [
            ...$this->base($report),
            'page' => $this->pageMetrics($report, $publicPath),
            'contact_messages' => $this->eventMetric($report, 'contact_submit_success'),
            'contact_messages_scope' => 'site-wide',
        ];
    }

    /**
     * Canonical Blog snippet. With a public post path it returns that post's Matomo page
     * metrics; without one it returns the ranked `/blog/…` content dataset.
     *
     * @return array<string, mixed>
     */
    public function blog(?string $publicPostPath = null, string $range = '30d', ?array $entryIds = null): array
    {
        $report = $this->matomo->report($range);

        return [
            ...$this->base($report),
            'post' => $publicPostPath === null ? null : $this->pageMetrics($report, $publicPostPath),
            'reads' => $entryIds === null ? $this->eventMetric($report, 'blog_view')
                : $this->namedEventMetric($report, 'blog_view', array_map(static fn (int $id): string => 'blog:'.$id, $entryIds)),
            'top_posts' => $this->contentDataset($report, '/blog/'),
        ];
    }

    /** @return array<string, mixed> */
    public function exhibitions(string $range = '30d', string $publicPath = '/exhibitions', ?array $entryIds = null): array
    {
        $report = $this->matomo->report($range);
        $keys = $entryIds === null ? null : array_map(static fn (int $id): string => 'exhibition:'.$id, $entryIds);
        $metric = fn (string $action): array => $keys === null
            ? $this->eventMetric($report, $action)
            : $this->namedEventMetric($report, $action, $keys);

        return [
            ...$this->base($report),
            'page' => $this->pageMetrics($report, $publicPath),
            'views' => $metric('exhibition_view'),
            'opens' => $metric('exhibition_open'),
            'external_clicks' => $metric('exhibition_external_click'),
            'directions_clicks' => $metric('exhibition_directions_click'),
        ];
    }

    /** @param array<string, mixed> $report
     * @return list<array<string, mixed>>
     */
    public function contentInteractions(array $report): array
    {
        if (! AnalyticsReportAvailability::fromReport($report)->isAvailable('content_events')) {
            return [];
        }

        $rows = [];
        $ids = ['gallery' => [], 'exhibition' => [], 'blog' => []];
        foreach ($report['content_events'] ?? [] as $row) {
            $key = $row['analytics_key'] ?? null;
            if (! is_string($key) || preg_match('/^(gallery|exhibition|blog):([1-9][0-9]*)$/D', $key, $matches) !== 1
                || ! is_string($row['action'] ?? null) || ! str_starts_with($row['action'], $matches[1].'_')) {
                continue;
            }

            $ids[$matches[1]][(int) $matches[2]] = (int) $matches[2];
            $rows[] = [...$row, 'kind' => $matches[1], 'id' => (int) $matches[2]];
        }

        $titles = [
            'gallery' => $ids['gallery'] === [] ? collect() : SiteSection::query()->whereKey(array_values($ids['gallery']))->pluck('title', 'id'),
            'exhibition' => $ids['exhibition'] === [] ? collect() : Exhibition::query()->whereKey(array_values($ids['exhibition']))->pluck('title', 'id'),
            'blog' => $ids['blog'] === [] ? collect() : BlogPost::query()->whereKey(array_values($ids['blog']))->pluck('title', 'id'),
        ];
        foreach ($rows as &$row) {
            $row['title'] = (string) ($titles[$row['kind']]->get($row['id']) ?? ucfirst($row['kind']).' #'.$row['id']);
        }
        unset($row);

        return $rows;
    }

    /** @param array<string, mixed> $report
     * @param  list<string>  $keys
     * @return array{state:string,value:float|null}
     */
    private function namedEventMetric(array $report, string $action, array $keys): array
    {
        if (! AnalyticsReportAvailability::fromReport($report)->isAvailable('content_events')) {
            return $this->unavailableMetric();
        }

        $allowed = array_fill_keys($keys, true);
        $count = 0.0;
        foreach ($report['content_events'] ?? [] as $row) {
            if (($row['action'] ?? null) !== $action || ! isset($allowed[$row['analytics_key'] ?? ''])) {
                continue;
            }
            if (! is_numeric($row['nb_events'] ?? null)) {
                return $this->unavailableMetric();
            }
            $count += (float) $row['nb_events'];
        }

        return $this->availableMetric($count);
    }

    /** @return array<string, mixed> */
    public function contact(string $range = '30d'): array
    {
        $report = $this->matomo->report($range);

        return [
            ...$this->base($report),
            'messages' => $this->eventMetric($report, 'contact_submit_success'),
            'email_clicks' => $this->eventMetric($report, 'email_click'),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function base(array $report): array
    {
        return [
            'status' => (string) ($report['status'] ?? 'unavailable'),
            'cache' => $report['cache'] ?? null,
            'message' => $report['message'] ?? null,
            'range' => $report['range'] ?? null,
            'generated_at' => $report['generated_at'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{state:string,value:float|null}
     */
    private function summaryMetric(array $report, string $metric, bool $unsupportedWhenMissing = false): array
    {
        if (! $this->humanReportAvailable($report)) {
            return $this->unavailableMetric();
        }

        $value = $report['metrics'][$metric] ?? null;
        if (! is_numeric($value)) {
            return $unsupportedWhenMissing ? $this->unsupportedMetric() : $this->unavailableMetric();
        }

        return $this->availableMetric((float) $value);
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{state:string,value:float|null}
     */
    private function comparisonMetric(array $report, string $metric): array
    {
        if (! $this->humanReportAvailable($report)) {
            return $this->unavailableMetric();
        }

        $value = $report['comparison'][$metric] ?? null;
        if (! is_numeric($value)) {
            return $this->unavailableMetric();
        }

        return $this->availableMetric((float) $value);
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{state:string,value:float|null}
     */
    private function eventMetric(array $report, string $action): array
    {
        if (! AnalyticsReportAvailability::fromReport($report)->isAvailable('events')) {
            return $this->unavailableMetric();
        }

        foreach ($report['events'] ?? [] as $row) {
            if (! is_array($row) || ($row['label'] ?? null) !== $action) {
                continue;
            }

            return is_numeric($row['nb_events'] ?? null)
                ? $this->availableMetric((float) $row['nb_events'])
                : $this->unavailableMetric();
        }

        return $this->availableMetric(0.0);
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{visits:array{state:string,value:float|null},views:array{state:string,value:float|null}}
     */
    private function pageMetrics(array $report, string $path): array
    {
        if (! AnalyticsReportAvailability::fromReport($report)->isAvailable('content')) {
            return ['visits' => $this->unavailableMetric(), 'views' => $this->unavailableMetric()];
        }

        $path = $this->normalizePath($path);
        foreach ($report['content'] ?? [] as $row) {
            if (! is_array($row) || ($row['label'] ?? null) !== $path) {
                continue;
            }

            return [
                'visits' => is_numeric($row['nb_visits'] ?? null)
                    ? $this->availableMetric((float) $row['nb_visits'])
                    : $this->unavailableMetric(),
                'views' => is_numeric($row['nb_hits'] ?? null)
                    ? $this->availableMetric((float) $row['nb_hits'])
                    : $this->unavailableMetric(),
            ];
        }

        // An archived action table can be truncated by Matomo; an
        // absent path is not a proven zero for that individual page.
        return ['visits' => $this->unavailableMetric(), 'views' => $this->unavailableMetric()];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{state:string,rows:array<int, mixed>}
     */
    private function dataset(array $report, string $name): array
    {
        if (! AnalyticsReportAvailability::fromReport($report)->isAvailable($name)) {
            return ['state' => 'unavailable', 'rows' => []];
        }

        $rows = array_values(array_filter($report[$name] ?? [], 'is_array'));

        return ['state' => $rows === [] ? 'empty' : 'available', 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{state:string,rows:array<int, array<string, mixed>>}
     */
    private function contentDataset(array $report, string $prefix): array
    {
        $dataset = $this->dataset($report, 'content');
        if ($dataset['state'] === 'unavailable') {
            return $dataset;
        }

        $rows = array_values(array_filter(
            $dataset['rows'],
            static fn (array $row): bool => is_string($row['label'] ?? null)
                && str_starts_with($row['label'], $prefix),
        ));

        return ['state' => $rows === [] ? 'empty' : 'available', 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  list<string>  $keys
     * @return array{state:string,rows:array<int, array<string, mixed>>}
     */
    private function artworkDataset(array $report, array $keys): array
    {
        if (! AnalyticsReportAvailability::fromReport($report)->isAvailable('artwork_events')) {
            return ['state' => 'unavailable', 'rows' => []];
        }

        if ($keys === []) {
            return ['state' => 'empty', 'rows' => []];
        }

        $allowed = array_fill_keys($keys, true);
        $events = array_values(array_filter(
            $report['artwork_events'] ?? [],
            static fn (mixed $row): bool => is_array($row)
                && is_string($row['analytics_key'] ?? null)
                && isset($allowed[$row['analytics_key']]),
        ));
        $series = array_values(array_filter(
            $report['artwork_event_series'] ?? [],
            static fn (mixed $row): bool => is_array($row)
                && is_string($row['analytics_key'] ?? null)
                && isset($allowed[$row['analytics_key']]),
        ));
        $rows = $this->artworkAttention->build($events, $series);

        return ['state' => $rows === [] ? 'empty' : 'available', 'rows' => $rows];
    }

    /**
     * @param  array{state:string,rows:array<int, array<string, mixed>>}  $artworks
     * @return array{state:string,rows:list<array{date:string,detail_views:int,viewer_opens:int,zooms:int,attention_seconds:float}>}
     */
    private function artworkTrend(array $artworks): array
    {
        if ($artworks['state'] === 'unavailable') {
            return ['state' => 'unavailable', 'rows' => []];
        }

        $days = [];
        foreach ($artworks['rows'] as $artwork) {
            foreach ($artwork['trend'] ?? [] as $day) {
                if (! is_array($day) || ! is_string($day['date'] ?? null)) {
                    continue;
                }

                $date = $day['date'];
                $days[$date] ??= [
                    'date' => $date,
                    'detail_views' => 0,
                    'viewer_opens' => 0,
                    'zooms' => 0,
                    'attention_seconds' => 0.0,
                ];
                $days[$date]['detail_views'] += (int) ($day['detail_views'] ?? 0);
                $days[$date]['viewer_opens'] += (int) ($day['viewer_opens'] ?? 0);
                $days[$date]['zooms'] += (int) ($day['zooms'] ?? 0);
                $days[$date]['attention_seconds'] += (float) ($day['attention_seconds'] ?? 0);
            }
        }

        ksort($days);
        $rows = array_values($days);

        return ['state' => $rows === [] ? 'empty' : 'available', 'rows' => $rows];
    }

    /** @param array<string, mixed> $report */
    private function humanReportAvailable(array $report): bool
    {
        return in_array($report['status'] ?? null, ['available', 'stale'], true);
    }

    private function normalizePath(string $path): string
    {
        $path = '/'.ltrim(trim($path), '/');
        $path = preg_replace('/[?#].*$/', '', $path) ?: '/';

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    /** @return array{state:'available',value:float} */
    private function availableMetric(float $value): array
    {
        return ['state' => 'available', 'value' => $value];
    }

    /** @return array{state:'unavailable',value:null} */
    private function unavailableMetric(): array
    {
        return ['state' => 'unavailable', 'value' => null];
    }

    /** @return array{state:'unsupported',value:null} */
    private function unsupportedMetric(): array
    {
        return ['state' => 'unsupported', 'value' => null];
    }
}
