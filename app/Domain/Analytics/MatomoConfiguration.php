<?php

namespace App\Domain\Analytics;

use LogicException;

final class MatomoConfiguration
{
    public function trackingRequested(): bool
    {
        return (bool) config('analytics.matomo.tracking_enabled');
    }

    public function reportingEnabled(): bool
    {
        return (bool) config('analytics.matomo.reporting_enabled');
    }

    /** @return array{base_url:string,site_id:int,origin:string}|null */
    public function browserTracking(): ?array
    {
        if (! $this->trackingRequested()) {
            return null;
        }

        try {
            $baseUrl = $this->trackingBaseUrl();
            $parts = parse_url($baseUrl);
            if (! is_array($parts) || ! is_string($parts['host'] ?? null)) {
                return null;
            }

            $eventSiteId = $this->trackingEventSiteId();

            return [
                'base_url' => $baseUrl,
                'site_id' => $eventSiteId,
                'origin' => 'https://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''),
            ];
        } catch (LogicException) {
            // Invalid optional analytics must not break rendering or a
            // response after an editorial/contact side effect.
            return null;
        }
    }

    public function trackingBaseUrl(): string
    {
        $url = $this->baseUrl();
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new LogicException('Browser tracking requires HTTPS.');
        }

        return $url;
    }

    public function trackingEventSiteId(): int
    {
        return $this->eventSiteId()
            ?? throw new LogicException('MATOMO_EVENT_SITE_ID must be a positive integer distinct from MATOMO_SITE_ID.');
    }

    public function reportingIdentity(): string
    {
        // Validate before reading even a previously successful cache entry.
        $baseUrl = $this->baseUrl();
        $siteId = $this->siteId();
        $token = $this->apiToken();
        $this->timeoutSeconds();
        $this->reportCacheSeconds();
        $this->reportStaleSeconds();

        return hash_hmac('sha256', json_encode([$baseUrl, $siteId, $this->eventSiteId(), $this->reportTimezone(), $token], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function baseUrl(): string
    {
        $value = config('analytics.matomo.base_url');
        if (! is_string($value) || trim($value) === '') {
            throw new LogicException('MATOMO_BASE_URL is required when Matomo is enabled.');
        }

        $url = rtrim(trim($value), '/');
        $parts = parse_url($url);
        $scheme = is_array($parts) ? ($parts['scheme'] ?? null) : null;
        $host = is_array($parts) ? ($parts['host'] ?? null) : null;
        if (! in_array($scheme, ['http', 'https'], true)
            || ! is_string($host)
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || preg_match('/[\\s\\x00-\\x1f\\x7f]/', $url) === 1
            || str_contains($url, chr(92))
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts ?: [])) !== []) {
            throw new LogicException('MATOMO_BASE_URL must be an absolute HTTP(S) endpoint without credentials, query or fragment.');
        }
        if (app()->environment('production') && $scheme !== 'https') {
            throw new LogicException('Production MATOMO_BASE_URL must use HTTPS.');
        }

        return $url;
    }

    public function siteId(): int
    {
        $value = config('analytics.matomo.site_id');
        if ((! is_int($value) && ! is_string($value)) || filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 1) {
            throw new LogicException('MATOMO_SITE_ID must be a positive integer when Matomo is enabled.');
        }

        return (int) $value;
    }

    // Browser events create Matomo visits even without trackPageView.
    // Never mix them into the server-log visitor reporting identity.
    public function eventSiteId(): ?int
    {
        $value = config('analytics.matomo.event_site_id');
        if ((! is_int($value) && ! is_string($value)) || filter_var($value, FILTER_VALIDATE_INT) === false
            || (int) $value < 1 || (int) $value === $this->siteId()) {
            return null;
        }

        return (int) $value;
    }

    public function apiToken(): string
    {
        $value = config('analytics.matomo.api_token');
        if (! is_string($value) || trim($value) === '') {
            throw new LogicException('MATOMO_API_TOKEN is required for the analytics reporting dashboard.');
        }

        return trim($value);
    }

    public function reportTimezone(): string
    {
        $value = config('analytics.matomo.report_timezone');
        if (! is_string($value) || ! in_array($value, \DateTimeZone::listIdentifiers(), true)) {
            throw new LogicException('MATOMO_REPORT_TIMEZONE must be a valid named timezone.');
        }

        return $value;
    }

    public function timeoutSeconds(): int
    {
        $value = config('analytics.matomo.report_timeout_seconds');
        if ((! is_int($value) && ! is_string($value)) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 30]]) === false) {
            throw new LogicException('MATOMO_REPORT_TIMEOUT_SECONDS must be between 1 and 30.');
        }

        return (int) $value;
    }

    public function reportCacheSeconds(): int
    {
        $value = config('analytics.matomo.report_cache_seconds');
        if ((! is_int($value) && ! is_string($value)) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3600]]) === false) {
            throw new LogicException('MATOMO_REPORT_CACHE_SECONDS must be between 1 and 3600.');
        }

        return (int) $value;
    }

    public function reportStaleSeconds(): int
    {
        $value = config('analytics.matomo.report_stale_seconds');
        if ((! is_int($value) && ! is_string($value)) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 60, 'max_range' => 604800]]) === false) {
            throw new LogicException('MATOMO_REPORT_STALE_SECONDS must be between 60 and 604800.');
        }

        return (int) $value;
    }
}
