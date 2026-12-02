import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';

const root = fs.realpathSync(process.cwd());
const candidate = process.argv[2];
assert(/^[0-9a-f]{40}$/.test(candidate ?? ''), 'Expected the approved full Git SHA');
const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8' });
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
console.log(JSON.stringify({
    candidate,
    composer_lock_sha256: digest('composer.lock'),
    package_lock_sha256: digest('package-lock.json'),
    published,
}));
