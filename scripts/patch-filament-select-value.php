<?php

declare(strict_types=1);

// Native Filament fields render from PHP, not a Blade view override.
// Insert the shared closed-value fragment without changing the renderer.
$file = dirname(__DIR__).'/vendor/filament/forms/src/Components/Select.php';
$source = file_get_contents($file);
$anchor = '                        <?php if ($canSelectPlaceholder) { ?>';
$fragment = '                        <?= view(\'components.admin.select-value\')->render() ?>'."\n";
$patched = $fragment.$anchor;
$pristine = $source === false ? '' : str_replace($patched, $anchor, $source);

if (sha1('blob '.strlen($pristine)."\0".$pristine) !== '127ca147664666604dfaf344f33745313eddf0b9'
    || substr_count($pristine, $anchor) !== 1) {
    fwrite(STDERR, "Filament native Select source changed; review its shared value fragment before upgrading.\n");
    exit(1);
}

$updated = str_replace($anchor, $patched, $pristine);
if ($updated !== $source && file_put_contents($file, $updated) === false) {
    fwrite(STDERR, "Unable to install the shared Filament Select value fragment.\n");
    exit(1);
}
