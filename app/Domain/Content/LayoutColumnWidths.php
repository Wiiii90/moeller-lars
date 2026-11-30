<?php

namespace App\Domain\Content;

use Illuminate\Validation\ValidationException;

/** Canonical integer percentages for the one-to-four-column Layout component. */
final class LayoutColumnWidths
{
    public const MIN_PERCENT = 5;

    /** @param array<string,mixed> $layout
     * @return list<int>
     */
    public static function forBlock(array $layout): array
    {
        $columns = max(1, min(4, (int) ($layout['columns'] ?? 2)));
        if (self::valid($layout['column_widths'] ?? null, $columns)) {
            return $layout['column_widths'];
        }

        if ($columns === 2) {
            return match ($layout['column_layout'] ?? 'equal') {
                'left-wide' => [65, 35],
                'right-wide' => [35, 65],
                default => [50, 50],
            };
        }

        return self::equal($columns);
    }

    /** @return list<int> */
    public static function equal(int $columns): array
    {
        if ($columns < 1 || $columns > 4) {
            throw ValidationException::withMessages(['columns' => 'Choose one to four columns.']);
        }

        $widths = array_fill(0, $columns, intdiv(100, $columns));
        for ($i = 0; $i < 100 % $columns; $i++) {
            $widths[$i]++;
        }

        return $widths;
    }

    public static function valid(mixed $widths, int $columns): bool
    {
        if (! is_array($widths) || ! array_is_list($widths) || count($widths) !== $columns
            || $columns < 1 || $columns > 4) {
            return false;
        }
        foreach ($widths as $width) {
            if (! is_int($width) || $width < self::MIN_PERCENT || $width > 100) {
                return false;
            }
        }

        return $columns === 1 || array_sum($widths) === 100;
    }

    /** @param mixed $widths
     * @return list<int>
     */
    public static function validated(mixed $widths, int $columns): array
    {
        if (! self::valid($widths, $columns)) {
            throw ValidationException::withMessages([
                'column_widths' => 'Widths must be whole percentages (at least 5% each) and total 100% for multiple columns.',
            ]);
        }

        return $widths;
    }

    /**
     * Reweight surviving columns when a layout grows or shrinks.
     * Newly added columns receive the old average proportion.
     *
     * @param list<int> $previous
     * @return list<int>
     */
    public static function resize(array $previous, int $columns): array
    {
        if ($columns === 1) {
            return count($previous) === 1
                ? [max(self::MIN_PERCENT, min(100, (int) $previous[0]))]
                : [100];
        }
        if (self::valid($previous, $columns)) {
            return $previous;
        }

        $weights = array_slice($previous, 0, $columns);
        while (count($weights) < $columns) {
            $weights[] = (int) round(array_sum($previous) / max(1, count($previous)));
        }

        return self::distribute($weights, 100, self::MIN_PERCENT);
    }

    /**
     * A changed value is authoritative. Other columns share the remaining
     * percentage proportionally, without dropping below the 5% minimum.
     *
     * @param list<int> $current
     * @return list<int>
     */
    public static function rebalance(array $current, int $editedIndex, int $requested): array
    {
        $count = count($current);
        if ($count === 1) {
            return [max(self::MIN_PERCENT, min(100, $requested))];
        }
        if ($count < 2 || $count > 4 || $editedIndex < 0 || $editedIndex >= $count) {
            throw ValidationException::withMessages(['column_widths' => 'Choose a valid Layout column.']);
        }

        $value = max(self::MIN_PERCENT, min(100 - self::MIN_PERCENT * ($count - 1), $requested));
        $weights = [];
        foreach ($current as $index => $width) {
            if ($index !== $editedIndex) {
                $weights[] = max(self::MIN_PERCENT, (int) $width);
            }
        }
        $remaining = self::distribute($weights, 100 - $value, self::MIN_PERCENT);
        $result = [];
        $other = 0;
        for ($index = 0; $index < $count; $index++) {
            $result[] = $index === $editedIndex ? $value : $remaining[$other++];
        }

        return $result;
    }

    /**
     * Distribute exact integer percentages using largest remainders.
     *
     * @param list<int> $weights
     * @return list<int>
     */
    private static function distribute(array $weights, int $total, int $minimum): array
    {
        $count = count($weights);
        $free = $total - $count * $minimum;
        $sum = array_sum($weights);
        $result = array_fill(0, $count, $minimum);
        $remainders = [];
        $allocated = 0;
        foreach ($weights as $index => $weight) {
            $share = $sum > 0 ? $free * $weight / $sum : $free / $count;
            $whole = (int) floor($share);
            $result[$index] += $whole;
            $allocated += $whole;
            $remainders[$index] = $share - $whole;
        }
        arsort($remainders, SORT_NUMERIC);
        foreach (array_keys($remainders) as $index) {
            if ($allocated >= $free) {
                break;
            }
            $result[$index]++;
            $allocated++;
        }

        return $result;
    }

    /** @param array<string,mixed> $layout */
    public static function cssTracks(array $layout): string
    {
        $widths = self::forBlock($layout);
        if (count($widths) === 1) {
            return 'minmax(0, '.$widths[0].'%)';
        }

        return implode(' ', array_map(
            static fn (int $width): string => 'minmax(0, '.$width.'fr)',
            $widths,
        ));
    }
}
