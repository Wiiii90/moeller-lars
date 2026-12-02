<?php

declare(strict_types=1);

// Loaded only by the disposable diagnostic vhost. No request values,
// SQL, identifiers, credentials, query strings or filenames are retained.
$runtime = getenv('MOELLER_LARS_QUALIFICATION_RUNTIME');
$tag = $_SERVER['HTTP_X_QUALIFICATION_PROBE'] ?? '';
if (getenv('APP_ENV') !== 'testing'
    || getenv('MOELLER_LARS_DISPOSABLE_TEST_DATABASE') !== '1'
    || getenv('MOELLER_LARS_PERSISTENT_PREVIEW') !== '0'
    || ! is_string($runtime)
    || preg_match('~^/var/www/html/storage/framework/testing/concurrency-[a-f0-9]{32}$~D', $runtime) !== 1
    || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
    || preg_match('/^(pages|general|artwork)-(first|repeat)$/D', $tag, $match) !== 1
    || ($_SERVER['REQUEST_URI'] ?? '') !== match ($match[1]) {
        'pages' => '/admin/pages',
        'general' => '/admin/general',
        'artwork' => '/artworks/browser-artwork-1',
    }) {
    return;
}

$started = hrtime(true);
$cpuStart = getrusage();
$cpuMicros = static fn (array $usage): int => (int) (
    ($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']) * 1_000_000
    + $usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']
);

register_shutdown_function(static function () use ($runtime, $tag, $started, $cpuStart, $cpuMicros): void {
    $ended = hrtime(true);
    $cpuEnd = getrusage();
    $included = get_included_files();
    $phpMs = ($ended - $started) / 1_000_000;
    $record = [
        'tag' => $tag,
        'status' => http_response_code(),
        'php_ms' => round($phpMs, 3),
        'php_before_prepend_ms' => isset($_SERVER['REQUEST_TIME_FLOAT'])
            ? max(0, round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000 - $phpMs, 3))
            : null,
        'cpu_ms' => is_array($cpuStart) && is_array($cpuEnd)
            ? round(($cpuMicros($cpuEnd) - $cpuMicros($cpuStart)) / 1000, 3)
            : null,
        'included_files' => count($included),
        'included_compiled_views' => count(array_filter(
            $included,
            static fn (string $file): bool => str_starts_with($file, $runtime.'/storage/framework/views/'),
        )),
        'middleware_ms' => null,
        'sql_ms' => null,
        'phase_error' => false,
    ];

    try {
        // Read already-resolved state only: never connect, run queries, enable
        // query logging, render views or resolve an uninitialized service here.
        if (function_exists('app')) {
            $app = app();
            if ($app->resolved('request')) {
                $metrics = $app->make('request')->attributes->get('operational_metrics.pending', []);
                foreach ($metrics as $metric) {
                    if (($metric['name'] ?? null) === 'performance:request_duration_ms') {
                        $record['middleware_ms'] = round((float) $metric['value'], 3);
                    }
                }
            }
            if ($app->resolved('db')) {
                $total = 0.0;
                foreach ($app->make('db')->getConnections() as $connection) {
                    $total += $connection->totalQueryDuration();
                }
                $record['sql_ms'] = round($total, 3);
            }
        }
    } catch (Throwable) {
        $record['phase_error'] = true;
    }

    file_put_contents(
        $runtime.'/navigation-php.jsonl',
        json_encode($record, JSON_THROW_ON_ERROR).PHP_EOL,
        FILE_APPEND | LOCK_EX,
    );
});
