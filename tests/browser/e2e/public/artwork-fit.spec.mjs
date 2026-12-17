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
            side: article.closest('#content').dataset.fittedCaption === 'side',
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
            Math.abs(g.nav.width - g.article.width), Math.abs(g.nav.x - g.article.x),
            ...(g.side ? [
                Math.abs(g.footer.bottom - g.image.bottom),
                Math.abs(g.footer.right - g.article.right),
            ] : [
                Math.abs(g.footer.width - g.image.width), Math.abs(g.footer.x - g.image.x),
                Math.abs(g.image.x + g.image.width / 2 - (g.stage.x + g.stage.width / 2)),
            ]),
        );
    }).toBeLessThanOrEqual(1);
    const g = await measure(page);
    expect(g.image.width).toBeGreaterThan(0);
    expect(g.image.height).toBeGreaterThan(0);
    expect(g.image.width).toBeLessThanOrEqual(g.stage.width + 1);
    if (g.side) {
        expect(g.footer.x).toBeGreaterThan(g.image.right);
        expect(g.footer.width).toBeGreaterThan(0);
        expect(Math.abs(g.footer.right - g.article.right)).toBeLessThanOrEqual(1);
    } else {
        expect(g.footer.y).toBeGreaterThanOrEqual(g.image.bottom - 1);
    }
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
        if (size.height >= 844) {
            expect(tall.side).toBe(false);
            expect(tall.footer.bottom).toBeLessThanOrEqual(tall.viewport.height + 1);
        }
        if (size.width === 844 && size.height === 390) {
            expect(tall.side).toBe(true);
            expect(tall.footer.width).toBeGreaterThanOrEqual(190);
            await page.setViewportSize({ width: 390, height: 844 });
            await expect.poll(async () => (await measure(page)).side).toBe(false);
            await fitted(page, portrait, await shell(page), 'portrait');
            await page.setViewportSize(size);
            await expect.poll(async () => (await measure(page)).side).toBe(true);
        }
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

test('Scrolling Gallery retains stacked artwork captions and uses spare width in shallow viewports', async ({ page }) => {
    const gallery = fixture();
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(gallery.url);
    const card = page.locator('.artwork-list > .artwork-card').filter({ hasText: gallery.artworks[1].title });
    const media = card.locator('.artwork-card__image');
    await media.scrollIntoViewIfNeeded();
    await expect(media).toHaveAttribute('data-gallery-image-state', 'ready');

    const geometry = () => card.evaluate(element => {
        const image = element.querySelector('.artwork-card__image');
        const i = image.getBoundingClientRect();
        const c = element.querySelector('.artwork-card__footer').getBoundingClientRect();
        const r = element.getBoundingClientRect();
        return {
            side: element.dataset.fittedCaption === 'side',
            imageHeight: i.height, imageWidth: i.width, imageRight: i.right,
            imageLeft: i.left, imageBottom: i.bottom, captionLeft: c.left,
            captionRight: c.right, captionWidth: c.width, captionTop: c.top,
            captionBottom: c.bottom, cardRight: r.right,
            aspect: image.naturalWidth / image.naturalHeight,
            captionGroups: [...element.querySelectorAll('.artwork-caption__group')].map(group => {
                const range = document.createRange();
                range.selectNodeContents(group);
                return { align: getComputedStyle(group).textAlign, textRight: range.getBoundingClientRect().right };
            }),
            rowRightEdges: [...element.querySelectorAll('.artwork-caption__row')].map(row => {
                const group = row.lastElementChild;
                const range = document.createRange();
                range.selectNodeContents(group);
                return { textRight: range.getBoundingClientRect().right, rowRight: row.getBoundingClientRect().right, justify: getComputedStyle(row).justifyContent };
            }),
            rem: parseFloat(getComputedStyle(document.documentElement).fontSize),
        };
    });
    const assertStacked = async () => {
        await expect.poll(async () => (await geometry()).side).toBe(false);
        const g = await geometry();
        expect(Math.abs(g.captionWidth - g.imageWidth)).toBeLessThanOrEqual(1);
        expect(Math.abs(g.captionLeft - g.imageLeft)).toBeLessThanOrEqual(1);
        expect(g.captionTop).toBeGreaterThanOrEqual(g.imageBottom - 1);
    };
    await assertStacked();
    await page.setViewportSize({ width: 390, height: 844 });
    await assertStacked();
    await page.setViewportSize({ width: 844, height: 390 });
    await expect.poll(async () => (await geometry()).side).toBe(true);
    const g = await geometry();
    expect(g.captionLeft - g.imageRight).toBeGreaterThanOrEqual(.75 * g.rem - 1);
    expect(Math.abs(g.captionBottom - g.imageBottom)).toBeLessThanOrEqual(1);
    expect(g.captionGroups.every(group => group.align === 'right')).toBe(true);
    for (const row of g.rowRightEdges) {
        expect(row.justify).toBe('flex-end');
        expect(Math.abs(row.textRight - row.rowRight)).toBeLessThanOrEqual(2);
    }
    expect(Math.abs(g.captionRight - g.cardRight)).toBeLessThanOrEqual(1);
    expect(Math.abs(g.imageWidth - g.imageHeight * g.aspect)).toBeLessThanOrEqual(1);
    expect(g.imageHeight).toBeGreaterThanOrEqual(await page.evaluate(() => {
        const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
        return Math.min(innerHeight * .82, innerHeight - 9 * rem) - 1;
    }));
    // A wide artwork must not revert to stacked merely because full-height
    // media and caption exceed the lane. Fit its width, without cropping.
    const landscape = page.locator('.artwork-list > .artwork-card').filter({ hasText: gallery.artworks[0].title });
    await landscape.locator('.artwork-card__image').scrollIntoViewIfNeeded();
    await expect(landscape).toHaveAttribute('data-fitted-caption', 'side');
    const wide = await landscape.evaluate(element => {
        const image = element.querySelector('.artwork-card__image');
        const i = image.getBoundingClientRect();
        const c = element.querySelector('.artwork-card__footer').getBoundingClientRect();
        return {
            gap: c.left - i.right,
            rightDifference: c.right - element.getBoundingClientRect().right,
            bottomDifference: c.bottom - i.bottom,
            captionWidth: c.width,
            room: element.getBoundingClientRect().width,
            imageWidth: i.width,
            imageHeight: i.height,
            aspect: image.naturalWidth / image.naturalHeight,
            rem: parseFloat(getComputedStyle(document.documentElement).fontSize),
        };
    });
    expect(wide.gap).toBeGreaterThanOrEqual(.75 * wide.rem - 1);
    expect(Math.abs(wide.rightDifference)).toBeLessThanOrEqual(1);
    expect(Math.abs(wide.bottomDifference)).toBeLessThanOrEqual(1);
    expect(wide.imageWidth + wide.captionWidth + wide.gap).toBeLessThanOrEqual(wide.room + 1);
    expect(Math.abs(wide.imageWidth / wide.imageHeight - wide.aspect)).toBeLessThan(.02);
    await page.setViewportSize({ width: 390, height: 844 });
    await assertStacked();
    await expect(landscape).not.toHaveAttribute('data-fitted-caption', 'side');
});


test('Initial Gallery Artwork fits below the actual header and Page inset', async ({ page }) => {
    const gallery = fixture();
    for (const size of [{ width: 1080, height: 655 }, { width: 1264, height: 546 }, { width: 844, height: 390 }, { width: 390, height: 844 }, { width: 1440, height: 900 }]) {
        await page.setViewportSize(size);
        await page.goto(gallery.url);
        const first = page.locator('#content > .public-content-reveal > .artwork-list > .artwork-card').first();
        const image = first.locator('.artwork-card__image');
        await expect(image).toHaveAttribute('data-gallery-image-state', 'ready');
        await expect.poll(() => image.evaluate(node => {
            const rect = node.getBoundingClientRect();
            const footer = node.closest('.artwork-card').querySelector('.artwork-card__footer');
            return Math.max(rect.bottom, footer?.getBoundingClientRect().bottom ?? 0)
                - (window.visualViewport?.height ?? innerHeight);
        })).toBeLessThanOrEqual(1);
        const initial = await image.boundingBox();
        expect(initial.height).toBeGreaterThan(0);
        await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
        await page.evaluate(() => window.dispatchEvent(new Event('resize')));
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        expect((await image.boundingBox()).height).toBeCloseTo(initial.height, 0);
    }
});


test('Gallery vertical insets stay symmetric and independent of window width', async ({ page }) => {
    const gallery = fixture();
    await page.setViewportSize({ width: 783, height: 402 });
    await page.goto(gallery.url);
    const first = page.locator('#content > .public-content-reveal > .artwork-list > .artwork-card').first();
    const image = first.locator('.artwork-card__image');
    await expect(image).toHaveAttribute('data-gallery-image-state', 'ready');

    const measure = () => first.evaluate(card => {
        const content = card.closest('#content');
        const style = getComputedStyle(content);
        const image = card.querySelector('.artwork-card__image');
        return {
            top: parseFloat(style.paddingTop),
            bottom: parseFloat(style.paddingBottom),
            imageHeight: image.getBoundingClientRect().height,
            imageBottom: image.getBoundingClientRect().bottom,
            headerHeight: document.querySelector('.site-header').getBoundingClientRect().height,
            side: card.dataset.fittedCaption === 'side',
            viewportHeight: window.visualViewport?.height ?? innerHeight,
        };
    });
    let previous;
    for (const width of [783, 1080, 1558]) {
        await page.setViewportSize({ width, height: 402 });
        await expect.poll(async () => {
            const g = await measure();
            return Math.max(Math.abs(g.top - g.bottom), g.imageBottom - g.viewportHeight);
        }).toBeLessThanOrEqual(1);
        // Wait for the existing resize fitter to settle before comparing.
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        const current = await measure();
        if (previous) {
            expect(Math.abs(current.top - previous.top)).toBeLessThanOrEqual(1);
            if (previous.side && current.side && current.headerHeight <= previous.headerHeight + 1) {
                expect(current.imageHeight).toBeGreaterThanOrEqual(previous.imageHeight - 1);
            }
        }
        previous = current;
    }
});
