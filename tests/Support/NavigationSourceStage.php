<?php

declare(strict_types=1);

// Offline, one-use source volume preparation/verification. No application
// bootstrap, database, network, dependency resolution or runtime-data copy.
function requireStage(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function relativeStagePath(string $path): bool
{
    return $path !== ''
        && ! preg_match('~(?:^|/)(?:\.{1,2}|)(?:/|$)|[\\\\\x00-\x1f\x7f]~', $path)
        && ! preg_match('~^(?:\.git|node_modules|artifacts|uploads|backups)(?:/|$)~i', $path)
        && ($path === '.env.example' || ! preg_match('~^\.env(?:\.|$)~i', $path));
}

function stageDirectory(string $root, string $relative, bool $copy): void
{
    requireStage(relativeStagePath($relative), 'Unsafe staged directory.');
    $directory = $root.'/'.$relative;
    if ($copy && ! is_dir($directory)) {
        requireStage(mkdir($directory, 0755, true), 'Cannot create staged directory.');
    }
    requireStage(is_dir($directory) && realpath($directory) === $directory, 'Redirected or missing staged directory.');
}

function verifyNavigationStage(string $source, string $stage, string $manifestFile, string $runtime, bool $copy): array
{
    requireStage(preg_match('~^storage/framework/testing/concurrency-[a-f0-9]{32}$~D', $runtime) === 1, 'Invalid runtime mountpoint.');
    requireStage(realpath($source) === $source && realpath($stage) === $stage && $source !== $stage, 'Invalid staging roots.');
    $manifest = json_decode(file_get_contents($manifestFile), true, 512, JSON_THROW_ON_ERROR);
    requireStage(
        ($manifest['format'] ?? null) === 'navigation-inputs-v1'
        && preg_match('/^[a-f0-9]{40}$/D', $manifest['candidate'] ?? '') === 1
        && is_array($manifest['directories'] ?? null) && is_array($manifest['files'] ?? null)
        && count($manifest['files']) > 0,
        'Invalid comparison manifest.',
    );
    if ($copy) {
        requireStage(scandir($stage) === ['.', '..'], 'Staging volume is not empty.');
    }

    $expected = [];
    $expectedDirectories = [];
    $recordDirectory = static function (string $directory) use (&$expectedDirectories): void {
        while ($directory !== '.') {
            $expectedDirectories[$directory] = true;
            $directory = dirname($directory);
        }
    };
    foreach ($manifest['directories'] as $directory) {
        requireStage(is_string($directory) && relativeStagePath($directory)
            && (str_starts_with($directory, 'vendor/') || $directory === 'vendor'
                || str_starts_with($directory, 'public/build/') || $directory === 'public/build'),
            'Unexpected input directory.');
        if ($copy) {
            requireStage(is_dir($source.'/'.$directory) && realpath($source.'/'.$directory) === $source.'/'.$directory, 'Redirected source directory.');
        }
        $recordDirectory($directory);
        stageDirectory($stage, $directory, $copy);
    }
    foreach ($manifest['files'] as $entry) {
        $path = $entry['path'] ?? null;
        $hash = $entry['sha256'] ?? null;
        requireStage(is_string($path) && relativeStagePath($path)
            && is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash) === 1
            && ! isset($expected[$path]), 'Invalid or duplicate input file.');
        // Runtime placeholders may be tracked, but never actual runtime data.
        requireStage(! str_starts_with($path, 'storage/') || basename($path) === '.gitignore', 'Runtime data in input manifest.');
        $expected[$path] = $hash;
        $input = $source.'/'.$path;
        $output = $stage.'/'.$path;
        $parent = dirname($path);
        if ($parent !== '.') {
            $recordDirectory($parent);
            stageDirectory($stage, $parent, $copy);
        }
        if ($copy) {
            requireStage(is_file($input) && realpath($input) === $input, 'Redirected or missing source file.');
            // Verify the actual copied bytes against the independently hashed
            // host manifest, not just against a second read of the source.
            requireStage(! file_exists($output) && ! is_link($output) && copy($input, $output), 'Cannot copy input file.');
            requireStage(chmod($output, 0644 | (fileperms($input) & 0111)), 'Cannot preserve executable bits.');
        }
        requireStage(is_file($output) && realpath($output) === $output && hash_file('sha256', $output) === $hash, 'Staged source byte mismatch.');
    }
    foreach (['artisan', 'composer.lock', 'package-lock.json', 'vendor/autoload.php', 'public/build/manifest.json',
        'resources/views/filament/generated/analytics-world-map.blade.php'] as $required) {
        requireStage(isset($expected[$required]), 'Missing mandatory comparison input.');
    }
    $recordDirectory($runtime);
    stageDirectory($stage, $runtime, $copy);
    requireStage(scandir($stage.'/'.$runtime) === ['.', '..'], 'Runtime mountpoint is not empty.');

    // Verify the exact file set, including unexpected or redirected entries.
    $actual = [];
    $actualDirectories = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($iterator as $item) {
        requireStage(! $item->isLink() && ($item->isDir() || $item->isFile()), 'Unexpected staged entry.');
        $relative = substr($item->getPathname(), strlen($stage) + 1);
        if ($item->isFile()) {
            $actual[] = $relative;
        } else {
            $actualDirectories[] = $relative;
        }
    }
    sort($actual, SORT_STRING);
    $expectedPaths = array_keys($expected);
    sort($expectedPaths, SORT_STRING);
    requireStage($actual === $expectedPaths, 'Staged file set differs from manifest.');
    sort($actualDirectories, SORT_STRING);
    $expectedDirectoryPaths = array_keys($expectedDirectories);
    sort($expectedDirectoryPaths, SORT_STRING);
    requireStage($actualDirectories === $expectedDirectoryPaths, 'Staged directory set differs from manifest.');

    return [
        'candidate' => $manifest['candidate'],
        'manifest_sha256' => hash_file('sha256', $manifestFile),
        'files' => count($expected),
    ];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        requireStage($argc === 3 && in_array($argv[1], ['copy', 'verify'], true), 'Invalid staging command.');
        echo json_encode(verifyNavigationStage(
            '/qualification-source',
            '/qualification-stage',
            '/qualification-inputs/navigation-inputs.json',
            $argv[2],
            $argv[1] === 'copy',
        ), JSON_THROW_ON_ERROR).PHP_EOL;
    } catch (Throwable) {
        // Do not dump paths or contents from a failed staging input.
        fwrite(STDERR, "Navigation source staging verification failed.\n");
        exit(1);
    }
}
