<?php

namespace App\Domain\Analytics;

use App\Models\DailyMetric;
use Illuminate\Database\Eloquent\Collection;

final class OperationalMetricsQuery
{
    /** @return array{visitor_candidate:int,bot:int,excluded:int,first_recorded:string|null} */
    public function publicDocumentTraffic(string $start, string $end): array
    {
        $names = ['visitor_candidate', 'bot', 'excluded'];
        $result = ['visitor_candidate' => 0, 'bot' => 0, 'excluded' => 0, 'first_recorded' => null];
        $rows = DailyMetric::query()
            ->whereBetween('metric_date', [$start, $end])
            ->where('source', 'application')
            ->whereIn('metric_name', array_map(static fn (string $name): string => 'operation:public_document_'.$name, $names))
            ->selectRaw('metric_name, SUM(value) AS total, MIN(metric_date) AS first_recorded')
            ->groupBy('metric_name')
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $name = substr($row->metric_name, strlen('operation:public_document_'));
            $result[$name] = (int) $row->total;
            if ($result['first_recorded'] === null || $row->first_recorded < $result['first_recorded']) {
                $result['first_recorded'] = (string) $row->first_recorded;
            }
        }

        return $result;
    }

    /** @return Collection<int, DailyMetric> */
    public function recent(int $days = 30): Collection
    {
        if ($days < 1 || $days > 365) {
            throw new \InvalidArgumentException('Operational metric range must be between 1 and 365 days.');
        }

        /** @var Collection<int, DailyMetric> $metrics */
        $metrics = DailyMetric::query()
            ->where('metric_date', '>=', now()->subDays($days - 1)->toDateString())
            ->where('source', 'application')
            ->where(function ($query): void {
                $query->where('metric_name', 'like', 'bot:%')
                    ->orWhere('metric_name', 'like', 'error:%')
                    ->orWhere('metric_name', 'like', 'performance:%')
                    ->orWhere('metric_name', 'like', 'operation:%')
                    ->orWhere('metric_name', 'like', 'storage:%')
                    ->orWhere('metric_name', 'like', 'deployment:%')
                    ->orWhere('metric_name', 'like', 'security:%');
            })
            ->orderBy('metric_date')
            ->orderBy('metric_name')
            ->get();

        return $metrics;
    }
}
