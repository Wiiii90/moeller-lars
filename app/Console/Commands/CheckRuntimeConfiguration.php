<?php

namespace App\Console\Commands;

use App\Domain\Analytics\MatomoConfiguration;
use Illuminate\Console\Command;
use Throwable;

/** Validate the same effective feature configuration used by HTTP requests. */
final class CheckRuntimeConfiguration extends Command
{
    protected $signature = 'runtime:check-config';

    protected $description = 'Validate enabled runtime integrations without contacting external services';

    public function handle(MatomoConfiguration $matomo): int
    {
        $tracking = $matomo->trackingRequested();
        $reporting = $matomo->reportingEnabled();

        if (! $tracking && ! $reporting) {
            $this->info('Matomo tracking and reporting are disabled.');

            return self::SUCCESS;
        }

        $checks = [
            'MATOMO_BASE_URL' => $tracking ? $matomo->trackingBaseUrl(...) : $matomo->baseUrl(...),
            'MATOMO_SITE_ID' => $matomo->siteId(...),
        ];
        if ($tracking) {
            $checks['MATOMO_EVENT_SITE_ID'] = $matomo->trackingEventSiteId(...);
        }
        if ($reporting) {
            $checks += [
                'MATOMO_API_TOKEN' => $matomo->apiToken(...),
                'MATOMO_REPORT_TIMEZONE' => $matomo->reportTimezone(...),
                'MATOMO_REPORT_TIMEOUT_SECONDS' => $matomo->timeoutSeconds(...),
                'MATOMO_REPORT_CACHE_SECONDS' => $matomo->reportCacheSeconds(...),
                'MATOMO_REPORT_STALE_SECONDS' => $matomo->reportStaleSeconds(...),
            ];
        }

        foreach ($checks as $name => $check) {
            try {
                $check();
            } catch (Throwable) {
                // Never print the invalid value, credentials or exception context.
                $this->error("Invalid enabled Matomo configuration: {$name}.");

                return self::INVALID;
            }
        }

        $this->info('Enabled Matomo configuration is valid; remote readiness was not tested.');

        return self::SUCCESS;
    }
}
