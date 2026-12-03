import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';

const root = fs.realpathSync(process.cwd());
const candidate = process.argv[2];
assert(/^[0-9a-f]{40}$/.test(candidate ?? ''), 'Expected the approved full Git SHA');
const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8', maxBuffer: 16 * 1024 * 1024 });
const names = (...args) => git(...args).split('\0').filter(Boolean);
assert(path.relative(root, fs.realpathSync(git('rev-parse', '--show-toplevel').trim())) === '', 'Wrong checkout root');
assert(git('rev-parse', 'HEAD').trim() === candidate, 'Approved Git SHA changed');
for (const file of ['.env', '.env.testing']) {
    assert(!fs.lstatSync(path.join(root, file), { throwIfNoEntry: false }), 'Unexpected root environment file: ' + file);
}
assert(!git('diff', '--cached', '--name-only', 'HEAD', '--').trim(), 'Unexpected staged changes');
assert(!git('diff', '--summary', 'HEAD', '--').trim(), 'Unexpected tracked structural or mode changes');
assert(names('ls-files', '-z', '--others', '--exclude-standard').length === 0, 'Unexpected untracked source');
const prefixes = ['public/js/filament', 'public/css/filament', 'public/fonts/filament'];
const assets = names('ls-files', '-z', '--', ...prefixes).sort();
const allowed = new Set(assets);
const changed = names('diff', '--name-only', '-z', '--no-renames', 'HEAD', '--');
assert(changed.every(file => allowed.has(file)), 'Unexpected tracked source changes: ' + changed.filter(file => !allowed.has(file)).join(', '));
assert(assets.length > 0, 'No tracked Filament output to verify');

function file(relative) {
    const absolute = path.resolve(root, relative);
    const local = path.relative(root, absolute);
    assert(local && local !== '..' && !local.startsWith('..' + path.sep) && !path.isAbsolute(local), 'File outside checkout');
    assert(fs.lstatSync(absolute).isFile() && path.relative(absolute, fs.realpathSync(absolute)) === '', 'Missing or redirected file: ' + relative);
    return absolute;
}
function digest(relative) {
    return createHash('sha256').update(fs.readFileSync(file(relative))).digest('hex');
}
function* walk(directory) {
    for (const entry of fs.readdirSync(directory, { withFileTypes: true }).sort((a, b) => a.name.localeCompare(b.name))) {
        const absolute = path.join(directory, entry.name);
        if (entry.isDirectory()) yield* walk(absolute);
        else if (entry.isFile()) yield absolute;
    }
}
const published = {};
for (const pkg of [...new Set(assets.map(name => name.split('/')[3]))].sort()) {
    const targets = assets.filter(name => name.split('/')[3] === pkg);
    const vendor = path.join(root, 'vendor', 'filament', pkg);
    assert(fs.lstatSync(vendor).isDirectory() && path.relative(vendor, fs.realpathSync(vendor)) === '', 'Missing locked vendor package: ' + pkg);
    const sizes = new Set(targets.map(name => fs.statSync(file(name)).size));
    const matches = new Map();
    for (const absolute of walk(vendor)) {
        if (!sizes.has(fs.statSync(absolute).size)) continue;
        const relative = path.relative(root, absolute).split(path.sep).join('/');
        const hash = digest(relative);
        if (!matches.has(hash)) matches.set(hash, relative);
    }
    for (const name of targets) {
        const sha256 = digest(name);
        assert(matches.has(sha256), 'Published asset does not match prepared vendor package: ' + name);
        published[name] = { sha256, vendor: matches.get(sha256), candidate_blob: git('rev-parse', 'HEAD:' + name).trim() };
    }
}
const evidence = {
    candidate,
    composer_lock_sha256: digest('composer.lock'),
    package_lock_sha256: digest('package-lock.json'),
    published,
};

if (process.argv[3] === '--navigation-inputs') {
    // Comparison only. Include every tracked byte and the complete prepared
    // vendor/build trees, not just package versions or published filenames.
    // Never copy .git, node_modules, ignored runtime, env files or backups.
    assert(process.argv.length === 4, 'Unexpected comparison arguments');
    for (const entry of fs.readdirSync(root)) {
        assert(entry === '.env.example' || !/^\.env(?:\.|$)/i.test(entry), 'Unexpected root environment file');
    }
    const generatedMap = 'resources/views/filament/generated/analytics-world-map.blade.php';
    const paths = new Set(names('ls-files', '-z', '--'));
    const directories = new Set();
    function collect(relative) {
        const absolute = path.resolve(root, relative);
        assert(path.relative(absolute, fs.realpathSync(absolute)) === '', 'Redirected comparison input');
        const info = fs.lstatSync(absolute);
        if (info.isDirectory()) {
            directories.add(relative);
            for (const entry of fs.readdirSync(absolute)) collect(relative + '/' + entry);
        } else {
            assert(info.isFile(), 'Nonregular comparison input');
            paths.add(relative);
        }
    }
    collect('vendor');
    collect('public/build');
    paths.add(generatedMap);

    // Unexpected ignored files visible to HTTP/PHP must not silently differ
    // between the arms. The existing runner overrides Laravel cache paths.
    const cacheFiles = new Set(['bootstrap/cache/packages.php', 'bootstrap/cache/services.php',
        'bootstrap/cache/config.php', 'bootstrap/cache/events.php', 'bootstrap/cache/routes-v7.php']);
    const ignored = names('ls-files', '-z', '--others', '--ignored', '--exclude-standard', '--',
        'app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes');
    assert(ignored.every(name => paths.has(name) || cacheFiles.has(name)), 'Unexpected ignored application input');
    for (const relative of ['public/hot', 'public/storage', 'storage/framework/maintenance.php']) {
        assert(!fs.lstatSync(path.join(root, relative), { throwIfNoEntry: false }), 'Unexpected public runtime path');
    }
    const files = [...paths].sort().map(relative => {
        assert(!relative.split('/').some(part => part === '' || part === '.' || part === '..')
            && !/[\\\x00-\x1f\x7f]/.test(relative), 'Unsafe comparison input path');
        assert(relative === '.env.example' || !/^\.env(?:\.|$)/i.test(relative), 'Environment file in comparison input');
        return { path: relative, sha256: digest(relative) };
    });
    console.log(JSON.stringify({ format: 'navigation-inputs-v1', candidate, directories: [...directories].sort(), files }));
} else {
    assert(process.argv.length === 3, 'Unexpected source verification arguments');
    console.log(JSON.stringify(evidence));
}
