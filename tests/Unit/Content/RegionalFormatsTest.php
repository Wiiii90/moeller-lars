<?php

use App\Domain\Analytics\ArtistReportingService;
use App\Domain\Content\RegionalFormats;
use Carbon\CarbonImmutable;

it('formats dates, intervals and numbers by regional convention', function (): void {
    $date = CarbonImmutable::parse('2026-10-20 16:12:00');
    $start = CarbonImmutable::parse('2026-10-01');

    expect(RegionalFormats::date($date, 'de-DE'))->toBe('20.10.2026')
        ->and(RegionalFormats::date($date, 'en-GB'))->toBe('20/10/2026')
        ->and(RegionalFormats::date($date, 'en-US'))->toBe('10/20/2026')
        ->and(RegionalFormats::date($date, 'invalid'))->toBe('20.10.2026')
        ->and(RegionalFormats::dateTime($date, 'de-DE'))->toBe('20.10.2026, 16:12')
        ->and(RegionalFormats::dateRange($start, $date, 'de-DE'))->toBe('01.10.2026 – 20.10.2026')
        ->and(RegionalFormats::number(1234.56, 2, 'de-DE'))->toBe('1.234,56')
        ->and(RegionalFormats::number(1234.56, 2, 'en-GB'))->toBe('1,234.56')
        ->and(RegionalFormats::number(1234.56, 2, 'en-US'))->toBe('1,234.56')
        ->and(RegionalFormats::dateRange($start, $start, 'de-DE'))->toBe('01.10.2026')
        ->and(RegionalFormats::region('invalid'))->toBe(RegionalFormats::DEFAULT)
        ->and(RegionalFormats::numberRegion('en-GB'))->toBe(RegionalFormats::DEFAULT)
        ->and(RegionalFormats::pickerDateFormat())->toBe('d.m.Y');
});

it('distinguishes missing analytics metrics from measured zero and formats numeric values consistently', function (): void {
    expect(ArtistReportingService::availableMetricValue(['state' => 'available', 'value' => '0']))->toBe(0.0)
        ->and(ArtistReportingService::availableMetricValue(['state' => 'available', 'value' => '1234.5']))->toBe(1234.5)
        ->and(ArtistReportingService::availableMetricValue(['state' => 'unavailable', 'value' => 12]))->toBeNull()
        ->and(ArtistReportingService::availableMetricValue(['state' => 'unsupported', 'value' => null]))->toBeNull()
        ->and(ArtistReportingService::availableMetricValue(['state' => 'available', 'value' => 'unknown']))->toBeNull()
        ->and(ArtistReportingService::availableMetricValue(null))->toBeNull()
        ->and(RegionalFormats::adminMetric(null))->toBe('—')
        ->and(RegionalFormats::adminMetric(0.0))->toBe('0')
        ->and(RegionalFormats::adminMetric(1234.5))->toBe('1.234,5');
});
