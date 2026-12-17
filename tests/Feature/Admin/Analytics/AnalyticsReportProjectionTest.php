<?php

use App\Domain\Analytics\MatomoReportingClient;
use App\Filament\Pages\Analytics;
use App\Http\Middleware\DeferMatomoReporting;
use App\Jobs\RefreshMatomoReporting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('projects disabled empty and missing analytics values without inventing zeroes', function (): void {
    $analytics = new Analytics;
    $analytics->matomo = [
        'status' => 'disabled',
        'metrics' => [],
    ];

    expect($analytics->detailTable())
        ->toMatchArray([
            'state' => 'unavailable',
            'rows' => [],
            'message' => 'No reporting data for this environment.',
        ]);

    $analytics->detailReport = 'geography';
    $analytics->matomo = [
        'status' => 'available',
        'metrics' => ['nb_visits' => 0],
        'report_availability' => ['countries' => true],
        'countries' => [],
        'warnings' => [],
    ];

    expect($analytics->detailTable())
        ->toMatchArray([
            'state' => 'empty',
            'rows' => [],
            'message' => 'No country-level visits in this period.',
        ]);

    $analytics->detailReport = 'content';
    $analytics->matomo = [
        'status' => 'available',
        'metrics' => ['nb_visits' => 1],
        'report_availability' => ['content' => true],
        'content' => [[
            'label' => '/gallery',
            'nb_hits' => null,
            'nb_visits' => 1,
            'bounce_rate' => null,
            'avg_time_on_page' => null,
        ]],
        'warnings' => [],
    ];

    expect($analytics->detailTable()['rows'][0])
        ->toBe(['/gallery', '—', '1', '—', '—']);

    // The presence of an empty or stale payload is not proof of availability.
    $analytics->matomo['report_availability']['content'] = false;
    expect($analytics->detailTable())->toMatchArray([
        'state' => 'unavailable', 'rows' => [], 'total' => 0,
    ]);
});

it('projects classified requests independently of Matomo and searches the existing report table', function (): void {
    $analytics = new Analytics;
    $analytics->detailReport = 'traffic';
    $analytics->matomo = ['status' => 'unavailable'];

    expect($analytics->detailTable())->toMatchArray([
        'state' => 'unavailable',
        'rows' => [],
    ]);

    $analytics->trafficClasses = [
        'visitor_candidate' => 4,
        'bot' => 0,
        'excluded' => 2,
        'first_recorded' => '2026-12-15',
    ];

    expect($analytics->detailReportOptions())->toHaveKey('traffic', 'Traffic')
        ->and($analytics->detailTable()['rows'])->toHaveCount(3)
        ->and($analytics->detailTable()['rows'][0][3])->toBe('4')
        ->and($analytics->detailTable()['rows'][1][3])->toBe('0');

    $analytics->search = 'Excluded';
    expect($analytics->detailTable()['rows'])->toHaveCount(1)
        ->and($analytics->detailTable()['rows'][0][3])->toBe('2')
        ->and(array_sum(array_column($analytics->detailTableLayout()['columns'], 'span')))->toBe(12);
});

it('keeps historical interactions reportable even when collection is disabled', function (): void {
    $analytics = new Analytics;
    $analytics->detailReport = 'interactions';
    $analytics->eventCollectionEnabled = false;
    $analytics->matomo = [
        'status' => 'available',
        'report_availability' => ['events' => true],
        'events' => [['label' => 'artwork_open', 'nb_events' => 3]],
    ];

    expect($analytics->detailTable()['state'])->toBe('available')
        ->and($analytics->detailTable()['rows'][0][1])->toBe('3');

    $analytics->matomo['events'] = [];
    expect($analytics->detailTable())->toMatchArray([
        'state' => 'empty',
        'message' => 'Browser interaction collection is disabled.',
    ]);
});

it('searches only the active report and resets search when the report view changes', function (): void {
    $analytics = new Analytics;
    $analytics->matomo = [
        'status' => 'available',
        'metrics' => ['nb_visits' => 3],
        'report_availability' => ['content' => true],
        'content' => [
            ['label' => '/gallery/blue', 'nb_hits' => 2, 'nb_visits' => 2],
            ['label' => '/journal/red', 'nb_hits' => 1, 'nb_visits' => 1],
        ],
        'warnings' => [],
    ];
    $analytics->search = 'blue';

    expect($analytics->detailTable()['total'])->toBe(1);

    $analytics->setDetailReport('geography');

    expect($analytics->search)->toBe('')
        ->and($analytics->detailPage)->toBe(1)
        ->and($analytics->detailReport)->toBe('geography');
});

it('projects behavior from reports already present in the Matomo bulk payload', function (): void {
    $this->actingAs(User::factory()->admin()->create(['admin_number_format' => 'en-US']), 'web');
    $analytics = new Analytics;
    $analytics->detailReport = 'behavior';
    $analytics->matomo = [
        'status' => 'available',
        'metrics' => ['nb_visits' => 10],
        'report_availability' => array_fill_keys(['returning', 'visit_duration', 'pages_per_visit', 'local_time', 'day_of_week'], true),
        'returning' => ['nb_visits_returning' => 4],
        'visit_duration' => [[
            'label' => '0-10s',
            'nb_visits' => 6,
            'nb_uniq_visitors' => 5,
        ]],
        'pages_per_visit' => [[
            'label' => '2',
            'nb_visits' => 3,
            'nb_uniq_visitors' => 3,
        ]],
        'local_time' => [[
            'label' => '14',
            'nb_visits' => 2,
            'nb_uniq_visitors' => 2,
        ]],
        'day_of_week' => [[
            'label' => '1',
            'nb_visits' => 5,
            'nb_uniq_visitors' => 4,
        ]],
        'warnings' => [],
    ];

    $table = $analytics->detailTable();

    expect($analytics->detailReportOptions())
        ->toHaveKey('behavior', 'Behavior')
        ->and($table['rows'])
        ->toContain(['Visit type', 'New visits', '6', '—', '60.0%'])
        ->toContain(['Visit type', 'Returning visits', '4', '—', '40.0%'])
        ->toContain(['Visit duration', '0-10s', '6', '5', '60.0%'])
        ->toContain(['Pages per visit', '2 pages', '3', '3', '30.0%'])
        ->toContain(['Local time', '14:00–14:59', '2', '2', '20.0%'])
        ->toContain(['Day of week', 'Monday', '5', '4', '50.0%']);
});

it('rejects mounted analytics requests after logout or loss of administrative access', function (bool $guest): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
    config()->set('analytics.matomo.reporting_enabled', false);
    Http::preventStrayRequests();
    $component = Livewire::test(Analytics::class);

    if ($guest) {
        Auth::guard('web')->logout();
    } else {
        $actor->forceFill(['is_admin' => false])->save();
    }

    $component->set('search', 'Private report')->assertForbidden();
})->with(['guest' => true, 'revoked admin' => false]);

function configuredReportingClient(): MatomoReportingClient
{
    config([
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.tracking_enabled' => false,
        'analytics.matomo.base_url' => 'https://analytics.example.test/matomo',
        'analytics.matomo.site_id' => 1,
        'analytics.matomo.api_token' => 'reporting-fixture-one',
        'analytics.matomo.report_timeout_seconds' => 5,
        'analytics.matomo.report_cache_seconds' => 600,
        'analytics.matomo.report_stale_seconds' => 86400,
    ]);

    return app(MatomoReportingClient::class);
}

it('does not share reports or pending refreshes across endpoint credential or date changes', function (): void {
    $client = configuredReportingClient();
    Http::fake(['*' => Http::response([], 503)]);
    $identity = $client->cacheIdentity();
    $key = MatomoReportingClient::cacheKey($identity, '30d', 'fresh');
    $oldReport = [
        'schema' => MatomoReportingClient::CACHE_SCHEMA,
        'status' => 'available',
        'metrics' => ['nb_visits' => 17],
        'report_availability' => [],
    ];
    Cache::put($key, $oldReport, 600);
    expect($client->report()['metrics']['nb_visits'])->toBe(17);
    Http::assertNothingSent();

    config(['analytics.matomo.base_url' => 'https://other.example.test/matomo']);
    expect($client->cacheIdentity())->not->toBe($identity)
        ->and($client->report()['status'])->toBe('unavailable');
    Http::assertSentCount(1);

    $other = $client->cacheIdentity();
    $otherKey = MatomoReportingClient::cacheKey($other, '30d', 'fresh');
    Cache::put($otherKey, [...$oldReport, 'metrics' => ['nb_visits' => 29]], 600);
    expect($client->report()['metrics']['nb_visits'])->toBe(29);
    $refreshKey = MatomoReportingClient::cacheKey($identity, '30d', 'refreshing');
    Cache::put($refreshKey, true, 30);
    (new RefreshMatomoReporting($identity, '30d'))->handle($client);
    expect(Cache::has($refreshKey))->toBeFalse()
        ->and(Cache::get($otherKey)['metrics']['nb_visits'])->toBe(29);
    Http::assertSentCount(1);

    config(['analytics.matomo.api_token' => 'reporting-fixture-two']);
    expect($client->cacheIdentity())->not->toBe($other)
        ->and($client->cacheIdentity('2026-01-01'))->not->toBe($client->cacheIdentity('2026-01-02'));
    expect($client->report()['status'])->toBe('unavailable');
    Http::assertSentCount(2);

    config(['analytics.matomo.api_token' => null]);
    expect($client->report()['status'])->toBe('unavailable');
    config(['analytics.matomo.reporting_enabled' => false]);
    expect($client->report()['status'])->toBe('disabled');
    Http::assertSentCount(2);
});

it('does not replay a downstream request when a fresh report exists and the action fails', function (): void {
    $client = configuredReportingClient();
    Cache::put(MatomoReportingClient::cacheKey($client->cacheIdentity(), '30d', 'fresh'), [
        'schema' => MatomoReportingClient::CACHE_SCHEMA,
        'status' => 'available',
        'report_availability' => [],
    ], 60);
    $attempts = 0;
    $middleware = app(DeferMatomoReporting::class);
    expect(function () use ($middleware, &$attempts): void {
        $middleware->handle(Request::create('/admin/analytics'), function () use (&$attempts) {
            $attempts++;
            throw new RuntimeException('actual action failure');
        });
    })->toThrow(RuntimeException::class, 'actual action failure');
    expect($attempts)->toBe(1);
});

it('preserves the completed response when scheduling the optional report refresh fails', function (): void {
    $client = configuredReportingClient();
    $identity = $client->cacheIdentity();
    Cache::shouldReceive('get')->with(MatomoReportingClient::cacheKey($identity, '30d', 'fresh'))->once()->andReturnNull();
    Cache::shouldReceive('get')->with(MatomoReportingClient::cacheKey($identity, '30d', 'stale'))->once()->andReturnNull();
    Cache::shouldReceive('put')->once();
    Cache::shouldReceive('add')->once()->andThrow(new RuntimeException('cache unavailable'));
    $response = app(DeferMatomoReporting::class)->handle(Request::create('/admin/analytics'),
        static fn () => response('editorial response', 200));
    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('editorial response');
});

it('rejects malformed reporting numeric configuration before reading cached reports', function (string $key, mixed $value): void {
    $client = configuredReportingClient();
    Http::preventStrayRequests();
    Cache::put(MatomoReportingClient::cacheKey($client->cacheIdentity(), '30d', 'fresh'), [
        'schema' => MatomoReportingClient::CACHE_SCHEMA,
        'status' => 'available',
        'report_availability' => [],
        'metrics' => ['nb_visits' => 17],
    ], 60);
    config([$key => $value]);
    expect($client->report()['status'])->toBe('unavailable');
    Http::assertNothingSent();
})->with([
    ['analytics.matomo.site_id', true],
    ['analytics.matomo.report_timeout_seconds', '5seconds'],
    ['analytics.matomo.report_cache_seconds', 60.5],
    ['analytics.matomo.report_stale_seconds', '86400seconds'],
]);

it('requests browser event reports only from a distinct configured event website', function (): void {
    $client = configuredReportingClient();
    $summary = [
        'nb_visits' => 3, 'nb_actions' => 4, 'nb_uniq_visitors' => 3,
        'nb_actions_per_visit' => 1.3, 'avg_time_on_site' => 5, 'bounce_rate' => '0%',
    ];
    $captured = [];
    Http::fake(function ($request) use (&$captured, $summary) {
        $requests = [];
        foreach ($request->data()['urls'] as $url) {
            parse_str($url, $params);
            $requests[] = $params;
        }
        $captured[] = $requests;

        return Http::response([$summary, $summary, ...array_fill(0, count($requests) - 2, [])]);
    });
    config(['analytics.matomo.event_site_id' => null]);
    $report = $client->report('today');
    expect($report['status'])->toBe('available')
        ->and($report['report_availability']['events'])->toBeFalse();
    expect(array_filter($captured[0], static fn ($request) => str_starts_with($request['method'], 'Events.')))->toBe([]);
    config(['analytics.matomo.event_site_id' => 3]);
    $report = $client->report('today');
    expect($report['status'])->toBe('available')
        ->and($report['report_availability']['events'])->toBeTrue();
    foreach ($captured[1] as $request) {
        $isEventReport = str_starts_with($request['method'], 'Events.')
            || in_array($request['method'], ['Actions.getDownloads', 'Actions.getOutlinks'], true);
        expect((int) $request['idSite'])->toBe($isEventReport ? 3 : 1)
            ->and($request['period'])->toBe('day');
    }
});

it('uses the reporting website timezone for ranges and cache identity independently of UTC traffic days', function (): void {
    $client = configuredReportingClient();
    config(['analytics.matomo.report_timezone' => 'Europe/Berlin']);
    $this->travelTo(Carbon::parse('2026-12-16T23:30:00Z'));

    expect($client->range('today')['end'])->toBe('2026-12-17')
        ->and($client->range('today', 'UTC')['end'])->toBe('2026-12-16')
        ->and($client->cacheIdentity())->toBe($client->cacheIdentity('2026-12-17'));

    $identity = $client->cacheIdentity('2026-12-17');
    config(['analytics.matomo.report_timezone' => 'UTC']);
    expect($client->cacheIdentity('2026-12-17'))->not->toBe($identity);

    config(['analytics.matomo.report_timezone' => 'Invalid/Timezone']);
    Http::preventStrayRequests();
    expect($client->report()['status'])->toBe('unavailable')
        ->and($client->range('today', 'UTC')['end'])->toBe('2026-12-16');
    Http::assertNothingSent();
});

it('preserves missing time-series values instead of inventing zeroes', function (): void {
    $client = configuredReportingClient();
    config(['analytics.matomo.event_site_id' => null]);
    Http::fake(function ($request) {
        $payload = [];
        foreach ($request->data()['urls'] as $url) {
            parse_str($url, $params);
            $payload[] = $params['method'] === 'VisitsSummary.get'
                ? ($params['period'] === 'day' ? [
                    '2026-12-15' => ['nb_visits' => 0],
                    '2026-12-16' => ['nb_actions' => 7],
                ] : ['nb_visits' => 4])
                : [];
        }

        return Http::response($payload);
    });

    expect($client->report('7d')['series'])->toBe([
        ['date' => '2026-12-15', 'visits' => 0.0, 'actions' => null],
        ['date' => '2026-12-16', 'visits' => null, 'actions' => 7.0],
    ]);
});
