import { expect, test } from '@playwright/test';

// Requires BrowserProfilingSeeder on the disposable database. The pair of
// published public Custom Pages is committed by that seeder, never by this test.
test('public CSP authorizes real styles and scripts across SPA navigation and back/forward', async ({ page }) => {
    await page.addInitScript(() => {
        window.__publicCspViolations = [];
        document.addEventListener('securitypolicyviolation', (event) => {
            window.__publicCspViolations.push({
                directive: event.effectiveDirective, blocked: event.blockedURI,
                source: event.sourceFile, line: event.lineNumber, sample: event.sample,
                stage: window.__publicNavigationStage ?? 'initial',
            });
        });
    });
    const errors = [];
    const failedAssets = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('requestfailed', (request) => {
        if (['script', 'stylesheet'].includes(request.resourceType())) failedAssets.push(request.url());
    });
    page.on('response', (response) => {
        if (['script', 'stylesheet'].includes(response.request().resourceType()) && response.status() >= 400) {
            failedAssets.push(`${response.status()} ${response.url()}`);
        }
    });
    const firstResponse = await page.goto('/browser-public-spa-1');
    expect(firstResponse.status()).toBe(200);
    // Laravel/Vite emits tracked tags, but hashed filenames alone cannot
    // invalidate a Livewire session on rebuild. The shared manifest query
    // makes JS and CSS change atomically and works for Admin's SPA too.
    const trackedBuild = await page.locator('[data-navigate-track]').evaluateAll(elements =>
        elements
            .filter(element => (element.getAttribute('src') || element.getAttribute('href') || '').includes('/build/'))
            .map(element => ({ tag: element.tagName, url: element.src || element.href })));
    expect(trackedBuild.length).toBeGreaterThan(0);
    for (const asset of trackedBuild) {
        const address = new URL(asset.url);
        expect(address.searchParams.get('id')).toMatch(/^[a-f0-9]{32}$/);
    }
    expect(new Set(trackedBuild.map(asset => new URL(asset.url).searchParams.get('id'))).size).toBe(1);
    const initialNonce = await publicCspNonce(firstResponse);
    await expect(page.locator('#content')).toContainText('Public SPA content 1');
    const firstWidth = await authorizedPublicStyles(page, initialNonce);
    await expect.poll(() => page.evaluate(() => typeof window.Livewire?.navigate)).toBe('function');
    const states = [await publicStyleState(page, 'initial', initialNonce)];

    const secondLink = page.locator('[data-site-navigation] a[href$="/browser-public-spa-2"]').first();
    await expect(secondLink).toBeVisible();
    await expect(secondLink).toHaveAttribute('wire:navigate', '');

    // A full HTTP navigation destroys window properties; a Livewire navigate
    // keeps this document and swaps its page content in place.
    await page.evaluate(() => { window.__spaDocumentIdentity = 'retained'; });

    const nextResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/browser-public-spa-2');
    await page.evaluate(() => { window.__publicNavigationStage = 'navigate'; });
    await secondLink.click();
    const nextNonce = await publicCspNonce(await nextResponse);
    expect(nextNonce).not.toBe(initialNonce);
    await expect(page).toHaveURL(/\/browser-public-spa-2(?:[?#]|$)/);
    await expect(page.locator('#content')).toContainText('Public SPA content 2');
    expect(await page.evaluate(() => window.__spaDocumentIdentity)).toBe('retained');
    const secondWidth = await authorizedPublicStyles(page, initialNonce);
    states.push(await publicStyleState(page, 'navigate', initialNonce));
    // The fixture changes editorial image scale from 50% to 75%, proving
    // that the destination's nonce-authorized rule really takes effect.
    expect(secondWidth / firstWidth).toBeCloseTo(75 / 50, 2);

    await page.evaluate(() => { window.__publicNavigationStage = 'back'; });
    await page.goBack();
    await expect(page).toHaveURL(/\/browser-public-spa-1(?:[?#]|$)/);
    await expect(page.locator('#content')).toContainText('Public SPA content 1');
    expect(await page.evaluate(() => window.__spaDocumentIdentity)).toBe('retained');
    expect(await authorizedPublicStyles(page, initialNonce)).toBeCloseTo(firstWidth, 0);
    states.push(await publicStyleState(page, 'back', initialNonce));

    await page.evaluate(() => { window.__publicNavigationStage = 'forward'; });
    await page.goForward();
    await expect(page).toHaveURL(/\/browser-public-spa-2(?:[?#]|$)/);
    await expect(page.locator('#content')).toContainText('Public SPA content 2');
    expect(await page.evaluate(() => window.__spaDocumentIdentity)).toBe('retained');
    expect(await authorizedPublicStyles(page, initialNonce)).toBeCloseTo(secondWidth, 0);
    states.push(await publicStyleState(page, 'forward', initialNonce));

    // Livewire 4.4.9 also stores a snapshot when pushing a fragment within
    // the same document. Exercise that history path without fetching a new
    // page or replacing the existing content tree.
    const fragmentRequests = [];
    const recordFragmentRequest = request => {
        if (new URL(request.url()).pathname === '/browser-public-spa-2'
            && ['fetch', 'xhr', 'document'].includes(request.resourceType())) {
            fragmentRequests.push(request.url());
        }
    };
    page.on('request', recordFragmentRequest);
    await page.evaluate(() => {
        window.__fragmentContentNode = document.querySelector('#content');
        window.__publicNavigationStage = 'fragment';
        window.Livewire.navigate('/browser-public-spa-2#content');
    });
    await expect(page).toHaveURL(/\/browser-public-spa-2#content$/);
    for (const [stage, direction, url] of [
        ['fragment-back', 'goBack', /\/browser-public-spa-2$/],
        ['fragment-forward', 'goForward', /\/browser-public-spa-2#content$/],
    ]) {
        await page.evaluate(value => { window.__publicNavigationStage = value; }, stage);
        await page[direction]();
        await expect(page).toHaveURL(url);
        expect(await page.evaluate(() => window.__fragmentContentNode === document.querySelector('#content'))).toBe(true);
        expect(await authorizedPublicStyles(page, initialNonce)).toBeCloseTo(secondWidth, 0);
        await expect(page.locator('#nprogress')).toHaveCount(0);
        states.push(await publicStyleState(page, stage, initialNonce));
    }
    page.off('request', recordFragmentRequest);
    expect(fragmentRequests).toEqual([]);
    // Only the component image scale differs; General's shell settings are shared.
    expect(states[1].layout).toEqual(states[0].layout);
    expect(states[2].layout).toEqual(states[0].layout);
    expect(states[3].layout).toEqual(states[1].layout);
    await test.info().attach('public-style-states', {
        body: JSON.stringify({ states, violations: await page.evaluate(() => window.__publicCspViolations) }, null, 2),
        contentType: 'application/json',
    });
    expect(await page.evaluate(() => window.__publicCspViolations)).toEqual([]);
    expect(errors).toEqual([]);
    expect(failedAssets).toEqual([]);
});

async function publicStyleState(page, stage, activeNonce) {
    const state = await page.evaluate(({ stage, activeNonce }) => ({
        stage, activeNonce,
        styles: [...document.querySelectorAll('style')].map((element) => ({
            property: element.nonce, attribute: element.getAttribute('nonce'),
            serialized: element.outerHTML.match(/nonce="([^"]*)"/)?.[1],
            applied: element.sheet !== null,
        })),
        inlineStyles: [...document.querySelectorAll('[style]')].map((element) => ({
            tag: element.tagName, id: element.id, value: element.getAttribute('style'),
        })),
        layout: ['--public-shell-max', '--public-art-max', '--public-content-padding']
            .map((name) => [name, getComputedStyle(document.documentElement).getPropertyValue(name).trim()]),
        expectedLayout: ['publicLayoutShell', 'publicLayoutArt', 'publicLayoutPadding']
            .map((name) => document.querySelector('meta[data-public-layout]').dataset[name]),
        rootStyle: document.documentElement.getAttribute('style'),
        revealStyle: document.querySelector('.public-content-reveal').getAttribute('style'),
    }), { stage, activeNonce });
    expect(state.layout.map(([, value]) => value)).toEqual(state.expectedLayout);
    expect(state.rootStyle).toBeNull();
    expect(state.revealStyle).toBeNull();
    for (const style of state.styles) {
        expect(style.property).toBe(activeNonce);
        expect([null, '']).toContain(style.attribute);
        expect([null, undefined, '']).toContain(style.serialized);
        expect(style.applied).toBe(true);
    }
    return state;
}

async function publicCspNonce(response) {
    const csp = (await response.allHeaders())['content-security-policy'];
    expect(csp).toBeTruthy();
    expect(csp).not.toMatch(/unsafe-inline|unsafe-eval/);
    expect(csp).toContain("frame-ancestors 'none'");
    const nonce = /(?:^|;)\s*style-src[^;]*'nonce-([^']+)'/.exec(csp)?.[1];
    expect(nonce).toBeTruthy();
    expect(csp).toMatch(new RegExp(`script-src[^;]*'nonce-${nonce.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}'`));
    return nonce;
}

async function authorizedPublicStyles(page, nonce) {
    const image = page.getByRole('img', { name: 'Browser committed media' });
    await image.scrollIntoViewIfNeeded();
    await expect(image).toBeVisible();
    await image.evaluate((element) => element.decode());
    const styles = await page.locator('style').evaluateAll((elements) => elements.map((element) => ({
        nonce: element.nonce, applied: element.sheet !== null, rules: element.sheet?.cssRules.length ?? 0,
    })));
    expect(styles.length).toBeGreaterThan(0);
    for (const style of styles) {
        expect(style.nonce).toBe(nonce);
        expect(style.applied).toBe(true);
        expect(style.rules).toBeGreaterThan(0);
    }
    expect(await page.locator('link[rel="stylesheet"][href*="/build/"]').evaluateAll((elements) =>
        elements.some((element) => element.sheet?.cssRules.length > 0))).toBe(true);
    return image.evaluate((element) => {
        if (getComputedStyle(element).display !== 'block') throw new Error('Public image stylesheet did not apply');
        return element.closest('figure').getBoundingClientRect().width;
    });
}

test('Gallery SPA history keeps General width across Gallery and fitted Artwork visits', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/browser-gallery');
    await expect(page.locator('#content .artwork-card').first()).toBeVisible();
    await expect.poll(() => page.evaluate(() => typeof window.Livewire?.navigate)).toBe('function');
    const measure = () => page.evaluate(() => {
        const root = getComputedStyle(document.documentElement);
        const meta = document.querySelector('meta[data-public-layout]');
        return {
            layout: ['--public-shell-max', '--public-art-max', '--public-content-padding']
                .map(name => root.getPropertyValue(name).trim()),
            metadata: [meta.dataset.publicLayoutShell, meta.dataset.publicLayoutArt, meta.dataset.publicLayoutPadding],
            page: document.querySelector('#content').getBoundingClientRect().width,
            menu: document.querySelector('.site-navigation').getBoundingClientRect().width,
        };
    });
    const baseline = await measure();
    expect(baseline.layout).toEqual(baseline.metadata);
    expect(baseline.layout[0]).toMatch(/^\d+px$/);
    expect(baseline.page).toBeGreaterThan(0);
    expect(baseline.menu).toBeGreaterThan(0);
    await page.evaluate(() => { window.__galleryDocumentIdentity = 'retained'; });

    const verifyShell = async () => {
        await expect.poll(async () => {
            const actual = await measure();
            return Math.max(Math.abs(actual.page - baseline.page), Math.abs(actual.menu - baseline.menu));
        }).toBeLessThanOrEqual(1);
        const actual = await measure();
        expect(actual.layout).toEqual(baseline.layout);
        expect(actual.metadata).toEqual(baseline.metadata);
        expect(await page.evaluate(() => window.__galleryDocumentIdentity)).toBe('retained');
    };

    const visit = async (path, detail = false) => {
        await page.evaluate(target => window.Livewire.navigate(target), path);
        await expect(page).toHaveURL(new RegExp(path + '$'));
        if (detail) {
            await expect(page.locator('#content .artwork-detail__image')).toBeVisible();
            await expect(page.getByRole('navigation', { name: 'Artwork browsing' })).toBeVisible();
        } else {
            await expect(page.locator('#content .artwork-card').first()).toBeVisible();
            await expect(page.locator('#content .artwork-detail')).toHaveCount(0);
        }
        await verifyShell();
    };

    for (let i = 0; i < 3; i += 1) {
        await visit('/browser-sort-gallery');
        await visit('/browser-gallery');
    }
    await visit('/artworks/browser-artwork-1', true);
    await visit('/artworks/browser-artwork-2', true);
    await visit('/browser-gallery');
    await visit('/browser-sort-gallery');
    await page.goBack();
    await expect(page).toHaveURL(/\/browser-gallery$/);
    await expect(page.locator('#content .artwork-card').first()).toBeVisible();
    await verifyShell();
    await page.goForward();
    await expect(page).toHaveURL(/\/browser-sort-gallery$/);
    await expect(page.locator('#content .artwork-card').first()).toBeVisible();
    await verifyShell();
});
