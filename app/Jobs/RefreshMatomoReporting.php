<?php

namespace App\Jobs;

use App\Domain\Analytics\MatomoReportingClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class RefreshMatomoReporting implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $identity,
        public readonly string $preset,
    ) {}

    public function handle(MatomoReportingClient $client): void
    {
        $refreshKey = MatomoReportingClient::cacheKey($this->identity, $this->preset, 'refreshing');

        try {
            if (! in_array($this->preset, MatomoReportingClient::PRESETS, true)
                || ! (bool) config('analytics.matomo.reporting_enabled')
                || $this->identity !== $client->cacheIdentity()) {
                return;
            }

            $freshKey = MatomoReportingClient::cacheKey($this->identity, $this->preset, 'fresh');
            $stagedReport = Cache::get($freshKey);

            Cache::forget($freshKey);
            $client->report($this->preset);

            if (! MatomoReportingClient::isCurrentReport(Cache::get($freshKey)) && MatomoReportingClient::isCurrentReport($stagedReport)) {
                Cache::put($freshKey, $stagedReport, 60);
            }
        } finally {
            Cache::forget($refreshKey);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Cache::forget(MatomoReportingClient::cacheKey($this->identity, $this->preset, 'refreshing'));
    }
}
