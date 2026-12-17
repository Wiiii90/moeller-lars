import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import http from 'node:http';
import { once } from 'node:events';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { measureGet } from '../Support/navigation-timing-probe.mjs';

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
    const keys = ['resources/css/admin.css', 'resources/js/app.js', 'resources/js/admin-viz.js', 'resources/js/admin-password-tools.js', 'resources/js/artist-rich-image.js', 'resources/js/artist-rich-spacing.js', 'resources/js/artist-rich-social-icon.js', 'resources/js/artist-rich-video.js'];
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
    assert.equal(Object.keys(JSON.parse(valid.stdout).outputs).length, keys.length);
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

test('navigation evidence separates response, body and deadline without following redirects or leaking credentials', async () => {
    const seen = [];
    const server = http.createServer((request, response) => {
        seen.push({
            path: request.url,
            tag: request.headers['x-qualification-probe'],
            cookie: request.headers.cookie,
            navigate: request.headers['x-livewire-navigate'],
        });
        if (request.url === '/redirect') {
            response.writeHead(302, { Location: '/never' });
            response.end();
        } else if (request.url === '/deadline') {
            // Keep the request open; the actual client deadline must abort it.
        } else if (request.url === '/partial') {
            response.writeHead(200, { 'Content-Length': 100 });
            response.flushHeaders();
            response.write('partial');
            setTimeout(() => response.destroy(), 10);
        } else if (request.url === '/body-deadline') {
            response.writeHead(200, { 'Content-Length': 100 });
            response.flushHeaders();
        } else {
            response.writeHead(200);
            response.flushHeaders();
            response.end('synthetic response');
        }
    });
    server.listen(0, '127.0.0.1');
    await once(server, 'listening');
    try {
        const origin = 'http://127.0.0.1:' + server.address().port;
        const request = (pathname, authenticated, tag = 'pages-first', limit = 1000) =>
            measureGet(origin, { pathname, authenticated }, tag, 'fixture=secret', limit);
        const admin = await request('/admin/pages', true);
        assert.equal(admin.outcome, 'complete');
        assert.equal(admin.status, 200);
        assert.ok(admin.ttfb_ms >= 0 && admin.elapsed_ms >= admin.ttfb_ms);
        assert.equal(seen.at(-1).cookie, 'fixture=secret');
        assert.equal(seen.at(-1).tag, 'pages-first');
        assert.equal(seen.at(-1).navigate, undefined);
        assert.ok(!JSON.stringify(admin).includes('secret'));

        const publicPage = await request('/artworks/browser-artwork-1', false, 'artwork-first');
        assert.equal(publicPage.status, 200);
        assert.equal(seen.at(-1).cookie, undefined);
        assert.equal(seen.at(-1).navigate, '1');

        const redirect = await request('/redirect', true);
        assert.equal(redirect.status, 302);
        assert.equal(redirect.outcome, 'complete');
        assert.ok(!seen.some(item => item.path === '/never'));

        const deadline = await request('/deadline', false, 'artwork-repeat', 250);
        assert.equal(deadline.outcome, 'deadline');
        assert.equal(deadline.status, null);
        assert.equal(deadline.ttfb_ms, null);

        const partial = await request('/partial', false);
        assert.equal(partial.outcome, 'body_error');
        assert.equal(partial.status, 200);
        assert.notEqual(partial.ttfb_ms, null);

        const bodyDeadline = await request('/body-deadline', false, 'artwork-repeat', 250);
        assert.equal(bodyDeadline.outcome, 'deadline');
        assert.equal(bodyDeadline.status, 200);
        assert.notEqual(bodyDeadline.ttfb_ms, null);
    } finally {
        const closed = once(server, 'close');
        server.close();
        server.closeAllConnections();
        await closed;
    }
});

test('navigation comparison fingerprints complete prepared inputs without copying ignored runtime', () => fixture((root, write) => {
    const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8' });
    const asset = 'public/js/filament/support/support.js';
    const vendor = 'vendor/filament/support/dist/support.js';
    const map = 'resources/views/filament/generated/analytics-world-map.blade.php';
    const build = 'public/build/manifest.json';
    const secretRuntime = 'storage/framework/testing/concurrency-fixture/private.txt';
    const cache = 'bootstrap/cache/packages.php';
    write('.gitignore', '/vendor\n/public/build\n/public/hot\n/public/storage\n/.env*\n/storage/framework/testing/\n/bootstrap/cache/*.php\n' + map + '\n/app/local-secret.php\n');
    write('composer.lock', '{}');
    write('package-lock.json', '{}');
    write('artisan', 'source');
    write('app/Service.php', 'source');
    write(asset, 'published');
    write(vendor, 'published');
    write('vendor/autoload.php', 'autoload');
    write('vendor/example/lib.php', 'vendor implementation');
    fs.mkdirSync(path.join(root, 'vendor/example/empty'));
    write(build, 'manifest');
    write('public/build/assets/extra.js', 'build bytes');
    write(map, 'map');
    write(secretRuntime, 'private runtime');
    write(cache, 'ignored bootstrap cache');
    git('init', '-q');
    git('config', 'user.name', 'Synthetic qualification');
    git('config', 'user.email', 'synthetic@example.test');
    git('add', '.');
    git('commit', '-qm', 'Fixture');
    const sha = git('rev-parse', 'HEAD').trim();
    const check = () => run(root, sourceCheck, sha, '--navigation-inputs');
    const valid = check();
    assert.equal(valid.status, 0, valid.stderr);
    const manifest = JSON.parse(valid.stdout);
    assert.equal(manifest.candidate, sha);
    const files = Object.fromEntries(manifest.files.map(item => [item.path, item.sha256]));
    for (const name of [asset, vendor, build, map, 'app/Service.php', 'composer.lock',
        'package-lock.json', 'vendor/example/lib.php', 'public/build/assets/extra.js']) {
        assert.equal(files[name], createHash('sha256').update(fs.readFileSync(path.join(root, name))).digest('hex'));
    }
    assert.ok(manifest.directories.includes('vendor/example/empty'));
    assert.equal(files[secretRuntime], undefined);
    assert.equal(files[cache], undefined);
    assert.equal(check().stdout, valid.stdout);
    write('vendor/example/lib.php', 'changed');
    const changed = check();
    assert.equal(changed.status, 0, changed.stderr);
    assert.notEqual(changed.stdout, valid.stdout);
    write('vendor/example/lib.php', 'vendor implementation');
    write('public/build/assets/extra.js', 'changed');
    assert.notEqual(check().stdout, valid.stdout);
    write('public/build/assets/extra.js', 'build bytes');
    write('app/local-secret.php', 'unexpected ignored input');
    assert.notEqual(check().status, 0);
    fs.unlinkSync(path.join(root, 'app/local-secret.php'));
    write('.env.local', 'unexpected');
    assert.notEqual(check().status, 0);
    fs.unlinkSync(path.join(root, '.env.local'));
    write('public/hot', 'unexpected');
    assert.notEqual(check().status, 0);
    fs.unlinkSync(path.join(root, 'public/hot'));
    assert.equal(check().stdout, valid.stdout);
}));
