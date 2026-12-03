import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

function fixture() {
    const path = process.env.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE;
    expect(path, 'Isolated public media fixture is required').toBeTruthy();
    const { gallery } = JSON.parse(readFileSync(path, 'utf8'));
    expect(gallery.artworks).toHaveLength(2);
    return gallery;
}

async function shell(page) {
    return page.evaluate(() => ({
        page: document.querySelector('#content').getBoundingClientRect().width,
        menu: document.querySelector('.site-navigation').getBoundingClientRect().width,
    }));
}

async function measure(page) {
    return page.locator('.artwork-detail').evaluate(article => {
        const image = article.querySelector('.artwork-detail__image');
        const rect = element => {
            const { x, y, width, height, bottom, right } = element.getBoundingClientRect();
            return { x, y, width, height, bottom, right };
        };
        return {
            image: rect(image),
            naturalAspect: image.naturalWidth / image.naturalHeight,
            trigger: rect(image.closest('a')),
            stage: rect(article.querySelector('.artwork-detail__media-stage')),
            footer: rect(article.querySelector('.artwork-detail__footer')),
            nav: rect(article.querySelector('.artwork-folio')),
            article: rect(article),
            viewport: { width: innerWidth, height: innerHeight, scrollWidth: document.documentElement.scrollWidth },
        };
    });
}

// Keep the real pointer action and existing URL assertion. If a transition
// stalls, distinguish no observed request, slow headers/body, HTTP failure
// and a response that arrived without a completed navigation. Cache hits
// need not fetch again: request evidence is diagnostic, not a success condition.
async function followArtworkLink(page, link, target, step, viewport) {
    const origin = new URL(page.url());
    const destination = new URL(target, origin);
    const started = performance.now();
    const elapsed = () => Math.round(performance.now() - started);
    const records = new Map();
    let truncated = false;
    let pageErrors = 0;
    let clickReturnedMs = null;

    const record = request => {
        if (!['document', 'fetch', 'xhr'].includes(request.resourceType())) return null;
        const url = new URL(request.url());
        if (url.origin !== destination.origin || url.pathname !== destination.pathname) return null;
        if (!records.has(request)) {
            if (records.size >= 8) {
                truncated = true;
                return null;
            }
            records.set(request, { resource: request.resourceType(), navigation: request.isNavigationRequest() });
        }
        return records.get(request);
    };
    const stamp = (request, field) => {
        const item = record(request);
        if (item) item[field] = elapsed();
    };
    const listeners = [
        ['request', request => stamp(request, 'requestMs')],
        ['response', response => {
            const item = record(response.request());
            if (item) {
                item.status = response.status();
                item.responseMs = elapsed();
            }
        }],
        ['requestfinished', request => stamp(request, 'finishedMs')],
        ['requestfailed', request => stamp(request, 'failedMs')],
        ['pageerror', () => { pageErrors += 1; }],
    ];
    for (const [event, listener] of listeners) page.on(event, listener);

    try {
        await link.click();
        clickReturnedMs = elapsed();
        await expect(page).toHaveURL(new RegExp(target + '$'));
    } catch (error) {
        const current = new URL(page.url());
        // Fixed fixture step and timings only; no URLs, bodies, headers or
        // arbitrary runtime error strings in the additional attachment.
        await test.info().attach('artwork-fit-navigation', {
            body: JSON.stringify({
                step, viewport, clickReturnedMs, elapsedMs: elapsed(),
                stillAtOrigin: current.origin === origin.origin && current.pathname === origin.pathname,
                atDestination: current.origin === destination.origin && current.pathname === destination.pathname,
                requests: [...records.values()], truncated, pageErrors,
            }, null, 2),
            contentType: 'application/json',
        });
        throw error;
    } finally {
        for (const [event, listener] of listeners) page.off(event, listener);
    }
}

async function fitted(page, artwork, baseline, orientation) {
    const image = page.locator('.artwork-detail__image');
    await expect(image).toBeVisible();
    await expect(image).toHaveAttribute('data-artwork-image-state', 'ready');
    await image.evaluate(element => element.decode());
    await expect(page.locator('.artwork-detail__footer')).toContainText(artwork.title);
    await expect.poll(async () => {
        const g = await measure(page);
        const actual = await shell(page);
        return Math.max(
            Math.abs(actual.page - baseline.page), Math.abs(actual.menu - baseline.menu),
            Math.abs(g.image.width - g.image.height * g.naturalAspect),
            Math.abs(g.trigger.width - g.image.width), Math.abs(g.trigger.height - g.image.height),
            Math.abs(g.footer.width - g.image.width), Math.abs(g.footer.x - g.image.x),
            Math.abs(g.nav.width - g.article.width), Math.abs(g.nav.x - g.article.x),
            Math.abs(g.image.x + g.image.width / 2 - (g.stage.x + g.stage.width / 2)),
        );
    }).toBeLessThanOrEqual(1);
    const g = await measure(page);
    expect(g.image.width).toBeGreaterThan(0);
    expect(g.image.height).toBeGreaterThan(0);
    expect(g.image.width).toBeLessThanOrEqual(g.stage.width + 1);
    expect(g.footer.y).toBeGreaterThanOrEqual(g.image.bottom - 1);
    expect(g.viewport.scrollWidth).toBeLessThanOrEqual(g.viewport.width + 1);
    if (orientation === 'landscape') expect(g.naturalAspect).toBeGreaterThan(1);
    else expect(g.naturalAspect).toBeLessThan(1);
    return g;
}

test('Artwork fits both orientations inside the General Page, with aligned information and navigation', async ({ page, isMobile }) => {
    const gallery = fixture();
    const [landscape, portrait] = gallery.artworks;
    const native = page.viewportSize();
    const sizes = isMobile
        ? [native, { width: native.height, height: native.width }]
        : [{ width: 1440, height: 900 }, { width: 844, height: 390 }, { width: 390, height: 844 }];
    const heights = [];
    for (const size of sizes) {
        await page.setViewportSize(size);
        await page.goto(gallery.url);
        const baseline = await shell(page);
        expect(baseline.page).toBeGreaterThan(0);
        expect(baseline.menu).toBeGreaterThan(0);
        await followArtworkLink(page, page.getByRole('link', { name: landscape.title, exact: true }), landscape.url, 'landscape', size);
        const wide = await fitted(page, landscape, baseline, 'landscape');
        // On tall screens the short metadata fits in the initial viewport;
        // the longer authored description remains a separate readable track.
        if (size.height >= 844) {
            expect(wide.footer.bottom).toBeLessThanOrEqual(wide.viewport.height + 1);
        }
        const narrative = page.locator('.artwork-detail__narrative');
        await expect(narrative).toBeVisible();
        const text = await narrative.evaluate(element => {
            const a = element.closest('.artwork-detail').getBoundingClientRect();
            const r = element.getBoundingClientRect();
            return { width: r.width, x: r.x, articleWidth: a.width, articleX: a.x };
        });
        expect(Math.abs(text.width - text.articleWidth)).toBeLessThanOrEqual(1);
        expect(Math.abs(text.x - text.articleX)).toBeLessThanOrEqual(1);
        await followArtworkLink(page, page.getByRole('link', { name: 'Next artwork', exact: true }), portrait.url, 'portrait', size);
        const tall = await fitted(page, portrait, baseline, 'portrait');
        if (size.height >= 844) expect(tall.footer.bottom).toBeLessThanOrEqual(tall.viewport.height + 1);
        heights.push({ viewport: size.height, image: tall.image.height });

        await followArtworkLink(page, page.getByRole('link', { name: 'Back to Browser Gallery gallery' }), gallery.url, 'gallery-return', size);
        await expect(page.locator('.artwork-card').first()).toBeVisible();
        await expect.poll(async () => {
            const actual = await shell(page);
            return Math.max(Math.abs(actual.page - baseline.page), Math.abs(actual.menu - baseline.menu));
        }).toBeLessThanOrEqual(1);
    }
    const shortest = heights.reduce((a, b) => a.viewport < b.viewport ? a : b);
    const tallest = heights.reduce((a, b) => a.viewport > b.viewport ? a : b);
    expect(shortest.image).toBeLessThan(tallest.image);
});
