<?php

declare(strict_types=1);

// Correct Livewire's existing serializer, only in the separate Public CSP
// bundles. No second history cache, navigation listener or Admin bundle patch.
$root = dirname(__DIR__);
$lock = json_decode((string) file_get_contents($root.'/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
$packages = array_values(array_filter($lock['packages'], static fn (array $package): bool => $package['name'] === 'livewire/livewire'));
if (count($packages) !== 1 || $packages[0]['version'] !== 'v4.4.9') {
    throw new RuntimeException('Review the CSP history patch before upgrading Livewire.');
}

$serializer = <<<'JS'

  function serializeCspHistoryDocument() {
    const snapshot = document.documentElement.cloneNode(true);
    const sources = document.querySelectorAll('script,style,link');
    // Chromium deliberately hides connected nonce attributes from outerHTML.
    // Serialize the current document's actual nonce property on the detached
    // copy. Livewire normalizes fetched HTML against the response CSP; cached
    // snapshots must already contain the active document nonce.
    // Dynamically created styles (NProgress) may have a nonce property with
    // no reflected attribute at all; selecting [nonce] would miss them.
    snapshot.querySelectorAll('script,style,link').forEach((element, index) => {
      if (sources[index].nonce) element.setAttribute('nonce', sources[index].nonce);
    });
    // NProgress is transient navigation UI, not destination page state.
    snapshot.querySelector('#nprogress')?.remove();
    return snapshot.outerHTML;
  }

JS;

// Reviewed upstream v4.4.9 (4daad339bc7a572946d48efaf2955030c94daf80).
// Three callers: replace current history, save outgoing cache on popstate,
// and push a same-document fragment snapshot. All preserve the active document.
$bundles = [
    'livewire.csp.js' => ['prefix' => "(() => {\n", 'hash' => '1bb15d99e435d80f4e5c6d2b0dbf56bb9cdd78fad8eb160571c943d79fe035b2'],
    'livewire.csp.min.js' => ['prefix' => '(()=>{', 'hash' => '41e3639c8cf7ca3b8c273dbb26f8d0fbefde850918bf65b4b4f1b1313ee70a71'],
];
$updated = [];
foreach ($bundles as $name => $contract) {
    $path = $root.'/vendor/livewire/livewire/dist/'.$name;
    $current = file_get_contents($path);
    if ($current === false) {
        throw new RuntimeException('Missing Public Livewire bundle: '.$name);
    }
    $original = $current;
    if (substr_count($current, $serializer) === 1) {
        $original = str_replace($serializer, '', $original);
        $original = str_replace('serializeCspHistoryDocument()', 'document.documentElement.outerHTML', $original, $count);
        if ($count !== 3) {
            throw new RuntimeException('Unexpected patched history callers: '.$name);
        }
    }
    if (hash('sha256', $original) !== $contract['hash'] || ! str_starts_with($original, $contract['prefix']) || substr_count($original, 'document.documentElement.outerHTML') !== 3) {
        throw new RuntimeException('Public Livewire bundle differs from reviewed 4.4.9: '.$name);
    }
    $patched = str_replace('document.documentElement.outerHTML', 'serializeCspHistoryDocument()', $original);
    $patched = substr_replace($patched, $serializer, strlen($contract['prefix']), 0);
    $updated[$path] = $patched;
}
// Both public debug/production assets share Livewire's canonical cache version.
// Admin code remains byte-identical; its URL also receives a harmless cache bust.
$manifestPath = $root.'/vendor/livewire/livewire/dist/manifest.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
if (! is_array($manifest) || ! is_string($manifest['/livewire.js'] ?? null)) {
    throw new RuntimeException('Unexpected Public Livewire asset manifest.');
}
$manifest['/livewire.js'] = substr(hash('sha256', implode('', $updated)), 0, 8);
$manifestContent = json_encode($manifest, JSON_THROW_ON_ERROR);
foreach ($updated as $path => $content) {
    if (file_put_contents($path, $content) === false) {
        throw new RuntimeException('Could not write Public CSP history patch.');
    }
}
if (file_put_contents($manifestPath, $manifestContent) === false) {
    throw new RuntimeException('Could not write Livewire asset cache manifest.');
}
echo "Public Livewire CSP history serializer verified and patched.\n";
