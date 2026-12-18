<?php

namespace App\Filament\Pages;

use App\Domain\Analytics\AnalyticsReportAvailability;
use App\Domain\Analytics\ArtistReportingService;
use App\Domain\Analytics\ArtworkAttentionReport;
use App\Domain\Analytics\MatomoConfiguration;
use App\Domain\Analytics\MatomoReportingClient;
use App\Domain\Analytics\OperationalMetricsQuery;
use App\Domain\Content\RegionalFormats;
use App\Filament\Support\AdminIcon;
use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Livewire\Attributes\Session;
use UnitEnum;

final class Analytics extends Page
{
    protected static string|BackedEnum|null $navigationIcon = AdminIcon::Analytics;

    protected static string|UnitEnum|null $navigationGroup = 'Insights';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?string $title = 'Analytics';

    public function getTitle(): string
    {
        return __('Analytics');
    }

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.analytics';

    /** @var array<string, string> */
    private const DETAIL_REPORTS = [
        'content' => 'Content',
        'traffic' => 'Traffic',
        'geography' => 'Geography',
        'acquisition' => 'Acquisition',
        'behavior' => 'Behavior',
        'interactions' => 'Interactions',
        'artwork' => 'Artwork',
        'exposure' => 'Artwork exposure',
        'content_interactions' => 'Content interactions',
        'technology' => 'Technology',
    ];

    /** @var list<int> */
    private const DETAIL_PAGE_SIZES = [25, 50, 100];

    #[Session]
    public string $range = '30d';

    public string $search = '';

    #[Session]
    public string $detailReport = 'content';

    public int $detailPage = 1;

    #[Session]
    public int $detailPageSize = 25;

    /** @var array<string, mixed> */
    public array $matomo = [];

    /** @var array<int, array<string, mixed>> */
    public array $kpis = [];

    /** @var array<int, array<string, mixed>> */
    public array $artworkAttention = [];

    /** @var array<string, int|string|null> */
    public array $trafficClasses = [];

    public bool $eventCollectionEnabled = false;

    public int $reportRefreshAttempts = 0;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canAccessPanel(Filament::getCurrentPanel());
    }

    public function mount(): void
    {
        $this->range = in_array($this->range, MatomoReportingClient::PRESETS, true) ? $this->range : '30d';
        $this->detailReport = array_key_exists($this->detailReport, self::DETAIL_REPORTS) ? $this->detailReport : 'content';
        $this->detailPageSize = in_array($this->detailPageSize, self::DETAIL_PAGE_SIZES, true) ? $this->detailPageSize : 25;
        $this->loadRange();
    }

    public function setRange(string $range): void
    {
        if (! in_array($range, MatomoReportingClient::PRESETS, true)) {
            return;
        }

        $this->range = $range;
        $this->detailPage = 1;
        $this->reportRefreshAttempts = 0;
        $this->loadRange();
    }

    public function refreshPendingReport(): void
    {
        if (($this->matomo['status'] ?? null) !== 'loading' || $this->reportRefreshAttempts >= 5) {
            return;
        }

        $this->reportRefreshAttempts++;
        $this->loadRange();
    }

    public function setDetailReport(string $report): void
    {
        if (! array_key_exists($report, self::DETAIL_REPORTS)) {
            return;
        }

        $this->detailReport = $report;
        $this->search = '';
        $this->detailPage = 1;
    }

    public function updatedDetailReport(string $report): void
    {
        if (! array_key_exists($report, self::DETAIL_REPORTS)) {
            $this->detailReport = 'content';
        }

        $this->search = '';
        $this->detailPage = 1;
    }

    public function updatedSearch(): void
    {
        $this->detailPage = 1;
    }

    public function updatedDetailPageSize(int $size): void
    {
        if (! in_array($size, self::DETAIL_PAGE_SIZES, true)) {
            $this->detailPageSize = 25;
        }

        $this->detailPage = 1;
    }

    public function previousDetailPage(): void
    {
        $this->detailPage = max(1, $this->detailPage - 1);
    }

    public function nextDetailPage(): void
    {
        $pages = (int) $this->detailTable()['pages'];
        $this->detailPage = min(max(1, $pages), $this->detailPage + 1);
    }

    /** @return array<string, string> */
    public function detailReportOptions(): array
    {
        return self::DETAIL_REPORTS;
    }

    /**
     * The visible detail table uses twelve half-unit tracks, equivalent to the
     * shared six-unit admin alignment grid. Repeated traffic metrics stay on a
     * stable right edge while task-specific identity may consume more space.
     *
     * @return array{
     *     columns:list<array{index:int,span:int,numeric:bool}>,
     *     meta_index:int|null
     * }
     */
    public function detailTableLayout(): array
    {
        return match ($this->detailReport) {
            'traffic' => [
                'columns' => [
                    ['index' => 0, 'span' => 6, 'numeric' => false],
                    ['index' => 1, 'span' => 2, 'numeric' => false],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                    ['index' => 3, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => null,
            ],
            'geography' => [
                'columns' => [
                    ['index' => 0, 'span' => 3, 'numeric' => false],
                    ['index' => 3, 'span' => 1, 'numeric' => true],
                    ['index' => 4, 'span' => 2, 'numeric' => true],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                    ['index' => 1, 'span' => 2, 'numeric' => true],
                    ['index' => 5, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => 6,
            ],
            'acquisition' => [
                'columns' => [
                    ['index' => 1, 'span' => 6, 'numeric' => false],
                    ['index' => 4, 'span' => 2, 'numeric' => true],
                    ['index' => 3, 'span' => 2, 'numeric' => true],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => 0,
            ],
            'behavior' => [
                'columns' => [
                    ['index' => 1, 'span' => 6, 'numeric' => false],
                    ['index' => 4, 'span' => 2, 'numeric' => true],
                    ['index' => 3, 'span' => 2, 'numeric' => true],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => 0,
            ],
            'interactions' => [
                'columns' => [
                    ['index' => 0, 'span' => 6, 'numeric' => false],
                    ['index' => 1, 'span' => 2, 'numeric' => true],
                    ['index' => 3, 'span' => 2, 'numeric' => true],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => null,
            ],
            'content_interactions' => [
                'columns' => [
                    ['index' => 0, 'span' => 5, 'numeric' => false],
                    ['index' => 1, 'span' => 3, 'numeric' => false],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                    ['index' => 3, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => null,
            ],
            'exposure' => [
                'columns' => [
                    ['index' => 0, 'span' => 4, 'numeric' => false],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                    ['index' => 3, 'span' => 2, 'numeric' => true],
                    ['index' => 4, 'span' => 2, 'numeric' => true],
                    ['index' => 5, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => 1,
            ],
            'artwork' => [
                'columns' => [
                    ['index' => 0, 'span' => 4, 'numeric' => false],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                    ['index' => 3, 'span' => 1, 'numeric' => true],
                    ['index' => 4, 'span' => 1, 'numeric' => true],
                    ['index' => 5, 'span' => 2, 'numeric' => true],
                    ['index' => 6, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => 1,
            ],
            'technology' => [
                'columns' => [
                    ['index' => 1, 'span' => 6, 'numeric' => false],
                    ['index' => 4, 'span' => 2, 'numeric' => true],
                    ['index' => 3, 'span' => 2, 'numeric' => true],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => 0,
            ],
            default => [
                'columns' => [
                    ['index' => 0, 'span' => 2, 'numeric' => false],
                    ['index' => 3, 'span' => 3, 'numeric' => true],
                    ['index' => 4, 'span' => 3, 'numeric' => true],
                    ['index' => 1, 'span' => 2, 'numeric' => true],
                    ['index' => 2, 'span' => 2, 'numeric' => true],
                ],
                'meta_index' => null,
            ],
        };
    }

    /**
     * @return array{
     *     columns:list<string>,
     *     rows:list<list<string>>,
     *     state:string,
     *     message:string|null,
     *     partial:string|null,
     *     total:int,
     *     page:int,
     *     pages:int,
     *     start:int,
     *     end:int
     * }
     */
    public function detailTable(): array
    {
        $definition = $this->detailDefinition($this->detailReport);

        if ($definition['state'] === 'unavailable') {
            return [
                ...$definition,
                'total' => 0,
                'page' => 1,
                'pages' => 1,
                'start' => 0,
                'end' => 0,
            ];
        }

        $rows = $definition['rows'];
        $search = mb_strtolower(trim($this->search));
        if ($search !== '') {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => str_contains(
                    mb_strtolower(implode(' ', array_map(static fn (mixed $value): string => (string) $value, $row))),
                    $search,
                ),
            ));
        }

        $total = count($rows);
        $pageSize = in_array($this->detailPageSize, self::DETAIL_PAGE_SIZES, true)
            ? $this->detailPageSize
            : 25;
        $pages = max(1, (int) ceil($total / $pageSize));
        $page = min(max(1, $this->detailPage), $pages);
        $start = $total === 0 ? 0 : (($page - 1) * $pageSize) + 1;
        $end = $total === 0 ? 0 : min($total, $page * $pageSize);
        $pageRows = array_slice($rows, ($page - 1) * $pageSize, $pageSize);

        $message = $definition['message'];
        if ($total === 0 && $search !== '') {
            $message = 'No rows match this search.';
        } elseif ($total === 0 && $message === null) {
            $message = 'No detail rows in this period.';
        }

        return [
            ...$definition,
            'rows' => $pageRows,
            'state' => $total === 0 ? 'empty' : 'available',
            'message' => $message,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'start' => $start,
            'end' => $end,
        ];
    }

    private function loadRange(): void
    {
        $client = app(MatomoReportingClient::class);
        $dates = $client->range($this->range, 'UTC');
        $this->trafficClasses = app(OperationalMetricsQuery::class)->publicDocumentTraffic($dates['start'], $dates['end']);
        $this->eventCollectionEnabled = app(MatomoConfiguration::class)->browserTracking() !== null;
        $this->matomo = $client->report($this->range);
        $this->kpis = $this->buildKpis($this->matomo);
        $this->artworkAttention = app(ArtworkAttentionReport::class)->build(
            $this->matomo['artwork_events'] ?? [],
            $this->matomo['artwork_event_series'] ?? [],
        );

    }

    /**
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function detailDefinition(string $report): array
    {
        $report = array_key_exists($report, self::DETAIL_REPORTS) ? $report : 'content';
        $columns = $this->detailColumns($report);

        // These application-local request counts do not depend on Matomo.
        if ($report === 'traffic') {
            return $this->trafficDetail($columns);
        }

        $status = $this->matomo['status'] ?? null;

        if (! in_array($status, ['available', 'stale'], true)) {
            return $this->unavailableDetail(
                $columns,
                match ($status) {
                    'disabled' => 'No reporting data for this environment.',
                    'loading' => $this->reportRefreshAttempts < 5
                        ? 'Loading report'
                        : 'Report unavailable. Change the range to retry.',
                    default => 'Reporting data is currently unavailable.',
                },
            );
        }

        return match ($report) {
            'geography' => $this->geographyDetail($columns),
            'acquisition' => $this->acquisitionDetail($columns),
            'behavior' => $this->behaviorDetail($columns),
            'interactions' => $this->interactionDetail($columns),
            'artwork' => $this->artworkDetail($columns),
            'exposure' => $this->artworkExposureDetail($columns),
            'content_interactions' => $this->contentInteractionDetail($columns),
            'technology' => $this->technologyDetail($columns),
            default => $this->contentDetail($columns),
        };
    }

    /** @return list<string> */
    private function detailColumns(string $report): array
    {
        return match ($report) {
            'traffic' => ['Request type', 'Recorded since', 'Share', 'Requests'],
            'geography' => ['Country', 'Visits', 'Share', 'Rank', 'Tracked actions', 'Average time', 'Visits comparison', 'Visits comparison detail'],
            'acquisition' => ['Type', 'Source', 'Visits', 'Estimated visitors', 'Tracked actions'],
            'behavior' => ['Dimension', 'Behavior', 'Visits', 'Estimated visitors', 'Share'],
            'interactions' => ['Event', 'Events', 'Visits', 'Estimated visitors'],
            'artwork' => ['Artwork', 'Gallery', 'Detail views', 'Opens', 'Zooms', 'Active time', 'Average active'],
            'exposure' => ['Artwork', 'Gallery', 'Impressions', 'Visible time', 'Average interval', 'Viewer time'],
            'content_interactions' => ['Content', 'Event', 'Events', 'Visits'],
            'technology' => ['Type', 'Item', 'Visits', 'Estimated visitors', 'Bounce rate'],
            default => ['Content', 'Views', 'Visits', 'Bounce rate', 'Average time'],
        };
    }

    /**
     * @param  list<string>  $columns
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function trafficDetail(array $columns): array
    {
        $firstRecorded = $this->trafficClasses['first_recorded'] ?? null;
        if ($firstRecorded === null) {
            return $this->unavailableDetail($columns, 'No classified requests recorded in this period.');
        }

        $classes = [
            'visitor_candidate' => 'Visitor candidates',
            'bot' => 'Recognized bots',
            'excluded' => 'Excluded browser requests',
        ];
        $total = array_sum(array_map(
            fn (string $kind): int => (int) ($this->trafficClasses[$kind] ?? 0),
            array_keys($classes),
        ));
        $rows = [];
        foreach ($classes as $kind => $label) {
            $count = (int) ($this->trafficClasses[$kind] ?? 0);
            $rows[] = [
                __($label),
                (string) $firstRecorded,
                $total > 0 ? RegionalFormats::adminNumber($count / $total * 100, 1).'%' : '—',
                $this->formatNullableInteger($count),
            ];
        }

        return $this->availableDetail($columns, $rows, partial: 'Request counts by UTC calendar day.');
    }

    /**
     * @param  list<string>  $columns
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function contentDetail(array $columns): array
    {
        $availability = AnalyticsReportAvailability::fromReport($this->matomo);
        if (! $availability->isAvailable('content')) {
            return $this->unavailableDetail($columns, 'Content report is unavailable.');
        }

        $rows = [];
        foreach ($this->matomo['content'] ?? [] as $row) {
            if (! is_array($row) || ! is_string($row['label'] ?? null)) {
                continue;
            }

            $rows[] = [
                $row['label'],
                $this->formatNullableInteger($row['nb_hits'] ?? null),
                $this->formatNullableInteger($row['nb_visits'] ?? null),
                $this->formatNullablePercentage($row['bounce_rate'] ?? null),
                $this->formatNullableDuration($row['avg_time_on_page'] ?? null),
            ];
        }

        return $this->availableDetail($columns, $rows, 'No content activity in this period.');
    }

    /**
     * @param  list<string>  $columns
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function geographyDetail(array $columns): array
    {
        $availability = AnalyticsReportAvailability::fromReport($this->matomo);
        if (! $availability->isAvailable('countries')) {
            return $this->unavailableDetail($columns, 'Country-level visit report is unavailable.');
        }

        $countryRows = array_values(array_filter(
            $this->matomo['countries'] ?? [],
            static fn (mixed $row): bool => is_array($row) && is_string($row['label'] ?? null),
        ));
        usort($countryRows, static function (array $a, array $b): int {
            $aVisits = is_numeric($a['nb_visits'] ?? null) ? (float) $a['nb_visits'] : -1.0;
            $bVisits = is_numeric($b['nb_visits'] ?? null) ? (float) $b['nb_visits'] : -1.0;

            return $bVisits <=> $aVisits;
        });

        $totalVisits = is_numeric($this->matomo['metrics']['nb_visits'] ?? null)
            ? (float) $this->matomo['metrics']['nb_visits']
            : null;
        $previousByCode = [];
        if ($availability->isAvailable('previous_countries')) {
            foreach ($this->matomo['previous_countries'] ?? [] as $previousRow) {
                if (is_string($previousRow['code'] ?? null) && is_numeric($previousRow['nb_visits'] ?? null)) {
                    $previousByCode[strtolower($previousRow['code'])] = (float) $previousRow['nb_visits'];
                }
            }
        }

        $rank = 0;
        $rows = [];
        foreach ($countryRows as $row) {
            $visits = is_numeric($row['nb_visits'] ?? null) ? (float) $row['nb_visits'] : null;
            $rankLabel = '—';
            if ($visits !== null) {
                $rank++;
                $rankLabel = RegionalFormats::adminNumber($rank);
            }

            $share = null;
            if ($visits !== null && $totalVisits !== null) {
                $share = $totalVisits > 0 ? ($visits / $totalVisits) * 100 : 0.0;
            }

            $code = is_string($row['code'] ?? null) ? strtolower($row['code']) : null;
            $previous = $code === null ? null : ($previousByCode[$code] ?? null);
            $change = $previous !== null && $visits !== null ? (int) round($visits - $previous) : null;

            $previousLabel = $this->formatNullableInteger($previous);
            $changeLabel = $change === null ? null : ($change > 0 ? '+' : '').RegionalFormats::adminNumber($change);
            $comparison = $previous === null ? '' : $previousLabel.($changeLabel === null ? '' : ' ('.$changeLabel.')');
            $comparisonDetail = $previous === null ? '' : __('Previous period visits: :visits', ['visits' => $previousLabel]);
            if ($changeLabel !== null) {
                $comparisonDetail .= ', '.__('Visit change: :change', ['change' => $changeLabel]);
            }

            $rows[] = [
                (string) $row['label'],
                $this->formatNullableInteger($visits),
                $this->formatNullablePercentage($share),
                $rankLabel,
                $this->formatNullableInteger($row['nb_actions'] ?? null),
                $this->formatNullableDuration($row['avg_time_on_site'] ?? null),
                $comparison,
                $comparisonDetail,
            ];
        }

        return $this->availableDetail($columns, $rows, 'No country-level visits in this period.');
    }

    /**
     * @param  list<string>  $columns
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function acquisitionDetail(array $columns): array
    {
        $availability = AnalyticsReportAvailability::fromReport($this->matomo);
        $groups = [
            'referrer_websites' => 'Website',
            'socials' => 'Social network',
            'search_engines' => 'Search engine',
            'ai_assistants' => 'AI assistant',
            'campaigns' => 'Campaign',
        ];
        $availableGroups = 0;
        $unavailableGroups = 0;
        $rows = [];

        foreach ($groups as $report => $label) {
            if (! $availability->isAvailable($report)) {
                $unavailableGroups++;

                continue;
            }

            $availableGroups++;
            foreach ($this->matomo[$report] ?? [] as $row) {
                if (! is_array($row) || ! is_string($row['label'] ?? null)) {
                    continue;
                }

                $rows[] = [
                    $label,
                    $row['label'],
                    $this->formatNullableInteger($row['nb_visits'] ?? null),
                    $this->formatNullableInteger($row['nb_uniq_visitors'] ?? null),
                    $this->formatNullableInteger($row['nb_actions'] ?? null),
                ];
            }
        }

        if ($availableGroups === 0) {
            return $this->unavailableDetail($columns, 'Acquisition reports are unavailable.');
        }

        return $this->availableDetail(
            $columns,
            $rows,
            'Referrers are not collected in server logs.',
            $unavailableGroups > 0 ? 'Some reports are unavailable. Server logs omit referrers.' : 'Historical referral data only; server logs omit referrers.',
        );
    }

    /**
     * @param  list<string>  $columns
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function behaviorDetail(array $columns): array
    {
        $availability = AnalyticsReportAvailability::fromReport($this->matomo);
        $groups = [
            'visit_duration' => 'Visit duration',
            'pages_per_visit' => 'Pages per visit',
            'local_time' => 'Local time',
            'day_of_week' => 'Day of week',
        ];
        $totalVisits = is_numeric($this->matomo['metrics']['nb_visits'] ?? null)
            ? (float) $this->matomo['metrics']['nb_visits']
            : null;
        $availableGroups = 0;
        $unavailableGroups = 0;
        $rows = [];

        if ($availability->isAvailable('returning')) {
            $availableGroups++;
            $returningVisits = is_numeric($this->matomo['returning']['nb_visits_returning'] ?? null)
                ? max(0.0, (float) $this->matomo['returning']['nb_visits_returning'])
                : null;

            if ($returningVisits !== null && $totalVisits !== null) {
                $newVisits = max(0.0, $totalVisits - $returningVisits);
                foreach ([
                    'New visits' => $newVisits,
                    'Returning visits' => $returningVisits,
                ] as $label => $visits) {
                    $rows[] = [
                        'Visit type',
                        $label,
                        $this->formatNullableInteger($visits),
                        '—',
                        $this->formatNullablePercentage($totalVisits > 0 ? ($visits / $totalVisits) * 100 : 0.0),
                    ];
                }
            }
        } else {
            $unavailableGroups++;
        }

        foreach ($groups as $report => $dimension) {
            if (! $availability->isAvailable($report)) {
                $unavailableGroups++;

                continue;
            }

            $availableGroups++;
            foreach ($this->matomo[$report] ?? [] as $row) {
                if (! is_array($row) || ! is_string($row['label'] ?? null)) {
                    continue;
                }

                $visits = is_numeric($row['nb_visits'] ?? null) ? (float) $row['nb_visits'] : null;
                $share = $visits !== null && $totalVisits !== null
                    ? ($totalVisits > 0 ? ($visits / $totalVisits) * 100 : 0.0)
                    : null;

                $rows[] = [
                    $dimension,
                    $this->behaviorValueLabel($report, $row['label']),
                    $this->formatNullableInteger($visits),
                    $this->formatNullableInteger($row['nb_uniq_visitors'] ?? null),
                    $this->formatNullablePercentage($share),
                ];
            }
        }

        if ($availableGroups === 0) {
            return $this->unavailableDetail($columns, 'Behavior reports are unavailable.');
        }

        return $this->availableDetail(
            $columns,
            $rows,
            'No behavior distribution in this period.',
            $unavailableGroups > 0 ? 'Some reports are unavailable. Visitor recognition is estimated.' : 'Visitor recognition is estimated from server logs.',
        );
    }

    /**
     * @param  list<string>  $columns
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function interactionDetail(array $columns): array
    {
        $availability = AnalyticsReportAvailability::fromReport($this->matomo);
        if (! $availability->isAvailable('events')) {
            return $this->unavailableDetail($columns, $this->eventReportMessage('Interaction event report is unavailable.'));
        }

        $rows = [];
        foreach ($this->matomo['events'] ?? [] as $row) {
            if (! is_array($row) || ! is_string($row['label'] ?? null)) {
                continue;
            }

            $rows[] = [
                $this->humanizeLabel($row['label']),
                $this->formatNullableInteger($row['nb_events'] ?? null),
                $this->formatNullableInteger($row['nb_visits'] ?? null),
                $this->formatNullableInteger($row['nb_uniq_visitors'] ?? null),
            ];
        }

        return $this->availableDetail($columns, $rows, $this->eventReportMessage('No tracked interactions in this period.'));
    }

    /**
     * @param  list<string>  $columns
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function artworkExposureDetail(array $columns): array
    {
        if (! AnalyticsReportAvailability::fromReport($this->matomo)->isAvailable('artwork_events')) {
            return $this->unavailableDetail($columns, $this->eventReportMessage('Artwork exposure report is unavailable.'));
        }

        $rows = [];
        foreach ($this->artworkAttention as $row) {
            $rows[] = [
                (string) ($row['title'] ?? 'Untitled'),
                (string) ($row['category'] ?? 'No Gallery'),
                $this->formatNullableInteger($row['impressions'] ?? null),
                (string) ($row['visible_label'] ?? '—'),
                (string) ($row['average_visible_label'] ?? '—'),
                (string) ($row['attention_label'] ?? '—'),
            ];
        }

        return $this->availableDetail($columns, $rows, $this->eventReportMessage('No measured artwork exposure in this period.'));
    }

    /** @param list<string> $columns */
    private function contentInteractionDetail(array $columns): array
    {
        if (! AnalyticsReportAvailability::fromReport($this->matomo)->isAvailable('content_events')) {
            return $this->unavailableDetail($columns, $this->eventReportMessage('Named content interaction report is unavailable.'));
        }

        $rows = [];
        foreach (app(ArtistReportingService::class)->contentInteractions($this->matomo) as $row) {
            $rows[] = [
                $row['title'],
                $this->humanizeLabel($row['action']),
                $this->formatNullableInteger($row['nb_events'] ?? null),
                $this->formatNullableInteger($row['nb_visits'] ?? null),
            ];
        }

        return $this->availableDetail($columns, $rows, $this->eventReportMessage('No measured gallery, exhibition or blog interactions in this period.'));
    }

    /** @param list<string> $columns */
    private function artworkDetail(array $columns): array
    {
        $availability = AnalyticsReportAvailability::fromReport($this->matomo);
        if (! $availability->isAvailable('artwork_events')) {
            return $this->unavailableDetail($columns, $this->eventReportMessage('Per-artwork interaction report is unavailable.'));
        }

        $rows = [];
        foreach ($this->artworkAttention as $row) {
            $rows[] = [
                (string) ($row['title'] ?? 'Untitled'),
                (string) ($row['category'] ?? 'No Gallery'),
                $this->formatNullableInteger($row['detail_views'] ?? null),
                $this->formatNullableInteger($row['viewer_opens'] ?? null),
                $this->formatNullableInteger($row['zooms'] ?? null),
                (string) ($row['attention_label'] ?? '—'),
                (string) ($row['average_attention_label'] ?? '—'),
            ];
        }

        return $this->availableDetail(
            $columns,
            $rows,
            $this->eventReportMessage('No stable per-artwork interaction data is available for this period yet.'),
        );
    }

    /**
     * @param  list<string>  $columns
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function technologyDetail(array $columns): array
    {
        $availability = AnalyticsReportAvailability::fromReport($this->matomo);
        $groups = [
            'devices' => 'Device',
            'browsers' => 'Browser',
            'operating_systems' => 'Operating system',
        ];
        $availableGroups = 0;
        $unavailableGroups = 0;
        $rows = [];

        foreach ($groups as $report => $label) {
            if (! $availability->isAvailable($report)) {
                $unavailableGroups++;

                continue;
            }

            $availableGroups++;
            foreach ($this->matomo[$report] ?? [] as $row) {
                if (! is_array($row) || ! is_string($row['label'] ?? null)) {
                    continue;
                }

                $rows[] = [
                    $label,
                    $row['label'],
                    $this->formatNullableInteger($row['nb_visits'] ?? null),
                    $this->formatNullableInteger($row['nb_uniq_visitors'] ?? null),
                    $this->formatNullablePercentage($row['bounce_rate'] ?? null),
                ];
            }
        }

        if ($availableGroups === 0) {
            return $this->unavailableDetail($columns, 'Technology reports are unavailable.');
        }

        return $this->availableDetail(
            $columns,
            $rows,
            'No technology distribution in this period.',
            $unavailableGroups > 0 ? 'Some technology reports are unavailable.' : null,
        );
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string|null,partial:string|null}
     */
    private function availableDetail(array $columns, array $rows, ?string $emptyMessage = null, ?string $partial = null): array
    {
        return [
            'columns' => $columns,
            'rows' => $rows,
            'state' => $rows === [] ? 'empty' : 'available',
            'message' => $rows === [] ? $emptyMessage : null,
            'partial' => $partial,
        ];
    }

    private function eventReportMessage(string $message): string
    {
        return $this->eventCollectionEnabled ? $message : 'Browser interaction collection is disabled.';
    }

    /**
     * @param  list<string>  $columns
     * @return array{columns:list<string>,rows:list<list<string>>,state:string,message:string,partial:null}
     */
    private function unavailableDetail(array $columns, string $message): array
    {
        return [
            'columns' => $columns,
            'rows' => [],
            'state' => 'unavailable',
            'message' => $message,
            'partial' => null,
        ];
    }

    /** @param array<string, mixed> $report
     * @return array<int, array<string, mixed>>
     */
    private function buildKpis(array $report): array
    {
        $definitions = [
            'nb_visits' => 'Visits',
            'nb_uniq_visitors' => 'Estimated visitors',
            'nb_actions' => 'Tracked actions',
            'nb_actions_per_visit' => 'Actions / visit',
            'avg_time_on_site' => 'Average visit',
            'bounce_rate' => 'Bounce rate',
        ];

        $status = $report['status'] ?? null;
        $available = in_array($status, ['available', 'stale'], true);
        $metrics = $report['metrics'] ?? [];
        $comparison = $report['comparison'] ?? [];
        $kpis = [];

        foreach ($definitions as $key => $label) {
            if (! $available) {
                $kpis[] = [
                    'key' => $key,
                    'label' => $label,
                    'value' => '—',
                    'comparison' => match ($status) {
                        'loading' => $this->reportRefreshAttempts < 5 ? 'Loading report' : 'Report unavailable',
                        'disabled' => 'Reporting disabled',
                        default => 'Report unavailable',
                    },
                    'delta' => null,
                ];

                continue;
            }

            $rawValue = $metrics[$key] ?? null;
            $delta = $comparison[$key] ?? null;
            if ($rawValue === null) {
                $kpis[] = [
                    'key' => $key,
                    'label' => $label,
                    'value' => '—',
                    'comparison' => $key === 'nb_uniq_visitors'
                        ? 'Range not processed'
                        : 'Metric unavailable',
                    'delta' => null,
                ];

                continue;
            }

            $value = (float) $rawValue;
            $kpis[] = [
                'key' => $key,
                'label' => $label,
                'value' => $this->formatMetric($key, $value),
                'comparison' => $delta === null
                    ? 'No prior comparison'
                    : sprintf('%+.1f%% vs prior period', (float) $delta),
                'delta' => $delta,
            ];
        }

        return $kpis;
    }

    private function formatMetric(string $key, float $value): string
    {
        return match ($key) {
            'nb_visits', 'nb_uniq_visitors', 'nb_actions' => RegionalFormats::adminNumber((int) round($value)),
            'nb_actions_per_visit' => RegionalFormats::adminNumber($value, 1),
            'avg_time_on_site' => $this->formatDuration((int) round($value)),
            'bounce_rate' => RegionalFormats::adminNumber($value, 1).'%',
            default => (string) $value,
        };
    }

    private function formatNullableInteger(mixed $value): string
    {
        return is_numeric($value) ? RegionalFormats::adminNumber((int) round((float) $value)) : '—';
    }

    private function formatNullablePercentage(mixed $value): string
    {
        return is_numeric($value) ? RegionalFormats::adminNumber((float) $value, 1).'%' : '—';
    }

    private function formatNullableDuration(mixed $value): string
    {
        return is_numeric($value) ? $this->formatDuration((int) round((float) $value)) : '—';
    }

    private function behaviorValueLabel(string $report, string $label): string
    {
        $label = trim($label);
        if ($label === '') {
            return '—';
        }

        if ($report === 'local_time' && ctype_digit($label)) {
            $hour = (int) $label;
            if ($hour >= 0 && $hour <= 23) {
                return sprintf('%02d:00–%02d:59', $hour, $hour);
            }
        }

        if ($report === 'pages_per_visit' && ctype_digit($label)) {
            return $label.' '.((int) $label === 1 ? 'page' : 'pages');
        }

        if ($report === 'day_of_week' && ctype_digit($label)) {
            $days = [
                1 => 'Monday',
                2 => 'Tuesday',
                3 => 'Wednesday',
                4 => 'Thursday',
                5 => 'Friday',
                6 => 'Saturday',
                7 => 'Sunday',
            ];

            return $days[(int) $label] ?? $label;
        }

        return $label;
    }

    private function humanizeLabel(string $label): string
    {
        return ucwords(str_replace(['_', '-'], ' ', trim($label)));
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }

        $minutes = intdiv($seconds, 60);
        $remaining = $seconds % 60;

        return $minutes.'m '.str_pad((string) $remaining, 2, '0', STR_PAD_LEFT).'s';
    }
}
