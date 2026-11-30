<?php

namespace App\Domain\Analytics;

final class AnalyticsReportAvailability
{
    /** @param array<string, bool> $available */
    private function __construct(private readonly array $available) {}

    /** @param array<string, mixed> $report */
    public static function fromReport(array $report): self
    {
        $available = $report['report_availability'] ?? null;

        return new self(
            in_array($report['status'] ?? null, ['available', 'stale'], true) && is_array($available)
                ? $available
                : [],
        );
    }

    public function isAvailable(string $report): bool
    {
        return ($this->available[$report] ?? false) === true;
    }

    /** @param list<string> $reports */
    public function anyAvailable(array $reports): bool
    {
        foreach ($reports as $report) {
            if ($this->isAvailable($report)) {
                return true;
            }
        }

        return false;
    }
}
