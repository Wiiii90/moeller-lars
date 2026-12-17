import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { expectGalleryGridMode, selectGalleryGrid, signIn } from '../../support/admin.mjs';

test.setTimeout(90_000);
test.use({ viewport: { width: 1800, height: 1200 } });

// Read-only assertions against the independently verified disposable DB.
function snapshot() {
    const container = process.env.PLAYWRIGHT_DATABASE_CONTAINER;
    const database = process.env.PLAYWRIGHT_DATABASE_NAME;
    const user = process.env.PLAYWRIGHT_DATABASE_USER;
    expect(container, 'Supply the verified disposable PostgreSQL container').toBeTruthy();
    expect(database).toBeTruthy();
    expect(user).toBeTruthy();
    const query = `select json_build_object(
        'gallery', (select id from artwork_categories where slug='browser-sort-gallery'),
        'working', (select json_agg(a order by a.position, a.id) from
            (select id,title,position from public.artworks where artwork_category_id=
                (select id from artwork_categories where slug='browser-sort-gallery')) a),
        'committed', (select json_agg(a order by a.position, a.id) from
            (select id,title,position from committed.artworks where artwork_category_id=
                (select id from artwork_categories where slug='browser-sort-gallery')) a),
        'viewer', (select json_agg(a order by a.id) from
            (select id,position from public.artworks where artwork_category_id=
                (select id from artwork_categories where slug='browser-gallery')) a),
        'audits', (select count(*) from audit_events),
        'lastAudit', (select max(id) from audit_events),
        'notifications', coalesce((select json_agg(n order by n.id) from
            (select id,source_id,status from admin_notifications) n), '[]'::json)
    )`;
    return JSON.parse(execFileSync('docker', ['exec', container, 'psql', '-XAt', '-U', user,
        '-d', database, '-c', query], { encoding: 'utf8' }).trim());
}

const grid = page => page.getByRole('region', { name: 'Artwork sequence for Browser Sort Gallery' });
const card = (page, artwork) => grid(page).getByRole('article').filter({
    has: page.getByRole('button', { name: `Preview ${artwork.title}`, exact: true }),
});
const handle = (page, artwork) => card(page, artwork).getByRole('button', { name: `Drag ${artwork.title} to reorder`, exact: true });
const events = page => page.evaluate(() => window.galleryOrderFeedback.length);
async function reloadGrid(page, state) {
    await test.step('Reload and verify persisted Grid mode and artwork order', async () => {
        await page.reload({ waitUntil: 'domcontentloaded', timeout: 30_000 });
        await expectGalleryGridMode(page, grid(page));
        await projection(page, state);
        expect(snapshot()).toEqual(state);
    });
}

async function projection(page, state) {
    await expect(grid(page).getByRole('article')).toHaveCount(3);
    await expect.poll(() => grid(page).getByRole('button', { name: /^Preview Browser Sort Artwork/ })
        .evaluateAll(nodes => nodes.map(node => node.getAttribute('aria-label').replace(/^Preview /, ''))))
        .toEqual(state.working.map(a => a.title));
    for (const [index, artwork] of state.working.entries()) {
        await expect(card(page, artwork).locator('.admin-gallery-grid__sequence')).toHaveText(String(index + 1).padStart(2, '0'));
    }
}

async function changed(page, before, eventCount, expectedIds) {
    await expect.poll(() => snapshot().working.map(a => a.id)).toEqual(expectedIds);
    await expect.poll(() => events(page)).toBe(eventCount + 1);
    const after = snapshot();
    expect(after.audits).toBe(before.audits + 1);
    const added = after.notifications.filter(n => !before.notifications.some(old => old.id === n.id));
    expect(added).toHaveLength(1);
    expect(added[0]).toMatchObject({ source_id: `activity:${after.lastAudit}`, status: 'success' });
    expect(await page.evaluate(() => window.galleryOrderFeedback.at(-1).notification))
        .toMatchObject({ notification_id: added[0].id, status: 'success' });
    expect(after.working.map(a => a.position)).toEqual([0, 1, 2]);
    expect(after.committed).toEqual(before.committed);
    expect(after.viewer).toEqual(before.viewer);
    await projection(page, after);
    return after;
}

async function dragBefore(page, source, destination) {
    const target = card(page, destination);
    const sourceHandle = handle(page, source);
    await sourceHandle.scrollIntoViewIfNeeded();
    const start = await sourceHandle.boundingBox();
    const box = await target.boundingBox();
    expect(start).not.toBeNull();
    expect(box).not.toBeNull();
    const x = start.x + start.width / 2;
    const y = start.y + start.height / 2;
    // Sortable's fallback needs a movement to start before the drop movement.
    // These are real mouse events; mobile touch gestures need separate review.
    await page.mouse.move(x, y);
    await page.mouse.down();
    await page.mouse.move(x + 10, y + 10, { steps: 5 });
    await page.mouse.move(box.x + box.width * 0.15, box.y + box.height * 0.25, { steps: 10 });
    await page.mouse.up();
}

test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => {
        window.galleryOrderFeedback = [];
        window.addEventListener('admin-header-notification', event => window.galleryOrderFeedback.push(event.detail));
    });
    await signIn(page);
    const state = snapshot();
    expect(state.working).toHaveLength(3);
    await page.goto(`/admin/pages/gallery/${state.gallery}`, { waitUntil: 'domcontentloaded' });
    await expect(page.getByRole('heading', { name: 'Browser Sort Gallery', exact: true })).toBeVisible();
    // Alpine updates the button and result surface immediately. That alone
    // does not prove Livewire's session-backed preference has been written.
    await test.step('Select Grid and await the actual preference update', async () => {
        await selectGalleryGrid(page, grid(page));
    });
    await projection(page, state);
    const images = grid(page).locator('img');
    await expect(images).toHaveCount(3);
    for (const image of await images.all()) {
        await image.scrollIntoViewIfNeeded();
        await expect.poll(() => image.evaluate(element => element.complete && element.naturalWidth > 0)).toBe(true);
    }
    await grid(page).scrollIntoViewIfNeeded();
});

test('Gallery native handle drag persists Working order with one feedback and silent boundaries', async ({ page, isMobile }, testInfo) => {
    const before = snapshot();
    const [first, middle, last] = before.working;
    await dragBefore(page, last, first);
    const reordered = await changed(page, before, 0, [last.id, first.id, middle.id]);
    expect(reordered.working).not.toEqual(reordered.committed);
    await reloadGrid(page, reordered);

    await expect(card(page, last).getByRole('button', { name: `Move ${last.title} earlier`, exact: true })).toBeDisabled();
    await expect(card(page, middle).getByRole('button', { name: `Move ${middle.title} later`, exact: true })).toBeDisabled();
    const ownBox = await card(page, last).boundingBox();
    await handle(page, last).dragTo(card(page, last), { targetPosition: { x: ownBox.width / 2, y: ownBox.height / 2 } });
    await projection(page, reordered);
    expect(snapshot()).toEqual(reordered);
    expect(await events(page)).toBe(0);

    const moveLater = card(page, last).getByRole('button', { name: `Move ${last.title} later`, exact: true });
    if (isMobile) {
        // The pointer drag above intentionally uses a wide contact sheet in
        // every engine. The device projects must also exercise a real narrow
        // touch interaction, rather than claiming a desktop viewport as mobile.
        const viewport = testInfo.project.use.viewport;
        expect(viewport?.width).toBeLessThan(600);
        await page.setViewportSize(viewport);
        await moveLater.tap();
    } else {
        await moveLater.click();
    }
    const moved = await changed(page, reordered, 0, [first.id, last.id, middle.id]);
    await reloadGrid(page, moved);
});

test('Gallery search, status and readiness block handles until Clear restores native sorting', async ({ page }) => {
    const before = snapshot();
    const controls = page.getByLabel('Gallery controls');
    const trigger = controls.getByRole('button', { name: 'Filters', exact: true });
    const openFilters = async () => {
        if (await trigger.isVisible() && await trigger.getAttribute('aria-expanded') !== 'true') {
            await trigger.click();
            await expect(trigger).toHaveAttribute('aria-expanded', 'true');
        }
    };
    const clear = controls.getByRole('button', { name: 'Clear', exact: true });
    const status = controls.getByRole('combobox', { name: 'Status', exact: true });
    const readiness = controls.getByRole('combobox', { name: 'Filter by publish readiness', exact: true });
    for (const apply of [
        () => page.getByPlaceholder('Title, material, dimensions').fill('Browser Sort Artwork'),
        async () => { await openFilters(); await status.selectOption('published'); },
        async () => { await openFilters(); await readiness.selectOption('ready'); },
    ]) {
        await apply();
        await projection(page, before);
        const handles = grid(page).getByRole('button', { name: /^Clear filters to reorder Browser Sort Artwork/ });
        await expect(handles).toHaveCount(9);
        // Each artwork has a handle and two fallback order actions; all are disabled.
        for (const control of await handles.all()) await expect(control).toBeDisabled();
        expect(snapshot()).toEqual(before);
        expect(await events(page)).toBe(0);
        // Compact Gallery places Clear inside the filter popover; scrolling
        // or a Livewire update can close that popover between actions.
        await openFilters();
        await expect(clear).toBeVisible();
        await clear.click();
        for (const artwork of before.working) await expect(handle(page, artwork)).toBeEnabled();
    }
    if (await trigger.isVisible() && await trigger.getAttribute('aria-expanded') === 'true') {
        await trigger.click();
        await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    }
    const [first, middle, last] = before.working;
    await dragBefore(page, last, first);
    const after = await changed(page, before, 0, [last.id, first.id, middle.id]);
    await reloadGrid(page, after);
});

test('Gallery phone toolbar and List/Dense tables retain usable identity and actions', async ({ page }) => {
    const controls = page.getByLabel('Gallery controls');
    const surface = page.locator('.gallery-workspace__result-surface');
    const table = surface.locator('.gallery-workspace__table');
    for (const width of [320, 390, 430]) {
        await page.setViewportSize({ width, height: 850 });
        for (const action of ['Gallery settings', 'Add artwork', 'Materials']) {
            await expect(controls.getByRole('button', { name: action, exact: true })).toBeVisible();
        }
        const picker = controls.getByRole('combobox', { name: 'Artwork view', exact: true });
        for (const mode of ['list', 'grid', 'dense']) {
            await picker.selectOption(mode);
            const glyph = controls.locator('.media-workspace__view-glyph [data-view-icon]:visible');
            await expect(glyph).toHaveCount(1);
            await expect(glyph).toHaveAttribute('data-view-icon', mode);
        }
        for (const mode of ['List', 'Dense']) {
            await picker.selectOption(mode.toLowerCase());
            await expect(picker).toHaveValue(mode.toLowerCase());
            await expect(surface).toHaveAttribute('data-admin-view-mode', mode.toLowerCase());
            await expect(table).toBeVisible();
            const preview = table.locator('tbody tr').first().locator('.gallery-workspace__media-cell');
            if (mode === 'List') {
                await expect(preview).toBeVisible();
                const image = await preview.boundingBox();
                const title = await table.locator('tbody tr').first().locator('.admin-table__identity').boundingBox();
                expect(image.x + image.width).toBeLessThanOrEqual(title.x + 1);
            } else {
                await expect(preview).toBeHidden();
            }
            const geometry = await table.evaluate(el => {
                const row = el.tBodies[0].rows[0];
                const bounds = node => node.getBoundingClientRect();
                const frame = bounds(el.parentElement);
                const identity = bounds(row.querySelector('.admin-table__identity'));
                const actions = bounds(row.querySelector('.admin-row-actions'));
                const selection = bounds(row.querySelector('td.admin-table__selection'));
                const toolbar = el.closest('.admin-view-switcher').querySelector('.admin-data-controls');
                const search = bounds(toolbar.querySelector('input[type="search"]'));
                const utility = bounds(toolbar.querySelector('.admin-data-controls__utility'));
                const tools = bounds(toolbar);
                return { identity: identity.width, search: search.width, actionsFit: actions.right <= frame.right + 1,
                    selectionFit: selection.right <= frame.right + 1, tableFit: bounds(el).right <= frame.right + 1,
                    toolbarFit: utility.right <= tools.right + 1 };
            });
            expect(geometry.identity).toBeGreaterThan(64);
            expect(geometry.search).toBeGreaterThan(24);
            expect(geometry).toMatchObject({ actionsFit: true, selectionFit: true, tableFit: true, toolbarFit: true });
        }
    }
});

test('Gallery Stage and Settings dialog use identical compact panel controls', async ({ page }) => {
    await page.getByRole('group', { name: 'Gallery editor mode and Artwork navigation' })
        .getByRole('button', { name: 'Settings', exact: true }).click();
    const stage = page.locator('.gallery-stage__settings');
    await expect(stage).toBeVisible();

    async function inspect(surface) {
        const panels = surface.locator('.admin-option-panel');
        const details = panels.filter({ has: surface.getByRole('switch', { name: 'Show Artwork Details', exact: true }) });
        await expect(details).toBeVisible();
        const body = details.locator('.admin-option-panel__body');
        if (!await body.isVisible()) await details.getByRole('button', { name: 'Expand options', exact: true }).click();
        const checkbox = body.getByRole('checkbox', { name: 'Media credits', exact: true });
        await expect(checkbox).toBeVisible();
        const geometry = await surface.locator('.admin-option-panel__body .fi-checkbox-input:visible').evaluateAll(inputs =>
            inputs.map(input => {
                const bounds = input.getBoundingClientRect();
                const row = input.closest('.fi-fo-field-label, .fi-fo-checkbox-list-option');
                const label = row.querySelector('.fi-fo-field-label-content, .fi-fo-checkbox-list-option-label');
                return { width: bounds.width, height: bounds.height, row: row.getBoundingClientRect().height,
                    line: getComputedStyle(label).whiteSpace };
            }));
        expect(geometry.length).toBeGreaterThanOrEqual(6);
        for (const entry of geometry) expect(entry).toEqual(geometry[0]);
        for (const label of await surface.locator('.admin-option-panel__switch .fi-fo-field-label-content:visible, .admin-option-panel__heading:visible').all()) {
            await expect(label).toHaveCSS('white-space', 'nowrap');
        }
        return geometry[0];
    }
    const stageGeometry = await inspect(stage);
    await page.getByRole('button', { name: 'Gallery settings', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Gallery settings', exact: true });
    await expect(dialog).toBeVisible();
    expect(await inspect(dialog)).toEqual(stageGeometry);
});
