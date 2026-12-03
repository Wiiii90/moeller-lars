<?php

namespace App\Http\Middleware;

use App\Domain\Analytics\MatomoReportingClient;
use App\Jobs\RefreshMatomoReporting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class DeferMatomoReporting
{
    private const DEFAULT_PRESET = '30d';

    private const REFRESH_LOCK_SECONDS = 30;

    public function __construct(private readonly MatomoReportingClient $client) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('analytics.matomo.reporting_enabled')) {
            return $next($request);
        }

        $preset = $this->requestedPreset($request);

        try {
            $identity = $this->client->cacheIdentity();
            $freshKey = MatomoReportingClient::cacheKey($identity, $preset, 'fresh');
            $staleKey = MatomoReportingClient::cacheKey($identity, $preset, 'stale');
            $fresh = Cache::get($freshKey);

            $needsRefresh = ! MatomoReportingClient::isCurrentReport($fresh);
            if ($needsRefresh) {
                $stale = Cache::get($staleKey);
                Cache::put(
                    $freshKey,
                    MatomoReportingClient::isCurrentReport($stale)
                        ? $this->staleForImmediateDisplay($stale)
                        : $this->loadingReport(),
                    60,
                );
            }
        } catch (Throwable) {
            // Reporting/cache configuration must never make the artist admin fatal.
            return $next($request);
        }

        // Never execute the downstream request inside the cache exception
        // handler: a failing application action must not be replayed.
        if (! $needsRefresh) {
            return $next($request);
        }

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            try {
                Cache::forget($freshKey);
            } catch (Throwable) {
                // Preserve the actual application exception.
            }

            throw $exception;
        }

        $refreshKey = MatomoReportingClient::cacheKey($identity, $preset, 'refreshing');
        try {
            if (Cache::add($refreshKey, true, self::REFRESH_LOCK_SECONDS)) {
                try {
                    RefreshMatomoReporting::dispatch($identity, $preset)
                        ->onConnection('background');
                } catch (Throwable) {
                    Cache::forget($refreshKey);
                }
            }
        } catch (Throwable) {
            // A failed cache/queue must not replace a completed response.
        }

        return $response;
    }

    private function requestedPreset(Request $request): string
    {
        $components = $request->input('components');
        if (! is_array($components)) {
            return self::DEFAULT_PRESET;
        }

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $calls = $component['calls'] ?? null;
            if (! is_array($calls)) {
                continue;
            }

            foreach ($calls as $call) {
                if (! is_array($call) || ($call['method'] ?? null) !== 'setRange') {
                    continue;
                }

                $params = $call['params'] ?? null;
                $preset = is_array($params) ? ($params[0] ?? null) : null;
                if (is_string($preset) && in_array($preset, MatomoReportingClient::PRESETS, true)) {
                    return $preset;
                }
            }
        }

        return self::DEFAULT_PRESET;
    }

    /** @param array<string, mixed> $report
     * @return array<string, mixed>
     */
    private function staleForImmediateDisplay(array $report): array
    {
        $report['status'] = 'stale';
        $report['cache'] = 'stale';
        $report['message'] = 'Refreshing Matomo reporting in the background. Showing cached aggregate data.';

        return $report;
    }

    /** @return array<string, mixed> */
    private function loadingReport(): array
    {
        return [
            'schema' => MatomoReportingClient::CACHE_SCHEMA,
            'status' => 'loading',
            'cache' => 'deferred',
            'message' => 'Analytics data is loading in the background.',
        ];
    }
}
