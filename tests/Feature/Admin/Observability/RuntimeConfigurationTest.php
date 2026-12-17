<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

it('checks only the prerequisites of effective enabled Matomo features before serving requests', function (array $overrides, int $exit, string $message): void {
    Http::preventStrayRequests();
    config(array_replace([
        'analytics.matomo.tracking_enabled' => false,
        'analytics.matomo.reporting_enabled' => false,
        'analytics.matomo.base_url' => 'https://analytics.example.test',
        'analytics.matomo.site_id' => 1,
        'analytics.matomo.event_site_id' => 3,
        'analytics.matomo.api_token' => 'synthetic-report-token',
        'analytics.matomo.report_timezone' => 'Europe/Berlin',
        'analytics.matomo.report_timeout_seconds' => 5,
        'analytics.matomo.report_cache_seconds' => 600,
        'analytics.matomo.report_stale_seconds' => 86400,
    ], $overrides));

    expect(Artisan::call('runtime:check-config'))->toBe($exit)
        ->and(Artisan::output())->toContain($message)
        ->not->toContain('synthetic-report-token');

    Http::assertNothingSent();
})->with([
    'disabled ignores malformed unused configuration' => [[
        'analytics.matomo.base_url' => null,
        'analytics.matomo.site_id' => 0,
        'analytics.matomo.api_token' => null,
    ], 0, 'disabled'],
    'requested tracking rejects a missing endpoint' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.base_url' => null,
        'analytics.matomo.site_id' => 0,
    ], 2, 'MATOMO_BASE_URL'],
    'browser tracking requires HTTPS even outside production' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.base_url' => 'http://analytics.example.test',
    ], 2, 'MATOMO_BASE_URL'],
    'enabling tracking does not waive reporting checks' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.api_token' => null,
    ], 2, 'MATOMO_API_TOKEN'],
    'tracking does not require reporting credentials' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.api_token' => null,
        'analytics.matomo.report_timeout_seconds' => 0,
    ], 0, 'configuration is valid'],
    'tracking requires an absolute URL' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.base_url' => '/analytics',
    ], 2, 'MATOMO_BASE_URL'],
    'tracking requires a valid site' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.site_id' => 0,
    ], 2, 'MATOMO_SITE_ID'],
    'tracking requires an event site' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.event_site_id' => null,
    ], 2, 'MATOMO_EVENT_SITE_ID'],
    'tracking cannot use the visitor reporting site' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.event_site_id' => '1',
    ], 2, 'MATOMO_EVENT_SITE_ID'],
    'tracking rejects an invalid event site ID' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.event_site_id' => 0,
    ], 2, 'MATOMO_EVENT_SITE_ID'],
    'reporting can run independently without an event site' => [[
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.event_site_id' => null,
    ], 0, 'configuration is valid'],
    'reporting requires credentials' => [[
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.api_token' => null,
    ], 2, 'MATOMO_API_TOKEN'],
    'reporting requires a valid timezone' => [[
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.report_timezone' => 'not-a-timezone',
    ], 2, 'MATOMO_REPORT_TIMEZONE'],
    'reporting requires a bounded timeout' => [[
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.report_timeout_seconds' => 31,
    ], 2, 'MATOMO_REPORT_TIMEOUT_SECONDS'],
    'reporting requires a valid fresh cache duration' => [[
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.report_cache_seconds' => 0,
    ], 2, 'MATOMO_REPORT_CACHE_SECONDS'],
    'reporting requires a valid stale cache duration' => [[
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.report_stale_seconds' => 59,
    ], 2, 'MATOMO_REPORT_STALE_SECONDS'],
    'both features enabled' => [[
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.reporting_enabled' => true,
    ], 0, 'configuration is valid'],
]);

it('rejects insecure enabled Matomo URLs in the effective production environment', function (): void {
    app()->instance('env', 'production');
    config([
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.reporting_enabled' => false,
        'analytics.matomo.base_url' => 'http://analytics.example.test',
        'analytics.matomo.site_id' => 1,
    ]);

    expect(Artisan::call('runtime:check-config'))->toBe(2)
        ->and(Artisan::output())->toContain('MATOMO_BASE_URL')
        ->not->toContain('analytics.example.test');
});
