import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { expect, test } from '@playwright/test';
import {
    adminDialogWindow, callsLivewireMethod, createCustomPage, findCustomPage,
    expectGalleryGridMode, observeAdminNotifications, prepareNewRichTextEditor, selectGalleryGrid, signIn, submitNewRichTextComponent, updatesLivewireField,
} from '../../support/admin.mjs';

// Real Commit promotes the entire snapshot, including the seeder's deliberate
// privacy-fixture divergence. Run ONLY as the separate disposable project.
test.setTimeout(180_000);
test.use({ viewport: { width: 2200, height: 1000 } });

function requireIsolatedPublicationProject(testInfo) {
    expect(testInfo.project.name).toBe('e2e-chromium-publication');
    expect(process.env.MOELLER_LARS_PERSISTENT_PREVIEW).toBe('0');
    expect(process.env.MOELLER_LARS_DISPOSABLE_TEST_DATABASE).toBe('1');
    expect(process.env.PLAYWRIGHT_DATABASE_CONTAINER).toMatch(/^[a-f0-9]{64}$/);
    const database = process.env.PLAYWRIGHT_DATABASE_NAME;
    expect(database).toMatch(/^concurrency_[a-f0-9]{32}$/);
    expect(process.env.PLAYWRIGHT_DATABASE_USER).toBe(database);
    const origin = new URL(process.env.PLAYWRIGHT_BASE_URL);
    expect(origin.protocol).toBe('http:');
    expect(origin.hostname).toBe('127.0.0.1');
    expect(origin.port).not.toBe('');
    expect(testInfo.project.use.baseURL).toBe(origin.origin);
    const runtime = process.env.MOELLER_LARS_QUALIFICATION_RUNTIME;
    expect(runtime, 'Use the verified disposable Browser runner').toBeTruthy();
    expect(path.basename(runtime)).toBe('concurrency-' + database.slice('concurrency_'.length));
    const manifest = process.env.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE;
    expect(path.resolve(manifest)).toBe(path.resolve(runtime, 'storage/app/private/browser-public-media.json'));
    expect(JSON.parse(readFileSync(manifest, 'utf8')).gallery?.url).toBe('/browser-gallery');
}

const commitState = page => page.locator('[data-publication-commit]');

async function commitThroughSidebar(page, { requireScroll = false } = {}) {
    const state = commitState(page);
    await expect(state).toHaveCount(1);
    await expect(state).toHaveAttribute('data-publication-commit', 'enabled');
    const action = state.getByRole('button', { name: 'Commit', exact: true });
    // The accessible native sidebar label is part of the application contract.
    // Fail on a missing control before starting an unrelated response timer.
    await expect(action).toHaveCount(1);
    await expect(action).toBeVisible();
    await expect(action).toHaveAttribute('aria-disabled', 'false');
    await action.scrollIntoViewIfNeeded();
    const before = await page.evaluate(() => ({ url: location.href, scroll: window.scrollY }));
    const latest = requireScroll ? page.locator('.activity-publication__latest strong') : null;
    const previousVersion = latest ? await latest.innerText() : null;
    if (requireScroll) expect(before.scroll).toBeGreaterThan(100);
    const feedback = await observeAdminNotifications(page);
    const [result] = await Promise.all([
        page.waitForResponse(response => callsLivewireMethod(response.request(), 'commitPublication')),
        action.click(),
    ]);
    expect(result.ok()).toBe(true);
    await expect(state).toHaveAttribute('data-publication-commit', 'disabled', { timeout: 30_000 });
    await expect.poll(async () => (await feedback()).some(message => message.status === 'success')).toBe(true);
    expect((await feedback()).filter(message => message.status === 'danger')).toEqual([]);
    // Activity refreshes in a separate Livewire request after the state event.
    // Wait for that real snapshot change before asserting final scroll/focus.
    if (latest) await expect(latest).not.toHaveText(previousVersion);
    await expect(action).toHaveAttribute('aria-disabled', 'true');
    await expect(action).toBeFocused();
    expect(page.url()).toBe(before.url);
    expect(Math.abs(await page.evaluate(() => window.scrollY) - before.scroll)).toBeLessThanOrEqual(1);
}

test.beforeEach(async ({ page }, testInfo) => {
    requireIsolatedPublicationProject(testInfo);
    await signIn(page);
    // Clear the dedicated seed's pending changes through the real UI. The
    // normal Admin/Public projects have their own untouched database.
    const state = commitState(page);
    await expect(state).toHaveCount(1);
    if (await state.getAttribute('data-publication-commit') === 'enabled') {
        await commitThroughSidebar(page);
    }
    await expect(state).toHaveAttribute('data-publication-commit', 'disabled');
});

// Use an entirely fresh anonymous browser context for every Public observation.
// No admin cookies, session, preview path or SPA cache may mask Committed.
async function anonymousPage(browser, url, status, verify = async () => {}) {
    const context = await browser.newContext({
        baseURL: process.env.PLAYWRIGHT_BASE_URL,
        viewport: { width: 2400, height: 1000 },
    });
    try {
        expect(await context.cookies()).toEqual([]);
        const publicPage = await context.newPage();
        const response = await publicPage.goto(url, { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(status);
        await expect(publicPage).toHaveURL(new URL(url, process.env.PLAYWRIGHT_BASE_URL).href);
        await expect(publicPage.getByRole('status', { name: 'Artist preview mode' })).toHaveCount(0);
        await verify(publicPage);
    } finally {
        await context.close();
    }
}

async function authenticatedPreview(admin, url, status, verify = async () => {}) {
    const preview = await admin.context().newPage();
    try {
        const response = await preview.goto(url, { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(status);
        await expect(preview).toHaveURL(new URL(url, process.env.PLAYWRIGHT_BASE_URL).href);
        if (status === 200) {
            await expect(preview.getByRole('status', { name: 'Artist preview mode' })).toBeVisible();
        }
        await verify(preview);
    } finally {
        await preview.close();
    }
}

test('General Content width reaches rendered Preview first and anonymous Public only after sidebar Commit', async ({ page, browser }) => {
    await page.goto('/admin/general', { waitUntil: 'domcontentloaded' });
    const stage = page.locator('.general-appearance-stage');
    await stage.getByRole('button', { name: 'Page', exact: true }).click();
    const width = stage.locator('[data-appearance-panel="page"]').getByRole('spinbutton', { name: 'Content width', exact: true });
    const old = Number(await width.inputValue());
    expect(old).toBeGreaterThanOrEqual(560);
    expect(old).toBeLessThanOrEqual(1920);
    const next = old === 960 ? 880 : 960;
    const frame = stage.locator('.admin-live-preview iframe');
    const device = stage.getByRole('combobox', { name: /^Device and viewport resolution:/ });
    await device.selectOption('current-window');
    await expect(frame).toBeVisible();
    const previewContent = stage.frameLocator('.admin-live-preview iframe').locator('#content');
    const assertWidth = (document, value) => expect(document.locator('#content')).toHaveCSS('width', value + 'px');

    await expect(previewContent).toHaveCSS('width', old + 'px');
    await anonymousPage(browser, '/', 200, publicPage => assertWidth(publicPage, old));

    const saved = page.waitForResponse(response => updatesLivewireField(response.request(), 'public_page_width'));
    await width.fill(String(next));
    await width.press('Tab');
    expect((await saved).ok()).toBe(true);
    await expect(width).toHaveValue(String(next));
    await expect(previewContent).toHaveCSS('width', next + 'px', { timeout: 30_000 });
    await authenticatedPreview(page, '/preview', 200, preview => assertWidth(preview, next));
    await anonymousPage(browser, '/', 200, publicPage => assertWidth(publicPage, old));

    await commitThroughSidebar(page);
    await anonymousPage(browser, '/', 200, publicPage => assertWidth(publicPage, next));
});

test('Custom Page and published Rich Text become Public only after sidebar Commit; private text never leaks', async ({ page, browser }) => {
    const token = randomUUID();
    const title = 'Publication page ' + token;
    const slug = 'publication-page-' + token;
    const visibleText = 'Published browser statement ' + token;
    const privateText = 'Unpublished private statement ' + token;
    const publicPath = '/' + slug;
    const previewPath = '/preview' + publicPath;
    await page.goto('/admin/pages', { waitUntil: 'domcontentloaded' });
    const link = await createCustomPage(page, title, slug);
    const editorUrl = await link.getAttribute('href');
    expect(editorUrl).toMatch(/\/admin\/pages\/custom\/\d+(?:[/?#]|$)/);
    await page.goto(editorUrl, { waitUntil: 'domcontentloaded' });

    await page.getByRole('button', { name: 'Custom Page settings', exact: true }).click();
    const settings = adminDialogWindow(page, 'Custom Page Settings');
    const autoPublish = settings.getByRole('checkbox', { name: 'Auto-publish new components', exact: true });
    await expect(autoPublish).toBeVisible();
    if (await autoPublish.isChecked()) {
        const [response] = await Promise.all([
            page.waitForResponse(result => updatesLivewireField(result.request(), 'auto_publish_new_components')),
            autoPublish.uncheck(),
        ]);
        expect(response.ok()).toBe(true);
    }
    await expect(autoPublish).not.toBeChecked();
    await settings.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(settings).toBeHidden();

    const sequence = page.getByRole('region', { name: 'Page component sequence' });
    const addText = async (name, body) => {
        await page.getByLabel('Component table tools').getByRole('button', { name: 'Add component', exact: true }).click();
        const dialog = adminDialogWindow(page, 'Add component');
        await expect(dialog).toBeVisible();
        await dialog.getByRole('textbox', { name: 'Name', exact: true }).fill(name);
        const editable = await prepareNewRichTextEditor(page, dialog);
        await editable.fill(body);
        await submitNewRichTextComponent(page, dialog);
        const row = sequence.locator('.custom-page-component__header[data-component-type="text"]').filter({
            has: page.getByText(name, { exact: true }),
        });
        await expect(row).toBeVisible();
        await expect(row.getByRole('button', { name: 'Publish', exact: true })).toBeVisible();
        return row;
    };
    const published = await addText('Visible publication text', visibleText);
    await published.getByRole('button', { name: 'Publish', exact: true }).click();
    await expect(published.getByRole('button', { name: 'Unpublish', exact: true })).toBeVisible();
    const draft = await addText('Private publication text', privateText);
    await expect(draft.getByRole('button', { name: 'Publish', exact: true })).toBeVisible();
    // A hidden Page is not a routable Preview or Public page yet.
    await authenticatedPreview(page, previewPath, 404);
    await anonymousPage(browser, publicPath, 404);

    await page.goto('/admin/pages', { waitUntil: 'domcontentloaded' });
    await findCustomPage(page, title);
    const row = page.getByRole('table', { name: 'Pages', exact: true }).getByRole('row').filter({
        has: page.getByRole('link', { name: title, exact: true }),
    });
    await row.getByRole('button', { name: 'Publish', exact: true }).click();
    await expect(row.getByRole('button', { name: 'Unpublish', exact: true })).toBeVisible();

    const assertText = async document => {
        const content = document.locator('#content');
        await expect(content.getByText(visibleText, { exact: true })).toBeVisible();
        await expect(content).not.toContainText(privateText);
        await expect(document.locator('body')).not.toContainText(privateText);
    };
    await authenticatedPreview(page, previewPath, 200, assertText);
    await anonymousPage(browser, previewPath, 404);
    await anonymousPage(browser, publicPath, 404, async publicPage => {
        await expect(publicPage.locator('body')).not.toContainText(visibleText);
        await expect(publicPage.locator('body')).not.toContainText(privateText);
    });

    // Commit from a genuinely scrolled Activity workspace; its snapshot also
    // refreshes after publication, so this covers the other scroll owner.
    await page.setViewportSize({ width: 1440, height: 500 });
    await page.goto('/admin/activity', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.activity-workspace__table')).toBeVisible();
    await page.evaluate(() => window.scrollTo({ top: 300, behavior: 'instant' }));
    await commitThroughSidebar(page, { requireScroll: true });
    await anonymousPage(browser, publicPath, 200, assertText);
    await anonymousPage(browser, previewPath, 404);
});

test('Gallery Working reorder reaches Preview first and anonymous Public card order only after sidebar Commit', async ({ page, browser }) => {
    const galleryPath = '/browser-sort-gallery';
    const previewPath = '/preview' + galleryPath;
    const original = [1, 2, 3].map(number => 'Browser Sort Artwork ' + number);
    const reordered = [original[1], original[0], original[2]];
    const assertCards = async (document, order) => {
        const cards = document.locator('.artwork-list > .artwork-card');
        await expect(cards).toHaveCount(3);
        const titles = cards.locator('[data-artwork-viewer-trigger][data-viewer-title]');
        await expect(titles).toHaveCount(3);
        await expect.poll(() => titles.evaluateAll(nodes => nodes.map(node => node.getAttribute('data-viewer-title')))).toEqual(order);
        for (const card of await cards.all()) {
            await expect(card).toBeVisible();
            const image = card.locator('img.artwork-image');
            await image.scrollIntoViewIfNeeded();
            await expect.poll(() => image.evaluate(node => node.complete && node.naturalWidth > 0)).toBe(true);
        }
        // Confirm the real visual sequence, not only an array of titles.
        const tops = await cards.evaluateAll(nodes => nodes.map(node => node.getBoundingClientRect().top));
        expect(tops[1]).toBeGreaterThan(tops[0]);
        expect(tops[2]).toBeGreaterThan(tops[1]);
    };

    await authenticatedPreview(page, previewPath, 200, preview => assertCards(preview, original));
    await anonymousPage(browser, galleryPath, 200, publicPage => assertCards(publicPage, original));
    await page.goto('/admin/pages', { waitUntil: 'domcontentloaded' });
    await page.getByPlaceholder('Search pages').fill('Browser Sort Gallery');
    const galleryLink = page.getByRole('table', { name: 'Pages', exact: true }).getByRole('link', { name: 'Browser Sort Gallery', exact: true });
    await expect(galleryLink).toHaveAttribute('href', /\/admin\/pages\/gallery\/\d+(?:[/?#]|$)/);
    await galleryLink.click();
    await expect(page).toHaveURL(/\/admin\/pages\/gallery\/\d+(?:[/?#]|$)/, { timeout: 30_000 });
    const grid = page.getByRole('region', { name: 'Artwork sequence for Browser Sort Gallery' });
    await selectGalleryGrid(page, grid);
    const gridOrder = () => grid.getByRole('button', { name: /^Preview Browser Sort Artwork/ }).evaluateAll(
        nodes => nodes.map(node => node.getAttribute('aria-label').replace(/^Preview /, ''))
    );
    await expect.poll(gridOrder).toEqual(original);
    const card = grid.getByRole('article').filter({
        has: page.getByRole('button', { name: 'Preview ' + original[1], exact: true }),
    });
    const id = Number(await card.getAttribute('wire:sort:item'));
    expect(Number.isSafeInteger(id) && id > 0).toBe(true);
    const move = card.getByRole('button', { name: 'Move ' + original[1] + ' earlier', exact: true });
    await expect(move).toBeEnabled();
    const feedback = await observeAdminNotifications(page);
    const ownerId = await grid.evaluate(element => element.closest('[wire\\:id]')?.getAttribute('wire:id'));
    expect(ownerId).toBeTruthy();
    const [response] = await Promise.all([
        page.waitForResponse(result => {
            const request = result.request();
            if (!callsLivewireMethod(request, 'moveArtwork', 'up')) return false;
            return request.postDataJSON().components.some(component =>
                JSON.parse(component.snapshot).memo.id === ownerId &&
                (component.calls ?? []).some(call =>
                    call.method === 'moveArtwork' && call.params?.[0] === id && call.params?.[1] === 'up'));
        }),
        move.click(),
    ]);
    expect(response.ok()).toBe(true);
    expect(await response.finished()).toBeNull();
    await expect.poll(gridOrder).toEqual(reordered);
    await expect.poll(async () => (await feedback()).filter(message => message.status === 'success').length).toBe(1);
    expect((await feedback()).filter(message => message.status === 'danger')).toEqual([]);
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expectGalleryGridMode(page, grid);
    await expect.poll(gridOrder).toEqual(reordered);

    await authenticatedPreview(page, previewPath, 200, preview => assertCards(preview, reordered));
    await anonymousPage(browser, galleryPath, 200, publicPage => assertCards(publicPage, original));

    await commitThroughSidebar(page);
    await anonymousPage(browser, galleryPath, 200, publicPage => assertCards(publicPage, reordered));
});
