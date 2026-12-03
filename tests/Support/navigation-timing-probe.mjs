import assert from 'node:assert/strict';
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { performance } from 'node:perf_hooks';
import { fileURLToPath } from 'node:url';

// Standalone transport diagnostic, NOT browser acceptance. No redirects,
// retries, subresource traffic during measured GETs, or relaxed E2E limits.
const REQUEST_LIMIT_MS = 45_000;
const SESSION_LIMIT_MS = 90_000;
const TOTAL_GET_LIMIT_MS = 180_000;
const routes = [
    { name: 'pages', pathname: '/admin/pages', authenticated: true },
    { name: 'general', pathname: '/admin/general', authenticated: true },
    { name: 'artwork', pathname: '/artworks/browser-artwork-1', authenticated: false },
];

export function measureGet(origin, route, tag, cookie, limit) {
    return new Promise(resolve => {
        const started = performance.now();
        const signal = AbortSignal.timeout(limit);
        let status = null;
        let ttfb = null;
        let settled = false;
        const finish = outcome => {
            if (settled) return;
            settled = true;
            resolve({
                tag, status, outcome,
                ttfb_ms: ttfb,
                elapsed_ms: Math.round(performance.now() - started),
            });
        };
        const headers = { Accept: 'text/html', 'X-Qualification-Probe': tag };
        if (route.authenticated) headers.Cookie = cookie;
        else headers['X-Livewire-Navigate'] = '1'; // Match the locked Public SPA fetch contract.
        const request = http.get(new URL(route.pathname, origin), {
            headers, signal, agent: false,
        }, response => {
            status = response.statusCode;
            ttfb = Math.round(performance.now() - started);
            response.on('end', () => finish('complete'));
            response.on('aborted', () => finish(signal.aborted ? 'deadline' : 'body_error'));
            response.on('error', () => finish(signal.aborted ? 'deadline' : 'body_error'));
            response.resume();
        });
        request.on('error', () => finish(signal.aborted ? 'deadline' : 'transport_error'));
    });
}

async function main(output) {
    const report = {
        kind: 'isolated-navigation-diagnostic-v1',
        transport_limit_ms: REQUEST_LIMIT_MS,
        first_means: 'first tagged GET after readiness and real login, not cold OS or OPcache',
        sign_in: { elapsed_ms: null, completed: false },
        requests: [],
        complete: false,
    };
    let browser;
    let watchdog;
    try {
        assert(output);
        const origin = new URL(process.env.PLAYWRIGHT_BASE_URL);
        const database = process.env.PLAYWRIGHT_DATABASE_NAME;
        const runtime = process.env.MOELLER_LARS_QUALIFICATION_RUNTIME;
        assert.equal(origin.protocol, 'http:');
        assert.equal(origin.hostname, '127.0.0.1');
        assert(origin.port && origin.href === origin.origin + '/');
        assert.match(database, /^concurrency_[a-f0-9]{32}$/);
        assert.equal(process.env.PLAYWRIGHT_DATABASE_USER, database);
        assert.match(process.env.PLAYWRIGHT_DATABASE_CONTAINER, /^[a-f0-9]{64}$/);
        assert.equal(process.env.MOELLER_LARS_DISPOSABLE_TEST_DATABASE, '1');
        assert.equal(process.env.MOELLER_LARS_PERSISTENT_PREVIEW, '0');
        assert.equal(path.basename(runtime), 'concurrency-' + database.slice('concurrency_'.length));
        const fixture = path.resolve(runtime, 'storage/app/private/browser-public-media.json');
        assert.equal(path.resolve(process.env.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE), fixture);
        assert.equal(JSON.parse(fs.readFileSync(fixture, 'utf8')).gallery.artworks[0].url, routes[2].pathname);
        const loginStart = performance.now();
        try {
            const { chromium } = await import('@playwright/test');
            const { signIn } = await import('../browser/support/admin.mjs');
            browser = await chromium.launch({ timeout: 30_000 });
            const context = await browser.newContext({ baseURL: origin.origin });
            const page = await context.newPage();
            // The diagnostic's finite transport allowance is independent of
            // the unchanged 15s navigation and 10s action qualification limits.
            page.setDefaultNavigationTimeout(REQUEST_LIMIT_MS);
            page.setDefaultTimeout(REQUEST_LIMIT_MS);
            await Promise.race([
                signIn(page),
                new Promise((_, reject) => {
                    watchdog = setTimeout(() => reject(new Error('Diagnostic login deadline')), SESSION_LIMIT_MS);
                }),
            ]);
            clearTimeout(watchdog);
            const cookies = await context.cookies(origin.origin);
            const cookie = cookies.map(item => item.name + '=' + item.value).join('; ');
            assert(cookie);
            report.sign_in.completed = true;
            await browser.close();
            browser = undefined;
            report.sign_in.elapsed_ms = Math.round(performance.now() - loginStart);

            // Close the real browser to separate serial backend responses from
            // competing browser asset requests. Use the actual login cookie
            // only in memory and only for the two fixed Admin routes.
            const deadline = performance.now() + TOTAL_GET_LIMIT_MS;
            for (const route of routes) {
                for (const attempt of ['first', 'repeat']) {
                    const remaining = Math.floor(deadline - performance.now());
                    if (remaining <= 0) return;
                    const result = await measureGet(origin, route, route.name + '-' + attempt,
                        cookie, Math.min(REQUEST_LIMIT_MS, remaining));
                    report.requests.push(result);
                    // Do not add a second in-flight request after an unresolved
                    // backend deadline, or follow an authentication redirect.
                    if (result.outcome !== 'complete' || result.status !== 200) return;
                }
            }
            report.complete = report.requests.length === 6;
        } finally {
            clearTimeout(watchdog);
            if (report.sign_in.elapsed_ms === null) {
                report.sign_in.elapsed_ms = Math.round(performance.now() - loginStart);
            }
        }
    } catch {
        // Only fixed diagnostic state. Errors from Playwright or HTTP may
        // include credentials, cookies, URLs or response data.
        report.probe_error = true;
    } finally {
        if (browser) {
            try { await browser.close(); } catch { report.probe_error = true; }
        }
        fs.writeFileSync(output, JSON.stringify(report, null, 2), { flag: 'wx' });
        process.exitCode = report.complete && !report.probe_error ? 0 : 1;
    }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    await main(process.argv[2]);
}
