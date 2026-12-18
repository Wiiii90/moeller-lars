<?php

declare(strict_types=1);

// All native OTP digits need the caller's password-manager hints. Filament
// v5.12.1 forwards extra input attributes only to the first digit.
$file = dirname(__DIR__).'/vendor/filament/forms/src/Components/OneTimeCodeInput.php';
$source = file_get_contents($file);
$anchor = '$inputAttributes->only([\'aria-describedby\', \'aria-invalid\'])';
$replacement = '$inputAttributes->only([\'aria-describedby\', \'aria-invalid\', \'data-1p-ignore\', \'data-bwignore\', \'data-lpignore\'])';
$pristine = $source === false ? '' : str_replace($replacement, $anchor, $source);

if (sha1('blob '.strlen($pristine)."\0".$pristine) !== 'd8f1bf18e958888ccf8ac645213423a7bf151262'
    || substr_count($pristine, $anchor) !== 1) {
    fwrite(STDERR, "Filament native OTP source changed; review its code input attributes before upgrading.\n");
    exit(1);
}

$updated = str_replace($anchor, $replacement, $pristine);
if ($updated !== $source && file_put_contents($file, $updated) === false) {
    fwrite(STDERR, "Unable to install the shared Filament OTP input attributes.\n");
    exit(1);
}
