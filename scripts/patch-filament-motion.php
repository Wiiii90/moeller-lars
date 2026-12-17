<?php

declare(strict_types=1);

/**
 * Apply the project's interface-motion policy at Filament's original asset
 * owners before filament:upgrade publishes them. Review upstream changes when
 * updating these packages; never add a competing runtime animation layer.
 */
$root = dirname(__DIR__);
$lock = json_decode((string) file_get_contents($root.'/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
$versions = array_column($lock['packages'], 'version', 'name');
$assets = [
    [
        'filament/filament', 'dist/theme.css',
        'ce2e3e5cc5a2f49a1d556b1978167b56de0bec1d635c1f8e157d1762819bb225',
        '709eba79be862a1236ef1a42152628afdc9d393eaa88e11e9de7195248b0a3a7',
        [
            '@media (prefers-reduced-motion:reduce){*,:before,:after{scroll-behavior:auto!important;transition-duration:.01ms!important;animation-duration:.01ms!important;animation-iteration-count:1!important}}' => '',
            '@media (prefers-reduced-motion:no-preference){.fi-loading-indicator{animation:var(--animate-spin)}}' => '.fi-loading-indicator{animation:var(--animate-spin)}',
            '@media (prefers-reduced-motion:reduce){.fi-ta-content-loading{--loading-skeleton-animation:none}}' => '',
        ],
    ],
    [
        'filament/notifications', 'dist/index.js',
        '357ef8aeb52df612c73583ea18e697e8a46b4278fdfc21a5eef4e4f8629b1543',
        'edf5377fd7345f7dc5ef23b5da5e26e10036ffab66c329915606676d6a5e0962',
        ['window.matchMedia("(prefers-reduced-motion: reduce)").matches||' => ''],
    ],
];

$updates = [];
foreach ($assets as [$package, $artifact, $originalHash, $patchedHash, $replacements]) {
    $path = $root.'/vendor/'.$package.'/'.$artifact;
    $original = @file_get_contents($path);
    if (($versions[$package] ?? null) !== 'v5.12.1' || $original === false) {
        fwrite(STDERR, "Filament motion patch: missing or unsupported {$package}/{$artifact}. Review the installed distribution.\n");
        exit(1);
    }

    $hash = hash('sha256', $original);
    if ($hash === $patchedHash) {
        continue;
    }

    $patched = strtr($original, $replacements);
    if ($hash !== $originalHash || hash('sha256', $patched) !== $patchedHash) {
        fwrite(STDERR, "Filament motion patch: unreviewed bytes in {$package}/{$artifact}.\n");
        exit(1);
    }
    $updates[$path] = $patched;
}

foreach ($updates as $path => $patched) {
    if (file_put_contents($path, $patched, LOCK_EX) !== strlen($patched)) {
        fwrite(STDERR, "Filament motion patch: could not write {$path}.\n");
        exit(1);
    }
}

echo "Filament interface motion assets verified.\n";
