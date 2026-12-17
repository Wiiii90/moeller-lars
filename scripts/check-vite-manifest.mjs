import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';

const root = fs.realpathSync('public/build');
const manifestPath = path.join(root, 'manifest.json');
const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
assert(manifest && typeof manifest === 'object' && !Array.isArray(manifest), 'Invalid Vite manifest');

// The entry keys are the Laravel/Filament consumer contract, not CSS partials.
const required = {
    'resources/css/admin.css': '.css',
    'resources/js/app.js': '.js',
    'resources/js/admin-viz.js': '.js',
    'resources/js/admin-password-tools.js': '.js',
    'resources/js/artist-rich-image.js': '.js',
    'resources/js/artist-rich-spacing.js': '.js',
    'resources/js/artist-rich-social-icon.js': '.js',
    'resources/js/artist-rich-video.js': '.js',
};
const outputs = new Map();
function digest(file) {
    return createHash('sha256').update(fs.readFileSync(file)).digest('hex');
}
function output(file) {
    assert(typeof file === 'string' && file.length && !path.isAbsolute(file), 'Invalid Vite output path');
    const expected = path.resolve(root, file);
    const resolved = fs.realpathSync(expected);
    const relative = path.relative(root, resolved);
    assert(relative && relative !== '..' && !relative.startsWith('..' + path.sep) && !path.isAbsolute(relative), 'Vite output escapes build root: ' + file);
    assert(path.relative(expected, resolved) === '' && fs.lstatSync(expected).isFile(), 'Vite output must be a regular file: ' + file);
    const stat = fs.statSync(resolved);
    outputs.set(relative.split(path.sep).join('/'), digest(resolved));
    return stat;
}
for (const [key, extension] of Object.entries(required)) {
    assert(Object.hasOwn(manifest, key), 'Missing Vite entry: ' + key);
    const entry = manifest[key];
    assert(entry && typeof entry.file === 'string' && entry.file.endsWith(extension), 'Invalid Vite entry: ' + key);
    assert(output(entry.file).size > 0, 'Empty Vite entry: ' + key);
}
for (const [key, entry] of Object.entries(manifest)) {
    assert(entry && typeof entry === 'object', 'Invalid manifest record: ' + key);
    output(entry.file);
    for (const kind of ['css', 'assets', 'imports', 'dynamicImports']) {
        const values = entry[kind] ?? [];
        assert(Array.isArray(values), 'Invalid manifest ' + kind + ': ' + key);
        for (const value of values) {
            if (kind === 'imports' || kind === 'dynamicImports') {
                assert(typeof value === 'string' && Object.hasOwn(manifest, value), 'Missing imported manifest chunk: ' + value);
            } else {
                output(value);
            }
        }
    }
}
const map = 'resources/views/filament/generated/analytics-world-map.blade.php';
assert(fs.lstatSync(map).isFile() && fs.statSync(map).size > 0, 'Missing generated analytics map');
const evidence = {
    manifest_sha256: digest(manifestPath),
    analytics_map_sha256: digest(map),
    outputs: Object.fromEntries([...outputs].sort(([a], [b]) => a.localeCompare(b))),
};
console.log(process.argv.includes('--json') ? JSON.stringify(evidence) : `Verified ${Object.keys(required).length} canonical Vite entries, generated map and all referenced build outputs.`);
