<?php

use App\Domain\Analytics\OperationalMetricsQuery;
use App\Http\Middleware\RecordOperationalMetrics;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;

it('defers operational metric persistence until response termination', function (): void {
    $request = Request::create('/admin/pages', 'GET');
    $middleware = app(RecordOperationalMetrics::class);
    $date = now()->toDateString();

    $before = (int) DB::table('daily_metrics')
        ->where('metric_date', $date)
        ->where('metric_name', 'operation:admin_request')
        ->where('source', 'application')
        ->sum('sample_count');

    $response = $middleware->handle($request, fn () => response('OK'));

    $during = (int) DB::table('daily_metrics')
        ->where('metric_date', $date)
        ->where('metric_name', 'operation:admin_request')
        ->where('source', 'application')
        ->sum('sample_count');

    expect($during)->toBe($before);

    $middleware->terminate($request, $response);

    $after = (int) DB::table('daily_metrics')
        ->where('metric_date', $date)
        ->where('metric_name', 'operation:admin_request')
        ->where('source', 'application')
        ->sum('sample_count');

    expect($after)->toBe($before + 1);
});

it('classifies successful ordinary public documents once and excludes private and speculative requests', function (): void {
    $middleware = app(RecordOperationalMetrics::class);
    $query = app(OperationalMetricsQuery::class);
    $date = now()->toDateString();
    $before = $query->publicDocumentTraffic($date, $date);

    $run = function (string $routeName, string $agent, array $cookies = [], array $headers = [], int $status = 200) use ($middleware): void {
        $request = Request::create('/', 'GET', [], $cookies, [], ['HTTP_USER_AGENT' => $agent, ...$headers]);
        $route = new Route(['GET'], '/', static fn () => null);
        $route->name($routeName);
        $request->setRouteResolver(static fn () => $route);
        $response = $middleware->handle($request, fn () => response('OK', $status, ['Content-Type' => 'text/html']));
        $middleware->terminate($request, $response);
    };

    $run('home', 'ordinary browser');
    $run('site.section', 'ExampleBot');
    $run('artworks.show', 'ordinary browser', ['ml_analytics_exclude' => '1']);
    $run('home', 'ExampleBot', ['ml_analytics_exclude' => '1']);
    $run('home', 'ordinary browser', ['ml_analytics_exclude' => '10']);
    $run('home', 'ordinary browser', [], ['HTTP_SEC_PURPOSE' => 'prefetch']);
    $run('preview.home', 'ordinary browser');
    $run('home', 'ordinary browser', [], [], 404);

    $after = $query->publicDocumentTraffic($date, $date);
    expect($after['visitor_candidate'])->toBe($before['visitor_candidate'] + 2)
        ->and($after['bot'])->toBe($before['bot'] + 1)
        ->and($after['excluded'])->toBe($before['excluded'] + 2);
});
