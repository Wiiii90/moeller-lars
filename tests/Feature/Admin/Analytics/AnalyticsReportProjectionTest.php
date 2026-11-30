<?php

use App\Domain\Analytics\AnalyticsReportAvailability;
use App\Domain\Analytics\ArtistReportingService;
use App\Domain\Analytics\MatomoReportingClient;
use App\Filament\Pages\Analytics;
use App\Models\User;
use Filament\Facades\Filament;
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
        'countries' => [],
        'report_availability' => ['countries' => true],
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
        'content' => [[
            'label' => '/gallery',
            'nb_hits' => null,
            'nb_visits' => 1,
            'bounce_rate' => null,
            'avg_time_on_page' => null,
        ]],
        'report_availability' => ['content' => true],
    ];

    expect($analytics->detailTable()['rows'][0])
        ->toBe(['/gallery', '—', '1', '—', '—']);
});

it('searches only the active report and resets search when the report view changes', function (): void {
    $analytics = new Analytics;
    $analytics->matomo = [
        'status' => 'available',
        'metrics' => ['nb_visits' => 3],
        'content' => [
            ['label' => '/gallery/blue', 'nb_hits' => 2, 'nb_visits' => 2],
            ['label' => '/journal/red', 'nb_hits' => 1, 'nb_visits' => 1],
        ],
        'report_availability' => ['content' => true],
    ];
    $analytics->search = 'blue';

    expect($analytics->detailTable()['total'])->toBe(1);

    $analytics->setDetailReport('geography');

    expect($analytics->search)->toBe('')
        ->and($analytics->detailPage)->toBe(1)
        ->and($analytics->detailReport)->toBe('geography');
});

it('projects behavior from reports already present in the Matomo bulk payload', function (): void {
    $analytics = new Analytics;
    $analytics->detailReport = 'behavior';
    $analytics->matomo = [
        'status' => 'available',
        'metrics' => ['nb_visits' => 10],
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
        'report_availability' => ['returning' => true, 'visit_duration' => true, 'pages_per_visit' => true, 'local_time' => true, 'day_of_week' => true],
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

it('uses explicit report availability rather than translated warning text', function (): void {
    $analytics = new Analytics;
    $analytics->detailReport = 'geography';
    $analytics->matomo = [
        'status' => 'available',
        'countries' => [],
        'report_availability' => ['countries' => false],
        'warnings' => ['Unrelated display message.'],
    ];

    expect($analytics->detailTable()['state'])->toBe('unavailable')
        ->and(AnalyticsReportAvailability::fromReport($analytics->matomo)->isAvailable('unknown'))->toBeFalse();

    $analytics->matomo['report_availability']['countries'] = true;
    $analytics->matomo['warnings'] = ['Countries report is unavailable.'];

    expect($analytics->detailTable()['state'])->toBe('empty')
        ->and(AnalyticsReportAvailability::fromReport(['status' => 'loading'])->isAvailable('countries'))->toBeFalse();
});

it('caches structured availability and preserves it when live reporting fails', function (): void {
    config()->set([
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.base_url' => 'https://analytics.example.test',
        'analytics.matomo.site_id' => 1,
        'analytics.matomo.api_token' => 'test-token',
    ]);

    $payload = array_fill(0, 31, []);
    $payload[0] = [
        'nb_visits' => 0,
        'nb_uniq_visitors' => 0,
        'nb_actions' => 0,
        'nb_actions_per_visit' => 0,
        'avg_time_on_site' => 0,
        'bounce_rate' => '0%',
    ];
    // A real content row has visits but no pageview count; events and countries fail independently.
    $payload[3] = [['label' => '/gallery', 'nb_visits' => 3]];
    $payload[10] = ['result' => 'error'];
    $payload[20] = ['result' => 'error'];

    Http::fake([
        'https://analytics.example.test/index.php' => Http::sequence()
            ->push($payload)
            ->pushStatus(503),
    ]);

    $freshKey = MatomoReportingClient::cacheKey(1, '30d', 'fresh');
    Cache::forget(MatomoReportingClient::cacheKey(1, '30d', 'stale'));
    Cache::put($freshKey, ['schema' => 6, 'status' => 'available'], 60);

    $client = app(MatomoReportingClient::class);
    $report = $client->report();
    $availability = AnalyticsReportAvailability::fromReport($report);

    expect($report['status'])->toBe('available')
        ->and($report['schema'])->toBe(MatomoReportingClient::CACHE_SCHEMA)
        ->and($availability->isAvailable('content'))->toBeTrue()
        ->and($availability->isAvailable('events'))->toBeFalse()
        ->and($availability->isAvailable('countries'))->toBeFalse()
        ->and($availability->isAvailable('series'))->toBeFalse()
        ->and($client->report()['cache'])->toBe('fresh');

    $projection = app(ArtistReportingService::class)->customPage('/gallery/?source=example');
    expect($projection['page'])->toBe([
        'visits' => ['state' => 'available', 'value' => 3.0],
        'views' => ['state' => 'unavailable', 'value' => null],
    ])->and($projection['contact_messages'])->toBe(['state' => 'unavailable', 'value' => null]);

    Cache::forget($freshKey);
    $stale = $client->report();

    expect($stale['status'])->toBe('stale')
        ->and($stale['report_availability'])->toBe($report['report_availability']);
    Http::assertSentCount(2);
});
