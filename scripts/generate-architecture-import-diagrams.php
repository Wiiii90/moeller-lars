<?php

declare(strict_types=1);

/**
 * Deterministic class/module import diagrams from the native PHP symbol inventory.
 * No Laravel bootstrap, database, external network or CI.
 */
$root = dirname(__DIR__);
$mode = $argv[1] ?? '--summary';
if (count($argv) > 2 || ! in_array($mode, ['--summary', '--write', '--check'], true)) {
    fwrite(STDERR, "Usage: php scripts/generate-architecture-import-diagrams.php [--write|--check]\n");
    exit(2);
}
$input = file_get_contents($root.'/docs/architecture/generated/php-symbols.json');
if (! is_string($input)) {
    throw new RuntimeException('Missing native PHP symbol inventory');
}
$data = json_decode($input, true, 512, JSON_THROW_ON_ERROR);
if (($data['format'] ?? null) !== 'php-symbol-inventory-v1') {
    throw new RuntimeException('Wrong source format');
}
$records = $data['php_files'] ?? [];
if (count($records) !== ($data['counts']['application_php_files'] ?? -1)) {
    throw new RuntimeException('Native inventory count mismatch');
}
$owners = [];
$modules = [];
$types = [];
foreach ($records as $record) {
    $path = $record['path'];
    if (! is_string($path) || ! str_starts_with($path, 'app/') || ! str_ends_with($path, '.php') || isset($owners[$path])) {
        throw new RuntimeException('Invalid/duplicate source path');
    }
    if (count($record['types']) !== 1) {
        throw new RuntimeException("Ambiguous source: {$path}");
    }
    $fqn = strtolower($record['types'][0]['fqn']);
    if (isset($types[$fqn])) {
        throw new RuntimeException("Duplicate declared type: {$fqn}");
    }
    $types[$fqn] = $path;
    $parts = explode('/', $path);
    $module = $parts[1] === 'Domain' ? implode('/', array_slice($parts, 1, 2)) : $parts[1];
    $owners[$path] = $module;
    $modules[$module][] = $path;
}

/**
 * Expand namespace-scope use expressions from the native tokenizer.
 * Function/constant imports are not type edges. Alias names do not change targets.
 *
 * @return list<string>
 */
function importedTypes(string $expression): array
{
    if (preg_match('/^(function|const)\s/i', $expression)) {
        return [];
    }
    $prefix = '';
    if (preg_match('/^([^{}]+)\{([^{}]+)\}$/', $expression, $group)) {
        $prefix = rtrim(trim($group[1]), '\\').'\\';
        $expression = rtrim(trim($group[2]), ',');
    }
    $targets = [];
    foreach (explode(',', $expression) as $part) {
        $part = trim($part);
        if (preg_match('/^(function|const)\s/i', $part)) {
            continue;
        }
        $names = preg_split('/\s+as\s+/i', $part);
        $target = ltrim($prefix.trim($names[0]), '\\');
        if (count($names) > 2 || $target === '') {
            throw new RuntimeException("Unsupported import expression: {$part}");
        }
        foreach (explode('\\', $target) as $segment) {
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $segment)) {
                throw new RuntimeException("Unsupported type import: {$target}");
            }
        }
        $targets[] = $target;
    }

    return $targets;
}

ksort($modules, SORT_STRING);
$groupEdges = array_fill_keys(array_keys($modules), []);
$unresolved = [];
$crossImports = [];
$edgeCount = 0;
foreach ($records as $record) {
    $from = $record['path'];
    foreach ($record['imports'] as $expression) {
        foreach (importedTypes($expression) as $target) {
            if (! str_starts_with(strtolower($target), 'app\\')) {
                continue;
            }
            $to = $types[strtolower($target)] ?? null;
            if ($to === null) {
                // A namespace alias can be legitimate; do not fabricate a type edge.
                $unresolved[] = ['source' => $from, 'import' => $target];

                continue;
            }
            $fromModule = $owners[$from];
            $toModule = $owners[$to];
            $groupEdges[$fromModule][] = ['from' => $from, 'to' => $to];
            $edgeCount++;
            if ($fromModule !== $toModule) {
                $crossImports[$fromModule][$toModule] = ($crossImports[$fromModule][$toModule] ?? 0) + 1;
            }
        }
    }
}
$output = $root.'/docs/architecture/generated/class-imports';
$files = [];
foreach ($modules as $module => $locals) {
    $related = $locals;
    foreach ($groupEdges[$module] as $edge) {
        $related[] = $edge['to'];
    }
    $related = array_values(array_unique($related));
    sort($related, SORT_STRING);
    $ids = array_combine($related, array_map(static fn (int $n): string => 'T'.$n, range(1, count($related))));
    $lines = [
        '%% Import declarations only. No implied runtime calls, object instances or method invocations.',
        'flowchart LR',
    ];
    foreach ($related as $path) {
        $label = str_replace('"', "'", substr($path, 4, -4));
        $lines[] = '    '.$ids[$path].'["'.$label.'"]';
    }
    $edges = $groupEdges[$module];
    usort($edges, static fn (array $a, array $b): int => [$a['from'], $a['to']] <=> [$b['from'], $b['to']]);
    foreach ($edges as $edge) {
        $lines[] = '    '.$ids[$edge['from']].' -->|import| '.$ids[$edge['to']];
    }
    $filename = strtolower(str_replace('/', '-', $module)).'.mmd';
    $files[$filename] = implode("\n", $lines)."\n";
}
foreach ($files as $filename => $content) {
    $path = $output.'/'.$filename;
    if ($mode === '--write') {
        if (! is_dir($output) && ! mkdir($output, 0775, true) && ! is_dir($output)) {
            throw new RuntimeException('Cannot create output');
        }
        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException("Cannot write {$filename}");
        }
    } elseif ($mode === '--check' && (! is_file($path) || file_get_contents($path) !== $content)) {
        fwrite(STDERR, "Missing/stale diagram: {$filename}\n");
        exit(1);
    }
}
if ($mode === '--check') {
    foreach (glob($output.'/*.mmd') ?: [] as $path) {
        if (! isset($files[basename($path)])) {
            fwrite(STDERR, 'Unexpected diagram: '.basename($path)."\n");
            exit(1);
        }
    }
}
// The existing aggregate diagram is another view of these same current edges.
$moduleIds = array_combine(array_keys($modules), array_map(static fn (int $n): string => 'M'.$n, range(1, count($modules))));
$aggregate = ['%% Import declarations only; NOT actual runtime calls, invocations or instantiated dependencies.', 'flowchart LR'];
foreach ($moduleIds as $module => $id) {
    $aggregate[] = '    '.$id.'["'.$module.'"]';
}
ksort($crossImports, SORT_STRING);
foreach ($crossImports as $from => $targets) {
    ksort($targets, SORT_STRING);
    foreach ($targets as $to => $count) {
        $aggregate[] = '    '.$moduleIds[$from].' -->|'.$count.' imports| '.$moduleIds[$to];
    }
}
$aggregateContent = implode("\n", $aggregate)."\n";
$aggregatePath = $root.'/docs/architecture/generated/app-module-imports.mmd';
if ($mode === '--write') {
    if (file_put_contents($aggregatePath, $aggregateContent) === false) {
        throw new RuntimeException('Cannot write module import diagram');
    }
} elseif ($mode === '--check' && (! is_file($aggregatePath) || file_get_contents($aggregatePath) !== $aggregateContent)) {
    fwrite(STDERR, "Missing/stale aggregate module import diagram\n");
    exit(1);
}
echo json_encode(['source_files' => count($owners), 'import_edges' => $edgeCount,
    'module_diagrams' => count($files), 'unresolved_app_imports' => $unresolved], JSON_THROW_ON_ERROR)."\n";
