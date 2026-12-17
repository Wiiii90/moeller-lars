import { expect, test } from '@playwright/test';

// The disposable BrowserProfilingSeeder commits 26 entries per Journal.
// Admin ordering tests may change Working, but cannot alter this baseline
// without a publication commit (which requires a separate isolated fixture).
test('public Blog lists every committed entry in editorial order and opens its canonical detail', async ({ page }) => {
    const response = await page.goto('/browser-sort-blog');
    expect(response.status()).toBe(200);

    const entries = page.locator('.blog-entry__title a');
    const titles = Array.from({ length: 26 }, (_, index) => `Browser blog entry ${index + 1}`);
    await expect(entries).toHaveText(titles);
    const paths = await entries.evaluateAll(nodes => nodes.map(node => new URL(node.href).pathname));
    expect(new Set(paths).size).toBe(26);
    for (const path of paths) expect(path).toMatch(/^\/browser-sort-blog\/\d+$/);

    // Check an entry beyond the Admin table's first 25 rows through real navigation.
    await entries.last().click();
    await expect(page).toHaveURL(new RegExp(paths.at(-1) + '$'));
    await expect(page.locator('.blog-post__title')).toHaveText(titles.at(-1));
    await expect(page.locator('.blog-post__body')).toContainText('Synthetic Journal ordering content.');
    await page.locator('.blog-post__footer a').click();
    await expect(page).toHaveURL(/\/browser-sort-blog$/);
    await expect(entries).toHaveText(titles);
});

test('public Exhibitions retain the canonical equal-date order and all entries on narrow screens', async ({ page }) => {
    const response = await page.goto('/browser-sort-exhibitions');
    expect(response.status()).toBe(200);
    const titles = Array.from({ length: 26 }, (_, index) => `Browser exhibitions entry ${index + 1}`);
    const entries = page.locator('.exhibition-entry__title');
    await expect(entries).toHaveText(titles);
    await expect(page.locator('.exhibition-entry__date')).toHaveCount(26);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(entries).toHaveText(titles);
    await expect(entries.last()).toBeVisible();
});

test('Exhibition responsive gallery retains the selected image and closes its Viewer at the original scroll and focus', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/browser-sort-exhibitions');
    const entry = page.locator('.exhibition-entry').filter({ hasText: 'Browser exhibitions entry 26' });
    await entry.locator('summary .exhibition-entry__title').click();
    const gallery = entry.locator('[data-journal-carousel]');
    const visible = gallery.locator('[data-journal-slide]:visible');
    const status = gallery.locator('[data-journal-slide-status]');
    await expect(gallery).toHaveClass(/journal-entry-gallery--slideshow/);
    await expect(visible).toHaveCount(1);
    const first = gallery.getByRole('button', { name: 'Enlarge image: Browser viewer-1 media' });
    await expect(first).toBeVisible();
    await expect.poll(() => first.evaluate(node => node.complete && node.naturalWidth > 0)).toBe(true);
    const slot = gallery.locator('[data-journal-slide-position="active"]');
    expect((await slot.boundingBox()).width).toBeGreaterThan(0.9 * (await gallery.boundingBox()).width);
    await gallery.getByRole('button', { name: 'Next media' }).click();
    await expect(status).toHaveText('2 / 3');
    await page.setViewportSize({ width: 1440, height: 900 });
    await expect(gallery).toHaveClass(/journal-entry-gallery--carousel/);
    await expect(visible).toHaveCount(3);
    await expect(status).toHaveText('2 / 3');
    await page.setViewportSize({ width: 844, height: 390 });
    await expect.poll(async () => {
        const shouldShowThree = await gallery.evaluate(node => node.parentElement.getBoundingClientRect().width
            >= 34 * parseFloat(getComputedStyle(document.documentElement).fontSize));
        return await visible.count() === (shouldShowThree ? 3 : 1);
    }).toBe(true);
    await expect(status).toHaveText('2 / 3');
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(visible).toHaveCount(1);
    await expect(status).toHaveText('2 / 3');

    const trigger = gallery.getByRole('button', { name: 'Enlarge image: Browser viewer-2 media' });
    await trigger.evaluate(node => node.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await expect(trigger).toBeVisible();
    const start = await page.evaluate(() => window.scrollY);
    expect(start).toBeGreaterThan(100);
    const dialog = page.locator('[data-artwork-viewer]');
    if (testInfo.project.use.hasTouch) {
        await trigger.tap();
    } else {
        await trigger.click();
    }
    await expect(dialog).toBeVisible();
    await dialog.getByRole('button', { name: 'Next media' }).click();
    await page.keyboard.press('Escape');
    await expect(dialog).not.toBeVisible();
    await expect(trigger).toBeFocused();
    expect(Math.abs(await page.evaluate(() => window.scrollY) - start)).toBeLessThanOrEqual(1);
    await trigger.press('Enter');
    await expect(dialog).toBeVisible();
    await dialog.getByRole('button', { name: 'Close media viewer' }).click();
    await expect(dialog).not.toBeVisible();
    await expect(trigger).toBeFocused();
    expect(Math.abs(await page.evaluate(() => window.scrollY) - start)).toBeLessThanOrEqual(1);
    await expect(status).toHaveText('2 / 3');
});

test('Blog detail returns focus and scroll to cover, embedded Rich Text and gallery image triggers', async ({ page }, testInfo) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setViewportSize({ width: 390, height: 360 });
    await page.goto('/browser-sort-blog');
    await page.getByRole('link', { name: 'Browser blog entry 26', exact: true }).click();
    const post = page.locator('.blog-post');
    await expect(post).toHaveAttribute('data-artwork-viewer-sequence', '');
    await expect(post.locator('[data-artwork-viewer-item]')).toHaveCount(4);
    const dialog = page.locator('[data-artwork-viewer]');
    const triggers = [
        post.locator('.blog-post__cover-mount [data-artwork-viewer-trigger]'),
        post.locator('.blog-post__body [data-artwork-viewer-trigger]'),
        post.locator('.blog-post__gallery [data-journal-slide-position="active"] [data-artwork-viewer-trigger]'),
    ];
    for (const [index, trigger] of triggers.entries()) {
        await expect(trigger).toHaveCount(1);
        await expect.poll(() => trigger.evaluate(node => node.complete && node.naturalWidth > 0)).toBe(true);
        await trigger.evaluate(node => node.scrollIntoView({ block: 'center', behavior: 'instant' }));
        const scroll = await page.evaluate(() => window.scrollY);
        if (index > 0) expect(scroll).toBeGreaterThan(100);
        const url = page.url();
        if (testInfo.project.use.hasTouch) await trigger.tap();
        else await trigger.click();
        await expect(dialog).toBeVisible();
        const displayed = dialog.locator('[data-viewer-image]');
        await expect(displayed).toBeVisible();
        await expect.poll(() => displayed.evaluate(node => node.complete && node.naturalWidth > 0)).toBe(true);
        // Navigating inside the Viewer must still restore the actual opener,
        // not an unrelated image in the underlying article.
        const next = dialog.getByRole('button', { name: 'Next media' });
        await expect(next).toBeEnabled();
        await next.click();
        if (index % 2 === 0) await page.keyboard.press('Escape');
        else await dialog.getByRole('button', { name: 'Close media viewer' }).click();
        await expect(dialog).not.toBeVisible();
        await expect(trigger).toBeFocused();
        expect(Math.abs(await page.evaluate(() => window.scrollY) - scroll)).toBeLessThanOrEqual(1);
        expect(page.url()).toBe(url);
    }
    await expect(post.locator('[data-journal-slide-status]')).toHaveText('1 / 2');
    expect(errors).toEqual([]);
});

test('Exhibition map uses the local Leaflet runtime and keeps scroll and focus through failed tiles and successful reopening', async ({ page }, testInfo) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.addInitScript(() => {
        window.__mapSecurityViolations = [];
        document.addEventListener('securitypolicyviolation', event => {
            window.__mapSecurityViolations.push(event.violatedDirective + ': ' + event.blockedURI);
        });
    });
    let requests = 0;
    let fail = true;
    await page.route('https://tile.openstreetmap.org/**', route => {
        requests++;
        return fail ? route.abort() : route.fulfill({
            contentType: 'image/svg+xml',
            body: '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"><rect width="256" height="256" fill="#ddd"/></svg>',
        });
    });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/browser-sort-exhibitions');
    const entry = page.locator('.exhibition-entry').filter({ hasText: 'Browser exhibitions entry 25' });
    await entry.locator('summary .exhibition-entry__title').click();
    const opener = entry.getByRole('button', { name: 'Show map' });
    await opener.evaluate(node => node.scrollIntoView({ block: 'center', behavior: 'instant' }));
    const start = await page.evaluate(() => window.scrollY);
    const url = page.url();
    expect(start).toBeGreaterThan(100);
    expect(requests).toBe(0);
    const dialog = entry.locator('.exhibition-map-dialog');
    const status = dialog.locator('[data-exhibition-map-status]');
    if (testInfo.project.use.hasTouch) await opener.tap();
    else await opener.click();
    await expect(dialog).toBeVisible();
    await expect.poll(() => requests).toBeGreaterThan(0);
    await expect(status).toContainText('Map unavailable');
    await expect(dialog.getByRole('link', { name: 'Open in OpenStreetMap' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).not.toBeVisible();
    await expect(opener).toBeFocused();
    expect(Math.abs(await page.evaluate(() => window.scrollY) - start)).toBeLessThanOrEqual(1);
    expect(page.url()).toBe(url);

    fail = false;
    await opener.press('Enter');
    await expect(dialog).toBeVisible();
    await expect(status).toBeHidden();
    await expect(dialog.locator('.leaflet-tile-loaded').first()).toBeVisible();
    await expect(dialog.getByRole('link', { name: 'OpenStreetMap contributors' })).toBeVisible();
    await dialog.getByRole('button', { name: 'Close' }).click();
    await expect(dialog).not.toBeVisible();
    await expect(opener).toBeFocused();
    expect(Math.abs(await page.evaluate(() => window.scrollY) - start)).toBeLessThanOrEqual(1);
    expect(page.url()).toBe(url);
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => window.__mapSecurityViolations)).toEqual([]);
});

test('Blog cover settings govern both public contexts and remove floats at the narrow content threshold', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/browser-sort-blog');
    const entry = number => page.locator('.blog-entry').filter({
        has: page.getByRole('link', { name: 'Browser blog entry ' + number, exact: true }),
    });
    const defaultCover = entry(24).locator('.blog-cover');
    const cover = entry(26).locator('.blog-cover');
    await expect(defaultCover).toHaveClass(/blog-cover--left blog-cover--scale-100/);
    await expect(defaultCover).toHaveCSS('float', 'none');
    await expect(entry(25).locator('.blog-cover')).toHaveCount(0);
    await expect(cover).toHaveClass(/blog-cover--float-right blog-cover--scale-75/);
    await expect(cover).toHaveCSS('float', 'right');
    expect(await cover.evaluate(node => getComputedStyle(node).getPropertyValue('--blog-cover-scale').trim())).toBe('0.75');
    const [normalBox, smallerBox] = await Promise.all([defaultCover.boundingBox(), cover.boundingBox()]);
    expect(smallerBox.width).toBeLessThan(normalBox.width);
    await page.getByRole('link', { name: 'Browser blog entry 26', exact: true }).click();
    const detail = page.locator('.blog-post .blog-cover');
    await expect(detail).toHaveClass(/blog-cover--float-right blog-cover--scale-75/);
    await expect(detail).toHaveCSS('float', 'right');
    expect(await detail.evaluate(node => getComputedStyle(node).getPropertyValue('--blog-cover-scale').trim())).toBe('0.75');

    await page.setViewportSize({ width: 320, height: 700 });
    await expect(detail).toHaveCSS('float', 'none');
    const [postBox, detailBox] = await Promise.all([page.locator('.blog-post').boundingBox(), detail.boundingBox()]);
    expect(detailBox.x).toBeGreaterThanOrEqual(postBox.x);
    expect(detailBox.x + detailBox.width).toBeLessThanOrEqual(postBox.x + postBox.width + 1);
    await expect(detail.locator('img')).toBeVisible();
    await expect(detail.locator('[data-artwork-viewer-trigger]')).toHaveCount(1);
    await page.locator('.blog-post__footer a').click();
    await expect(cover).toHaveCSS('float', 'none');
    expect(await cover.evaluate(node => getComputedStyle(node).getPropertyValue('--blog-cover-scale').trim())).toBe('0.75');
});
