import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signIn } from '../../support/admin.mjs';

test.setTimeout(120_000);

test('equivalent admin stages retain one height across viewport transitions', async ({ page }) => {
    await signIn(page);
    let commonHeight;
    for (const path of ['/admin/dashboard', '/admin/pages', '/admin/activity', '/admin/storage']) {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(path);
        const stage = page.locator('.admin-visual-stage').first();
        await expect(stage).toBeVisible();
        const desktopHeight = await stage.evaluate(el => el.getBoundingClientRect().height);
        commonHeight ??= desktopHeight;
        expect(Math.abs(desktopHeight - commonHeight), path + ' desktop stage height').toBeLessThan(1);
        const preview = stage.locator('.admin-visual-stage__preview-pane');
        if (await preview.count()) {
            await page.setViewportSize({ width: 1323, height: 900 });
            await expect(preview).toBeVisible();
            expect(Math.abs(await stage.evaluate(el => el.getBoundingClientRect().height) - commonHeight)).toBeLessThan(1);
        }
        await page.setViewportSize({ width: 390, height: 850 });
        if (await preview.count()) await expect(preview).toBeVisible();
        await expect.poll(async () => Math.abs(await stage.evaluate(el => el.getBoundingClientRect().height) - commonHeight),
            { message: path + ' mobile stage height' }).toBeLessThan(1);
    }
});

test('Dashboard action and selection follow the same workspace density as Pages', async ({ page }) => {
    await signIn(page);
    for (const width of [1440, 1323, 1024, 1023, 950, 865, 864, 390]) {
        await page.setViewportSize({ width, height: 900 });
        for (const [path, name] of [['/admin/dashboard', 'Dashboard settings'], ['/admin/pages', 'Page settings']]) {
            await page.goto(path);
            const toolbar = page.locator('.admin-data-controls--dashboard-responsive').first();
            const action = toolbar.getByRole('button', { name });
            const label = action.locator('.admin-action__label');
            const selectionLabel = toolbar.locator('.admin-selection__trigger-text');
            await expect(action).toBeVisible();
            const compact = await toolbar.evaluate(el => !matchMedia('(width >= 64rem)').matches || el.closest('.admin-workspace').clientWidth <= 54 * parseFloat(getComputedStyle(document.documentElement).fontSize));
            if (compact) {
                await expect(label).toBeHidden();
                await expect(selectionLabel).toBeHidden();
            } else {
                await expect(label).toBeVisible();
                await expect(selectionLabel).toBeVisible();
            }
        }
    }
});

test('Activity phone tables retain identity, actions and selection inside their frame', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/activity');
    for (const width of [320, 390, 430]) {
        await page.setViewportSize({ width, height: 850 });
        for (const [name, selector, identity] of [
            ['Activity events', '.activity-events-table', '.activity-change-cell'],
            ['Commits', '.activity-commits-table', '.activity-commit-summary'],
        ]) {
            await page.getByRole('button', { name, exact: true }).click();
            const table = page.locator(selector);
            await expect(table).toBeVisible();
            const row = table.locator('tbody tr:visible').filter({ has: page.locator(identity) }).first();
            await expect(row).toBeVisible();
            const geometry = await row.evaluate((el, identity) => {
                const frame = el.closest('.admin-table').getBoundingClientRect();
                const primary = el.querySelector(identity).getBoundingClientRect();
                const actions = el.querySelector('.admin-row-actions').getBoundingClientRect();
                const selection = el.querySelector('td.admin-table__selection').getBoundingClientRect();
                return { identity: primary.width, actionsFit: actions.right <= frame.right + 1,
                    selectionFit: selection.right <= frame.right + 1 };
            }, identity);
            expect(geometry.identity).toBeGreaterThan(64);
            expect(geometry).toMatchObject({ actionsFit: true, selectionFit: true });
        }
    }
});

async function expectPhoneRow(row, selectors) {
    await expect(row).toBeVisible();
    const geometry = await row.evaluate((el, selectors) => {
        const frame = el.closest('.admin-table').getBoundingClientRect();
        return selectors.map(selector => {
            const node = el.querySelector(selector);
            if (!node) return { selector, present: false };
            const box = node.getBoundingClientRect();
            return { selector, present: true, width: box.width, height: box.height,
                inside: box.left >= frame.left - 1 && box.right <= frame.right + 1 };
        });
    }, selectors);
    for (const cell of geometry) {
        expect(cell.present, cell.selector).toBe(true);
        expect(cell.width, cell.selector).toBeGreaterThan(0);
        expect(cell.height, cell.selector).toBeGreaterThan(0);
        expect(cell.inside, cell.selector).toBe(true);
    }
    const identity = geometry[0];
    expect(identity.width, identity.selector + ' readable identity').toBeGreaterThan(64);
}

test('Pages and Custom Page hierarchies fit names, actions and selection on phones', async ({ page }) => {
    await signIn(page);
    const manifest = process.env.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE;
    expect(manifest, 'Supply the isolated browser fixture manifest').toBeTruthy();
    const { componentOrdering } = JSON.parse(readFileSync(manifest, 'utf8'));
    expect(componentOrdering?.id).toBeGreaterThan(0);
    for (const [path, row, identity, type] of [
        ['/admin/pages', '.admin-pages__row', '.admin-pages__page', '.admin-pages__type'],
        ['/admin/pages/custom/' + componentOrdering.id, '.custom-page-component__header', '.custom-page-component__name', '.custom-page-component__type'],
    ]) {
        await page.goto(path);
        for (const width of [320, 390, 430, 768]) {
            await page.setViewportSize({ width, height: 850 });
            const rows = page.locator(row).filter({ visible: true });
            await expect(rows.first()).toBeVisible();
            for (const item of await rows.all()) {
                const layout = await item.evaluate((el, [name, type]) => {
                    const row = el.getBoundingClientRect();
                    const rect = selector => el.querySelector(selector).getBoundingClientRect();
                    const identity = rect(name);
                    const component = rect(type);
                    const actions = rect('.admin-hierarchy__action-cell');
                    const selection = rect('.admin-hierarchy__selection');
                    return {
                        rowCount: getComputedStyle(el).gridTemplateRows.trim().split(/\s+/).length,
                        nameWidth: identity.width,
                        typeWidth: component.width,
                        actionWidth: actions.width,
                        selectionWidth: selection.width,
                        noOverlap: identity.right <= component.left + 1
                            && component.right <= actions.left + 1
                            && actions.right <= selection.left + 1
                            && selection.right <= row.right + 1,
                    };
                }, [identity, type]);
                expect(layout.rowCount).toBe(1);
                expect(layout.nameWidth).toBeGreaterThan(0);
                expect(layout.typeWidth).toBeGreaterThan(0);
                expect(layout.actionWidth).toBeGreaterThan(40);
                expect(layout.selectionWidth).toBeGreaterThan(32);
                expect(layout.noOverlap).toBe(true);
            }
            if (width <= 430) {
                const actions = rows.first().locator('.admin-hierarchy__action-cell');
                await expect(actions.locator('[data-admin-row-action="edit"]')).toBeVisible();
                await expect(actions.getByRole('button', { name: /More actions for/ })).toHaveCount(0);
            }
        }
        if (row === '.custom-page-component__header') {
            await page.setViewportSize({ width: 390, height: 850 });
            await expect(page.getByRole('button', { name: 'Filters', exact: true })).toBeVisible();
            await expect(page.getByRole('searchbox').first()).toBeVisible();
        }
    }
});

test('Dashboard and Storage keep identity and actions visible on phones', async ({ page }) => {
    await signIn(page);
    for (const width of [320, 390, 430]) {
        await page.setViewportSize({ width, height: 850 });
        await page.goto('/admin/dashboard');
        const dashboardRow = page.locator('.admin-dashboard__feed-row:visible').first();
        await expectPhoneRow(dashboardRow, ['.admin-data-title', '.admin-dashboard__ordering', '.admin-row-actions', '.admin-table__selection']);
        await page.goto('/admin/storage');
        const picker = page.getByRole('combobox', { name: 'Media view', exact: true });
        const glyph = page.locator('.media-workspace__view-glyph [data-view-icon]:visible');
        for (const mode of ['grid', 'dense', 'list']) {
            await picker.selectOption(mode);
            await expect(glyph).toHaveCount(1);
            await expect(glyph).toHaveAttribute('data-view-icon', mode);
        }
        const storageRow = page.locator('.media-workspace__table tbody tr:visible').first();
        await expectPhoneRow(storageRow, ['.media-workspace__identity', '.admin-row-actions', '.media-workspace__selection-cell']);
        const preview = storageRow.locator('.media-workspace__thumb');
        await expect(preview).toBeVisible();
        const previewBounds = await preview.boundingBox();
        const identityBounds = await storageRow.locator('.media-workspace__identity').boundingBox();
        expect(previewBounds.x + previewBounds.width).toBeLessThanOrEqual(identityBounds.x + 1);
        await picker.selectOption('dense');
        await expect(preview).toBeHidden();
    }
});
