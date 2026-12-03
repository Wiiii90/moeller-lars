import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signIn, updatesLivewireField } from '../../support/admin.mjs';

test.setTimeout(120_000);
test.use({ viewport: { width: 1800, height: 1200 } });

// Read-only evidence from the independently verified disposable browser DB.
function readDatabase(query) {
    const container = process.env.PLAYWRIGHT_DATABASE_CONTAINER;
    const database = process.env.PLAYWRIGHT_DATABASE_NAME;
    const user = process.env.PLAYWRIGHT_DATABASE_USER;
    expect(container, 'Supply the verified disposable PostgreSQL container').toBeTruthy();
    expect(database).toBeTruthy();
    expect(user).toBeTruthy();
    return JSON.parse(execFileSync('docker', ['exec', container, 'psql', '-XAt', '-U', user,
        '-d', database, '-c', query], { encoding: 'utf8' }).trim());
}

function snapshot() {
    return readDatabase(`select json_build_object(
        'pages', (select json_agg(p order by p.parent_id nulls first, p.position, p.id)
            from (select id, parent_id, position, is_home, type, title from public.site_sections) p),
        'committed', (select json_agg(p order by p.id) from
            (select id, parent_id, position, is_home from committed.site_sections) p),
        'audits', (select count(*) from audit_events),
        'lastAudit', (select max(id) from audit_events),
        'notifications', coalesce((select json_agg(n order by n.id) from
            (select id, source_id, status from admin_notifications) n), '[]'::json),
        'reorders', (select count(*) from audit_events where action = 'site_section.reordered')
    )`);
}

const row = (page, id) => page.locator(`[data-section-id="${id}"]`);
const roots = state => state.pages.filter(p => p.parent_id === null).sort((a, b) => a.position - b.position);

async function expectProjection(page, state) {
    const ordered = roots(state);
    expect(ordered[0].is_home).toBe(true);
    await expect.poll(() => page.locator('[data-depth="0"]').evaluateAll(nodes => nodes.map(n => Number(n.dataset.sectionId))))
        .toEqual(ordered.map(p => p.id));
    for (const [index, item] of ordered.entries()) {
        await expect(row(page, item.id).locator('.admin-position')).toHaveText(String(index + 1));
    }
    await expect(row(page, ordered[0].id).locator('[data-hierarchy-drag-handle]')).toHaveCount(0);
}

// Measure the native receiver after starting the pointer gesture. Empty child
// groups deliberately occupy no resting height and become targets during drag.
async function drag(page, handle, target, fraction = 0.35, parentRow = null) {
    await (parentRow ?? target).scrollIntoViewIfNeeded();
    await handle.scrollIntoViewIfNeeded();
    const from = await handle.boundingBox();
    expect(from).not.toBeNull();
    const start = { x: from.x + from.width / 2, y: from.y + from.height / 2 };
    await page.mouse.move(start.x, start.y);
    await page.mouse.down();
    try {
        await page.mouse.move(start.x + 12, start.y, { steps: 6 });
        if (parentRow !== null) {
            await expect.poll(async () => (await target.boundingBox())?.height ?? 0,
                { message: 'Eligible empty child group must expose a native landing area during drag' }).toBeGreaterThan(0);
        }
        const to = await target.boundingBox();
        expect(to).not.toBeNull();
        const rail = parentRow === null ? await target.locator('.admin-position').boundingBox() : null;
        const x = rail ? rail.x + rail.width / 2 : to.x + to.width / 2;
        const y = to.y + to.height * fraction;
        await page.mouse.move(x, y, { steps: 18 });
        // Sortable can move the placeholder while the pointer traverses the list.
        // Re-evaluate the receiving group, not stale coordinates from idle DOM.
        if (parentRow !== null) {
            const receiver = await target.boundingBox();
            expect(receiver).not.toBeNull();
            await page.mouse.move(receiver.x + receiver.width / 2, receiver.y + receiver.height * fraction, { steps: 5 });
        } else {
            await page.mouse.move(x, y);
        }
    } finally {
        await page.mouse.up();
    }
}

async function expectChange(page, before, eventCount) {
    await expect.poll(() => snapshot().reorders).toBe(before.reorders + 1);
    const added = state => state.notifications.filter(n => !before.notifications.some(old => old.id === n.id));
    await expect.poll(() => added(snapshot()).length).toBe(1);
    const after = snapshot();
    expect(after.audits).toBe(before.audits + 1);
    expect(after.committed).toEqual(before.committed);
    expect(added(after)).toEqual([{ id: added(after)[0].id, source_id: `activity:${after.lastAudit}`, status: 'success' }]);
    await expect.poll(() => page.evaluate(() => window.pageOrderFeedback.length)).toBe(eventCount + 1);
    expect(await page.evaluate(() => window.pageOrderFeedback.at(-1).notification))
        .toMatchObject({ notification_id: added(after)[0].id, status: 'success' });
    await expectProjection(page, after);
    return after;
}

test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => {
        window.pageOrderFeedback = [];
        window.addEventListener('admin-header-notification', event => window.pageOrderFeedback.push(event.detail));
    });
    await signIn(page);
    await page.goto('/admin/pages', { waitUntil: 'domcontentloaded', timeout: 30_000 });
    // Ordering is intentionally disabled while the hierarchy is paginated.
    // Other browser tests create unique drafts; choose the existing largest
    // page size instead of depending on the seed fitting the default 25 rows.
    const size = page.getByRole('button', { name: 'Pages per page', exact: true });
    if ((await size.innerText()).trim() !== '100') {
        await size.click();
        const [response] = await Promise.all([
            page.waitForResponse(result => updatesLivewireField(result.request(), 'perPage'), { timeout: 20_000 }),
            page.getByRole('option', { name: '100', exact: true }).click(),
        ]);
        expect(response.ok()).toBe(true);
    }
    await expect(size).toHaveText('100');
    await expect(page.getByLabel('Pages pagination').getByRole('button', { name: 'Next', exact: true })).toBeDisabled();
});

test('Pages native root drag persists order, keeps Home first and leaves no-ops silent', async ({ page }) => {
    const before = snapshot();
    const [first, second] = roots(before).filter(p => /^Browser fixture page [12]$/.test(p.title));
    expect(first.parent_id).toBeNull();
    expect(second.parent_id).toBeNull();
    await drag(page, row(page, second.id).getByRole('button', { name: /^Drag / }), row(page, first.id));
    const after = await expectChange(page, before, 0);
    expect(after.pages.find(p => p.id === second.id).parent_id).toBeNull();
    const expectedOrder = roots(before).map(p => p.id);
    const firstIndex = expectedOrder.indexOf(first.id);
    const secondIndex = expectedOrder.indexOf(second.id);
    [expectedOrder[firstIndex], expectedOrder[secondIndex]] = [second.id, first.id];
    expect(roots(after).map(p => p.id)).toEqual(expectedOrder);
    expect(roots(after).map(p => p.position)).toEqual(roots(after).map((_, index) => (index + 1) * 10));
    await page.reload();
    await expectProjection(page, after);

    // A real gesture released within its own row must not report a mutation.
    const feedback = await page.evaluate(() => window.pageOrderFeedback.length);
    await drag(page, row(page, second.id).getByRole('button', { name: /^Drag / }), row(page, second.id), 0.5);
    await expectProjection(page, after);
    expect(snapshot()).toEqual(after);
    expect(await page.evaluate(() => window.pageOrderFeedback.length)).toBe(feedback);

    const move = row(page, second.id).getByRole('button', { name: /^Move .* down$/ });
    await expect(move).toBeEnabled();
    await move.click();
    await expectChange(page, after, feedback);
});

test('Pages native cross-group drag persists hierarchy and filtered views disable ordering', async ({ page }) => {
    const before = snapshot();
    const parent = before.pages.find(p => p.title === 'Browser fixture page 1');
    const child = before.pages.find(p => p.title === 'Browser fixture page 2');
    const children = page.getByRole('rowgroup', { name: `Child pages under ${parent.title}`, exact: true });
    await expect(children).toHaveAttribute('data-drop-target', 'true');
    await drag(page, row(page, child.id).getByRole('button', { name: /^Drag / }), children, 0.5, row(page, parent.id));
    const nested = await expectChange(page, before, 0);
    expect(nested.pages.find(p => p.id === child.id)).toMatchObject({ parent_id: parent.id, position: 10 });
    await expect(children.locator(`[data-section-id="${child.id}"]`)).toHaveAttribute('data-depth', '1');
    await page.reload();
    await expect(row(page, child.id)).toHaveAttribute('data-parent-id', String(parent.id));
    await expectProjection(page, nested);

    await drag(page, row(page, child.id).getByRole('button', { name: /^Drag / }), row(page, parent.id));
    let restored = await expectChange(page, nested, 0);
    expect(restored.pages.find(p => p.id === child.id).parent_id).toBeNull();
    await page.reload();
    await expectProjection(page, restored);
    await expect(row(page, child.id)).toHaveAttribute('data-depth', '0');

    // The now-empty destination must accept the child from the opposite side.
    expect(roots(restored).findIndex(p => p.id === child.id))
        .toBeLessThan(roots(restored).findIndex(p => p.id === parent.id));
    await drag(page, row(page, child.id).getByRole('button', { name: /^Drag / }), children, 0.5, row(page, parent.id));
    const nestedAgain = await expectChange(page, restored, 0);
    expect(nestedAgain.pages.find(p => p.id === child.id).parent_id).toBe(parent.id);
    await page.reload();
    await drag(page, row(page, child.id).getByRole('button', { name: /^Drag / }), row(page, parent.id));
    restored = await expectChange(page, nestedAgain, 0);
    expect(restored.pages.find(p => p.id === child.id).parent_id).toBeNull();
    await page.reload();

    await page.getByPlaceholder('Search pages').fill('Browser fixture page');
    const handles = page.locator('[data-hierarchy-drag-handle]');
    await expect(handles).toHaveCount(2);
    for (const handle of await handles.all()) await expect(handle).toBeDisabled();
    await expect(row(page, child.id).getByRole('button', { name: /^Move .* down$/ })).toBeDisabled();
    const filtered = snapshot();
    await drag(page, handles.last(), row(page, parent.id));
    expect(snapshot()).toEqual(filtered);
    expect(await page.evaluate(() => window.pageOrderFeedback.length)).toBe(0);
    await page.getByPlaceholder('Search pages').fill('');
    await expect(row(page, child.id).getByRole('button', { name: /^Drag / })).toBeEnabled();
    await expectProjection(page, restored);
});

test('Custom Page native table drag enters empty Layouts, transfers the final child and preserves its identity', async ({ page }) => {
    const manifest = process.env.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE;
    expect(manifest, 'Supply the isolated browser fixture manifest').toBeTruthy();
    const { componentOrdering } = JSON.parse(readFileSync(manifest, 'utf8'));
    expect(componentOrdering?.id).toBeGreaterThan(0);
    const section = Number(componentOrdering.id);
    expect(Number.isSafeInteger(section)).toBe(true);

    const state = () => readDatabase(`select json_build_object(
        'working', (select blocks from public.custom_page_settings where site_section_id=${section}),
        'committed', (select blocks from committed.custom_page_settings where site_section_id=${section}),
        'audits', (select count(*) from audit_events where action='site_section.page_components_reordered')
    )`);
    const before = state();
    const moving = before.working.find(block => block.name === 'Movable statement');
    const first = before.working.find(block => block.name === 'First Layout');
    const second = before.working.find(block => block.name === 'Second Layout');
    expect(moving.layout_area_id ?? null).toBeNull();
    expect(first.areas).toHaveLength(1);
    expect(second.areas).toHaveLength(1);

    await page.goto('/admin/pages/custom/' + section, { waitUntil: 'domcontentloaded', timeout: 30_000 });
    const table = page.getByRole('region', { name: 'Page component sequence' });
    const component = name => table.locator('.custom-page-component__header').filter({
        has: page.getByText(name, { exact: true }),
    });
    const destination = name => table.locator('[aria-label="Components inside ' + name + '"]');
    let audits = before.audits;
    const expectPlacement = async (layout) => {
        await expect.poll(() => state().working.find(block => block.id === moving.id).layout_area_id)
            .toBe(layout.areas[0].id);
        audits += 1;
        await expect.poll(() => state().audits).toBe(audits);
        expect(state().working.find(block => block.id === moving.id).body).toBe(moving.body);
        expect(state().committed).toEqual(before.committed);
        await expect(destination(layout.name).locator('.custom-page-component__name')).toHaveText([moving.name]);
    };

    await drag(page, component(moving.name).getByRole('button', { name: /^Drag / }), destination(first.name), 0.5, component(first.name));
    await expectPlacement(first);
    await page.reload();
    await expect(destination(first.name).locator('.custom-page-component__name')).toHaveText([moving.name]);

    await drag(page, component(moving.name).getByRole('button', { name: /^Drag / }), destination(second.name), 0.5, component(second.name));
    await expectPlacement(second);
    await expect(destination(first.name).locator('.custom-page-component__name')).toHaveCount(0);
    await drag(page, component(moving.name).getByRole('button', { name: /^Drag / }), destination(first.name), 0.5, component(first.name));
    await expectPlacement(first);

    await drag(page, component(moving.name).getByRole('button', { name: /^Drag / }), component(first.name));
    await expect.poll(() => state().working.find(block => block.id === moving.id).layout_area_id ?? null).toBeNull();
    await expect.poll(() => state().audits).toBe(audits + 1);
    await page.reload();
    await expect(destination(first.name).locator('.custom-page-component__name')).toHaveCount(0);
    expect(state().working.find(block => block.id === moving.id).body).toBe(moving.body);
    expect(state().committed).toEqual(before.committed);

    await page.getByRole('button', { name: 'Page layout', exact: true }).click();
    const canvas = page.getByLabel('Page layout canvas', { exact: true });
    await expect(canvas).toBeVisible({ timeout: 15_000 });
    const firstCell = canvas.locator('.custom-page-layout-stage__layout').filter({
        has: page.getByText(first.name, { exact: true }),
    }).locator('.custom-page-layout-stage__cell').first();
    const dropArea = firstCell.locator(':scope > .custom-page-layout-stage__flow');
    await drag(page, canvas.getByRole('button', { name: 'Move ' + moving.name, exact: true }), dropArea, 0.5, firstCell);
    await expect.poll(() => state().working.find(block => block.id === moving.id).layout_area_id)
        .toBe(first.areas[0].id);
    await expect.poll(() => state().audits).toBe(audits + 2);
    await expect(dropArea.getByText(moving.name, { exact: true })).toBeVisible();
    expect(state().working.find(block => block.id === moving.id).body).toBe(moving.body);
    expect(state().committed).toEqual(before.committed);
});
