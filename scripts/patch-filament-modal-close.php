<?php

declare(strict_types=1);

/**
 * Filament's shared modal X uses the generic icon-button, which adds a
 * non-targeted loading state. In 5.7.6 it sets disabled; in 5.12.1
 * it sets aria-disabled and fi-disabled (which blocks pointer events).
 * A text-input blur starts native Edit autosave before the click reaches X.
 *
 * Scope this one native button to its own unmount calls. Do not intercept
 * clicks, change autosave, or install a second modal lifecycle. Fail closed
 * whenever the pinned vendor source no longer matches.
 */
$root = dirname(__DIR__);
$lock = json_decode((string) file_get_contents($root.'/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
$packages = array_values(array_filter(
    $lock['packages'] ?? [],
    static fn (array $package): bool => ($package['name'] ?? null) === 'filament/support',
));

// Both reviewed distributions have the same close-button and target contract.
// The old version remains usable while the staged lock update is pending.
$reviewed = [
    'v5.7.6' => ['300c6108dfaab0eddce15e600c473ba1ce90d943', 'ed84c0b5659330ba4bea6e86273431dd49b055fe'],
    'v5.12.1' => ['9848c2b996ad3dee7d5956a71ec7bb8f9637a9b0', '336b751f09eae861a2a2d22fed9d62e13f5bce9a'],
];

if (count($packages) !== 1 || ! isset($reviewed[$packages[0]['version']])) {
    fwrite(STDERR, "Filament modal close patch: unsupported filament/support version. Review upstream modal and icon-button.\n");
    exit(1);
}

[$modalBlob, $iconButtonBlob] = $reviewed[$packages[0]['version']];
$views = $root.'/vendor/filament/support/resources/views/components';
$view = $views.'/modal/index.blade.php';
$iconButton = @file_get_contents($views.'/icon-button.blade.php');
$gitBlob = static fn (string $bytes): string => sha1('blob '.strlen($bytes)."\0".$bytes);

if ($iconButton === false || $gitBlob($iconButton) !== $iconButtonBlob) {
    fwrite(STDERR, "Filament modal close patch: unreviewed vendor icon-button source; refusing patch.\n");
    exit(1);
}

$content = @file_get_contents($view);
if ($content === false) {
    fwrite(STDERR, "Filament modal close patch: missing vendor modal view: {$view}\n");
    exit(1);
}

$original = <<<'BLADE'
                            :x-on:click="$closeEventHandler"
                            class="fi-modal-close-btn"
BLADE;

$replacement = <<<'BLADE'
                            :x-on:click="$closeEventHandler"
                            wire:target="unmountAction,unmountFormComponentAction"
                            class="fi-modal-close-btn"
BLADE;

$alreadyPatched = substr_count($content, $replacement) === 1 && ! str_contains($content, $original);
$pristine = $alreadyPatched ? str_replace($replacement, $original, $content) : $content;

if ($gitBlob($pristine) !== $modalBlob) {
    fwrite(STDERR, "Filament modal close patch: unreviewed vendor modal bytes; refusing patch.\n");
    exit(1);
}

if ($alreadyPatched) {
    echo "Filament modal close button already scoped to unmount actions.\n";
    exit(0);
}

if (substr_count($content, $original) !== 1 || str_contains($content, $replacement)) {
    fwrite(STDERR, "Filament modal close patch: unreviewed vendor modal source; refusing patch.\n");
    exit(1);
}

$updated = str_replace($original, $replacement, $content, $count);
if ($count !== 1 || file_put_contents($view, $updated) === false) {
    fwrite(STDERR, "Filament modal close patch: unable to update the canonical vendor view.\n");
    exit(1);
}

echo "Filament modal close button scoped to its own unmount actions.\n";
