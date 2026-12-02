import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const sourceCheck = fileURLToPath(new URL('../Support/qualification-source.mjs', import.meta.url));
const manifestCheck = fileURLToPath(new URL('../../scripts/check-vite-manifest.mjs', import.meta.url));
function fixture(callback) {
    const root = fs.mkdtempSync(path.join(os.tmpdir(), 'moeller-qualification-'));
    const write = (relative, content) => {
        const filename = path.join(root, relative);
        fs.mkdirSync(path.dirname(filename), { recursive: true });
        fs.writeFileSync(filename, content);
    };
    try { callback(root, write); } finally { fs.rmSync(root, { recursive: true, force: true }); }
}
function run(root, script, ...args) {
    return spawnSync(process.execPath, [script, ...args], { cwd: root, encoding: 'utf8' });
}

test('qualification source accepts only exact vendor-generated changes, not unrelated source or staged files', () => fixture((root, write) => {
    const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8' });
    const asset = 'public/js/filament/support/support.js';
    const vendor = 'vendor/filament/support/dist/support.js';
    write('.gitignore', '/vendor\n.env\n.env.testing\n');
    write('composer.lock', '{}');
    write('package-lock.json', '{}');
    write('app.php', 'source');
    write(asset, 'original');
    write(vendor, 'original');
    git('init', '-q');
    git('config', 'user.name', 'Synthetic qualification');
    git('config', 'user.email', 'synthetic@example.test');
    git('add', '.');
    git('commit', '-qm', 'Fixture');
    const sha = git('rev-parse', 'HEAD').trim();
    assert.equal(run(root, sourceCheck, sha).status, 0);
    write(asset, 'generated patch');
    write(vendor, 'generated patch');
    const prepared = run(root, sourceCheck, sha);
    assert.equal(prepared.status, 0, prepared.stderr);
    assert.equal(JSON.parse(prepared.stdout).published[asset].vendor, vendor);
    write(vendor, 'different');
    assert.notEqual(run(root, sourceCheck, sha).status, 0);
    write(vendor, 'generated patch');
    write('app.php', 'unexpected');
    assert.notEqual(run(root, sourceCheck, sha).status, 0);
    write('app.php', 'source');
    git('add', asset);
    assert.notEqual(run(root, sourceCheck, sha).status, 0);
    git('reset', '-q', 'HEAD', '--', asset);
    write('untracked.php', 'unexpected');
    assert.notEqual(run(root, sourceCheck, sha).status, 0);
    fs.unlinkSync(path.join(root, 'untracked.php'));
    write('.env', '');
    assert.notEqual(run(root, sourceCheck, sha).status, 0);
    fs.unlinkSync(path.join(root, '.env'));
    assert.equal(run(root, sourceCheck, sha).stdout, prepared.stdout);
}));

test('Vite evidence verifies canonical entries, referenced files, containment and generated map', () => fixture((root, write) => {
    const keys = ['resources/css/admin.css', 'resources/js/app.js', 'resources/js/admin-viz.js', 'resources/js/admin-password-tools.js', 'resources/js/artist-rich-image.js', 'resources/js/artist-rich-spacing.js'];
    const manifest = Object.fromEntries(keys.map((key, index) => {
        const file = 'assets/entry-' + index + (index === 0 ? '.css' : '.js');
        write('public/build/' + file, 'content ' + index);
        return [key, { file }];
    }));
    const map = 'resources/views/filament/generated/analytics-world-map.blade.php';
    const manifestPath = 'public/build/manifest.json';
    write(map, 'generated map');
    const check = () => { write(manifestPath, JSON.stringify(manifest)); return run(root, manifestCheck, '--json'); };
    const valid = check();
    assert.equal(valid.status, 0, valid.stderr);
    assert.equal(Object.keys(JSON.parse(valid.stdout).outputs).length, 6);
    const admin = manifest[keys[0]];
    delete manifest[keys[0]];
    assert.notEqual(check().status, 0);
    manifest[keys[0]] = admin;
    write('public/build/' + admin.file, '');
    assert.notEqual(check().status, 0);
    write('public/build/' + admin.file, 'content 0');
    fs.unlinkSync(path.join(root, 'public/build/' + admin.file));
    assert.notEqual(check().status, 0);
    write('public/build/' + admin.file, 'content 0');
    manifest[keys[1]].imports = ['missing'];
    assert.notEqual(check().status, 0);
    delete manifest[keys[1]].imports;
    manifest[keys[1]].css = 'not-an-array';
    assert.notEqual(check().status, 0);
    delete manifest[keys[1]].css;
    write('public/outside.css', 'outside');
    manifest[keys[1]].css = ['../outside.css'];
    assert.notEqual(check().status, 0);
    delete manifest[keys[1]].css;
    fs.unlinkSync(path.join(root, map));
    assert.notEqual(check().status, 0);
    write(map, 'generated map');
    assert.equal(check().status, 0);
}));
