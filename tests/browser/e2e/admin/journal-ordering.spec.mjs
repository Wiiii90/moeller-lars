import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { callsLivewireMethod, signIn, updatesLivewireField } from '../../support/admin.mjs';

test.setTimeout(120_000);
test.use({ viewport: { width: 1800, height: 1200 } });

// Read-only evidence from the independently verified disposable database.
function snapshot(template) {
    const container = process.env.PLAYWRIGHT_DATABASE_CONTAINER;
    const database = process.env.PLAYWRIGHT_DATABASE_NAME;
    const user = process.env.PLAYWRIGHT_DATABASE_USER;
    expect(container, 'Supply the verified disposable PostgreSQL container').toBeTruthy();
    expect(database).toBeTruthy();
    expect(user).toBeTruthy();
    const table = { blog: 'blog_posts', exhibitions: 'exhibitions' }[template];
    expect(table).toBeTruthy();
    const section = `(select id from public.site_sections where slug='browser-sort-${template}')`;
    const fields = template === 'blog' ? 'id,title,position' : 'id,title,starts_on,ends_on';
    const order = template === 'blog' ? 'e.position,e.id' : 'e.id';
    const entries = schema => `(select json_agg(e order by ${order}) from
        (select ${fields} from ${schema}.${table} where site_section_id=${section}) e)`;
    const query = `select json_build_object('section',${section},'working',${entries('public')},
        'committed',${entries('committed')},'audits',(select count(*) from audit_events),
        'lastAudit',(select json_build_object('id',id,'action',action) from audit_events order by id desc limit 1),
        'notifications',coalesce((select json_agg(n order by n.id) from
            (select id,source_id,status from admin_notifications) n),'[]'::json))`;
    return JSON.parse(execFileSync('docker', ['exec', container, 'psql', '-XAt', '-U', user,
        '-d', database, '-c', query], { encoding: 'utf8' }).trim());
}

const rows = page => page.locator('.journal-table tbody > tr');
const row = (page, entry) => rows(page).filter({ has: page.getByRole('button', { name: `Drag ${entry.title} to reorder`, exact: true }) });
const handle = (page, entry) => row(page, entry).getByRole('button', { name: `Drag ${entry.title} to reorder`, exact: true });
const events = page => page.evaluate(() => window.journalOrderFeedback.length);

async function projection(page, entries) {
    await expect.poll(() => rows(page).evaluateAll(nodes => nodes.map(node => ({
        title: node.querySelector('.admin-drag-handle').getAttribute('aria-label').slice(5, -11),
        position: Number(node.querySelector('.admin-position').textContent.trim()),
    })))).toEqual(entries.map(entry => ({ title: entry.title, position: entry.position })));
}

async function changed(page, template, before, eventCount, expectedIds) {
    await expect.poll(() => snapshot(template).working.map(e => e.id)).toEqual(expectedIds);
    await expect.poll(() => events(page)).toBe(eventCount + 1);
    const after = snapshot(template);
    expect(after.audits).toBe(before.audits + 1);
    expect(after.lastAudit.action).toBe('blog_post.reordered');
    const added = after.notifications.filter(n => !before.notifications.some(old => old.id === n.id));
    expect(added).toHaveLength(1);
    expect(added[0]).toMatchObject({ status: 'success', source_id: `activity:${after.lastAudit.id}` });
    expect(await page.evaluate(() => window.journalOrderFeedback.at(-1).notification))
        .toMatchObject({ status: 'success', notification_id: added[0].id });
    expect(after.working.map(e => e.position)).toEqual(Array.from({ length: 26 }, (_, i) => i + 1));
    expect(after.committed).toEqual(before.committed);
    await projection(page, after.working);
    return after;
}

async function dragBefore(page, source, target) {
    await handle(page, source).dragTo(row(page, target), { targetPosition: { x: 15, y: 12 } });
}

test('Blog: native drag, filter and pagination guards preserve canonical Working order', async ({ page }) => {
    const template = 'blog';
    await page.addInitScript(() => {
        window.journalOrderFeedback = [];
        window.addEventListener('admin-header-notification', event => window.journalOrderFeedback.push(event.detail));
    });
    await signIn(page);
    let state = snapshot(template);
    expect(state.working).toHaveLength(26);
    await page.goto(`/admin/pages/journal/${state.section}`);
    await projection(page, state.working);
    const [first, second, third] = state.working;
    await dragBefore(page, third, first);
    state = await changed(page, template, state, 0, [third.id, first.id, second.id, ...state.working.slice(3).map(e => e.id)]);
    expect(state.working).not.toEqual(state.committed);
    await page.reload();
    await projection(page, state.working);
    expect(snapshot(template)).toEqual(state);

    await expect(row(page, state.working[0]).getByRole('button', { name: `Move ${state.working[0].title} up`, exact: true })).toBeDisabled();
    const last = state.working.at(-1);
    await expect(row(page, last).getByRole('button', { name: `Move ${last.title} down`, exact: true })).toBeDisabled();
    await handle(page, third).dragTo(row(page, third), { targetPosition: { x: 15, y: 20 } });
    expect(snapshot(template)).toEqual(state);
    expect(await events(page)).toBe(0);

    const search = page.getByPlaceholder('Title or excerpt');
    const clear = page.getByRole('button', { name: 'Clear', exact: true });
    const filtersTrigger = page.getByRole('button', { name: 'Filters', exact: true });
    const openFilters = async () => {
        if (await filtersTrigger.getAttribute('aria-expanded') !== 'true') await filtersTrigger.click();
    };
    await search.fill(`Browser ${template} entry`);
    for (const control of await page.getByRole('button', { name: /^Drag Browser/ }).all()) await expect(control).toBeDisabled();
    // Explicit moves remain canonical and usable while Drag is unavailable.
    await row(page, third).getByRole('button', { name: `Move ${third.title} down`, exact: true }).click();
    const expected = state.working.map(e => e.id);
    [expected[0], expected[1]] = [expected[1], expected[0]];
    state = await changed(page, template, state, 0, expected);
    await openFilters();
    await clear.click();
    await expect(handle(page, third)).toBeEnabled();
    const feedbackCount = await events(page);

    const filters = [async () => {
        await openFilters();
        await page.getByRole('combobox', { name: 'Status', exact: true }).selectOption('published');
    }];
    for (const apply of filters) {
        await apply();
        await projection(page, state.working);
        const handles = page.getByRole('button', { name: /^Drag Browser/ });
        await expect(handles).toHaveCount(26);
        for (const control of await handles.all()) await expect(control).toBeDisabled();
        expect(snapshot(template)).toEqual(state);
        expect(await events(page)).toBe(feedbackCount);
        await openFilters();
        await clear.click();
        await expect(handle(page, third)).toBeEnabled();
    }

    await page.keyboard.press('Escape');
    const size = page.getByRole('button', { name: 'Blog posts per page', exact: true });
    await size.click();
    await page.getByRole('option', { name: '25', exact: true }).click();
    await projection(page, state.working.slice(0, 25));
    for (const control of await page.getByRole('button', { name: /^Drag Browser/ }).all()) await expect(control).toBeDisabled();
    await page.getByRole('button', { name: 'Next', exact: true }).click();
    await projection(page, state.working.slice(25));
    await expect(handle(page, last)).toBeDisabled();
    await size.click();
    await page.getByRole('option', { name: '50', exact: true }).click();
    await projection(page, state.working);
    await expect(handle(page, third)).toBeEnabled();
    expect(snapshot(template)).toEqual(state);
    expect(await events(page)).toBe(feedbackCount);
    const [a, b, c] = state.working;
    await dragBefore(page, c, a);
    state = await changed(page, template, state, feedbackCount, [c.id, a.id, b.id, ...state.working.slice(3).map(e => e.id)]);
    await page.reload();
    await projection(page, state.working);
    expect(snapshot(template)).toEqual(state);
});

test('Exhibitions: chronological rows remain stable across filtering and pagination without manual reorder controls', async ({ page }) => {
    await signIn(page);
    const before = snapshot('exhibitions');
    // The existing fixture contains 26 equally dated past events. Equal dates
    // are ordered by saved identity, not by an obsolete manual rank.
    expect(before.working).toHaveLength(26);
    expect(new Set(before.working.map(entry => entry.starts_on)).size).toBe(1);
    expect(new Set(before.working.map(entry => entry.ends_on)).size).toBe(1);
    const titles = before.working.map(entry => entry.title);
    await page.goto(`/admin/pages/journal/${before.section}`, { waitUntil: 'domcontentloaded', timeout: 30_000 });
    const identity = rows(page).locator('td.journal-col--identity strong');
    const size = page.getByRole('button', { name: 'Exhibitions per page', exact: true });
    const setSize = async value => {
        if ((await size.innerText()).trim() !== String(value)) {
            await size.click();
            const [response] = await Promise.all([
                page.waitForResponse(result => updatesLivewireField(result.request(), 'pageSize')),
                page.getByRole('listbox', { name: 'Exhibitions per page', exact: true })
                    .getByRole('option', { name: String(value), exact: true }).click(),
            ]);
            expect(response.ok()).toBe(true);
        }
        await expect(size).toHaveText(String(value));
    };
    // pageSize is a session-backed preference shared by Journal workspaces.
    // Establish the intended full-list baseline via its actual control.
    await setSize(50);
    await expect(identity).toHaveText(titles);
    await expect(page.getByRole('columnheader', { name: 'Position', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: /^Drag Browser exhibitions entry/ })).toHaveCount(0);
    await expect(page.getByRole('button', { name: /^Move Browser exhibitions entry/ })).toHaveCount(0);

    const search = page.getByPlaceholder('Title, venue, place or date');
    const clear = page.getByRole('button', { name: 'Clear', exact: true });
    const filtersTrigger = page.getByRole('button', { name: 'Filters', exact: true });
    const openFilters = async () => {
        if (await filtersTrigger.getAttribute('aria-expanded') !== 'true') await filtersTrigger.click();
    };
    const timing = page.getByRole('combobox', { name: 'Timing', exact: true });
    const update = async (label, action, matches) => {
        await test.step(label, async () => {
            const [response] = await Promise.all([
                page.waitForResponse(result => matches(result.request())),
                action(),
            ]);
            expect(response.ok()).toBe(true);
        });
    };
    const reset = async () => {
        await openFilters();
        await update('Clear actual Journal filters', () => clear.click(),
            request => callsLivewireMethod(request, 'resetFilters'));
        await expect(search).toHaveValue('');
        await expect(timing).toHaveValue('any');
        await expect(clear).toBeDisabled();
        await expect(identity).toHaveText(titles);
    };
    await update('Search for final Exhibition', () => search.fill(titles.at(-1)),
        request => updatesLivewireField(request, 'search'));
    await expect(identity).toHaveText([titles.at(-1)]);
    await reset();

    // All 26 fixture events are past. The rows alone would also match before
    // the filter request finished, so explicitly prove the changed filter.
    await openFilters();
    await update('Apply Past timing filter', () => timing.selectOption('past'),
        request => updatesLivewireField(request, 'timingFilter'));
    await expect(timing).toHaveValue('past');
    await expect(clear).toBeEnabled();
    await expect(identity).toHaveText(titles);
    await reset();
    await page.keyboard.press('Escape');
    await setSize(25);
    await expect(identity).toHaveText(titles.slice(0, 25));
    await update('Navigate to second Exhibition page',
        () => page.getByRole('button', { name: 'Next', exact: true }).click(),
        request => callsLivewireMethod(request, 'nextPage'));
    await expect(identity).toHaveText(titles.slice(25));
    await setSize(50);
    await expect(identity).toHaveText(titles);
    expect(snapshot('exhibitions')).toEqual(before);
});

test('Blog uses the shared five-action rail with aligned header and row axes at each density', async ({ page }) => {
    await signIn(page);
    const state = snapshot('blog');
    await page.goto(`/admin/pages/journal/${state.section}`);
    const table = page.locator('.journal-table--blog');
    const rail = table.locator('tbody .admin-row-actions');
    await expect(rail).toHaveCount(26);
    for (const width of [1800, 1440, 1100, 768, 390]) {
        await page.setViewportSize({ width, height: 900 });
        await expect.poll(() => table.evaluate(node => {
            const heading = node.querySelector('.admin-row-actions-heading').getBoundingClientRect();
            const frame = node.closest('.admin-table').getBoundingClientRect();
            const rows = [...node.querySelectorAll('tbody .admin-row-actions')];
            const boxes = rows.map(row => [...row.querySelectorAll(':scope > .admin-action')].map(action => action.getBoundingClientRect()));
            const first = boxes[0];
            return rows.every((row, i) => {
                const b = row.getBoundingClientRect();
                const select = row.closest('tr').querySelector('.admin-table__selection').getBoundingClientRect();
                return row.classList.contains('admin-row-actions--move-state-delete') &&
                    Math.abs(b.left - heading.left) <= 1 &&
                    b.right <= Math.min(frame.right, select.left) + 1 &&
                    boxes[i].length === 5 && boxes[i].every((box, j) =>
                        Math.abs(box.left - first[j].left) <= 1 &&
                        (j === 0 || box.left >= boxes[i][j - 1].right - 1) &&
                        box.right <= select.left + 1);
            });
        }), { message: 'Five aligned action slots at ' + width + 'px' }).toBe(true);
    }
    await expect(table.getByRole('button', { name: 'Schedule', exact: true })).toHaveCount(0);
});

test('Blog Edit uses switched editorial panels and plain conditional cover options', async ({ page }) => {
    await signIn(page);
    const state = snapshot('blog');
    await page.goto(`/admin/pages/journal/${state.section}`);
    const open = async title => {
        const entry = state.working.find(item => item.title === title);
        expect(entry).toBeTruthy();
        await row(page, entry).getByRole('button', { name: 'Edit', exact: true }).click();
        await expect(page.getByRole('heading', { name: 'Edit post', exact: true })).toBeVisible();
        return page.locator('.fi-modal-open.admin-dialog--edit, .fi-modal-open .admin-dialog--edit').first();
    };
    const dialog = await open('Browser blog entry 26');
    const control = (name) => dialog.locator(`[data-admin-control="${name}"]`);
    for (const name of ['excerpt_enabled', 'text_enabled', 'gallery_enabled', 'schedule_enabled']) {
        await expect(control(name)).toBeVisible();
    }
    await expect(control('cover_alignment')).toBeVisible();
    await expect(control('cover_scale_percent')).toBeVisible();
    const geometry = await control('cover_alignment').evaluate(node => {
        const size = node.closest('.admin-dialog--edit').querySelector('[data-admin-control="cover_scale_percent"]');
        return {
            framed: !!node.closest('.admin-option-panel'),
            sameRow: Math.abs(node.getBoundingClientRect().top - size.getBoundingClientRect().top) <= 1,
        };
    });
    expect(geometry).toEqual({ framed: false, sameRow: true });
    await expect(dialog.getByText('Leave empty for no schedule', { exact: false })).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(page.getByRole('heading', { name: 'Edit post', exact: true })).toBeHidden();

    await open('Browser blog entry 25');
    await expect(control('cover_alignment')).toBeHidden();
    await expect(control('cover_scale_percent')).toBeHidden();
});
