import { randomUUID } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { adminDialogWindow, callsLivewireMethod, createCustomPage, isLivewireUpdateUrl, observeAdminNotifications, prepareNewRichTextEditor, signIn, submitNewRichTextComponent, updatesLivewireField } from '../../support/admin.mjs';

test.setTimeout(120_000);

/**
 * These tests use the same disposable BrowserProfilingSeeder as the other
 * Admin end-to-end tests. Create unique, unpublished pages through the
 * real UI; never alter a seeded reference page or an artist's content.
 */
async function openFreshEditor(page) {
    await page.setViewportSize({ width: 1500, height: 820 });
    await signIn(page);
    await page.goto('/admin/pages', { waitUntil: 'domcontentloaded' });

    const token = randomUUID();
    const title = 'Browser rich text ' + token;
    const slug = 'browser-rich-text-' + token;

    const destination = await createCustomPage(page, title, slug);
    const editorUrl = await destination.getAttribute('href');
    expect(editorUrl).toMatch(/\/admin\/pages\/custom\/\d+(?:[/?#]|$)/);
    await page.goto(editorUrl, { waitUntil: 'domcontentloaded', timeout: 30_000 });

    await page.getByLabel('Component table tools').getByRole('button', { name: 'Add component', exact: true }).click();
    const creation = adminDialogWindow(page, 'Add component');
    await expect(creation.getByRole('heading', { name: 'Add component' })).toBeVisible({ timeout: 15_000 });
    const editable = await prepareNewRichTextEditor(page, creation);
    await editable.fill('Studio rich text');
    await submitNewRichTextComponent(page, creation);

    return openExistingEditor(page);
}

async function openExistingEditor(page, row = page.locator('.custom-page-component__header[data-component-type="text"]').first()) {
    await expect(row).toBeVisible();
    await row.getByRole('button', { name: 'Edit', exact: true }).click();
    const modal = adminDialogWindow(page, 'Edit component');
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeVisible({ timeout: 15_000 });
    const shell = modal.locator('.admin-rich-text-editor-shell').first();
    const editable = shell.locator('[contenteditable="true"]');
    await expect(editable).toBeVisible();
    return { modal, shell, editable };
}

// The edit dialog's save contract is a real focusout/change event. A
// toolbar mutation may already have saved, so a no-op response here is
// valid; the subsequent reopened document still has to prove persistence.
async function finishEditorFocus(page, modal, editable) {
    await editable.focus();
    await expect(editable).toBeFocused();
    const name = modal.getByRole('textbox', { name: 'Name', exact: true });
    const [request] = await Promise.all([
        page.waitForRequest(request => callsLivewireMethod(request, 'callMountedAction')),
        name.click(),
    ]);
    const response = await request.response();
    expect(response).not.toBeNull();
    expect(response.ok()).toBe(true);
    expect(await response.finished()).toBeNull();
    await expect(name).toBeFocused();
}

const panel = (modal, label) => modal.getByRole('group', { name: label, exact: true });
const visiblePanels = modal => modal.locator('.admin-rich-text-popover:visible');

// Read the same independently verified disposable database as the ordering
// tests. A canonical Activity notification can replace the action's fallback
// title, so identify the actual saved page and audit rather than the wording.
function colorSaveState(section) {
    expect(Number.isSafeInteger(section) && section > 0).toBe(true);
    expect(process.env.MOELLER_LARS_PERSISTENT_PREVIEW).toBe('0');
    expect(process.env.MOELLER_LARS_DISPOSABLE_TEST_DATABASE).toBe('1');
    const container = process.env.PLAYWRIGHT_DATABASE_CONTAINER;
    const database = process.env.PLAYWRIGHT_DATABASE_NAME;
    const user = process.env.PLAYWRIGHT_DATABASE_USER;
    expect(container).toMatch(/^[a-f0-9]{64}$/);
    expect(database).toMatch(/^concurrency_[a-f0-9]{32}$/);
    expect(user).toBe(database);
    const query = `select json_build_object(
        'working', (select blocks from public.custom_page_settings where site_section_id=${section}),
        'committed', (select blocks from committed.custom_page_settings where site_section_id=${section}),
        'audits', coalesce((select json_agg(a.id order by a.id) from audit_events a
            where a.entity_type='site_section' and a.entity_id=${section}
            and a.action='site_section.updated'), '[]'::json),
        'notifications', coalesce((select json_agg(n order by n.id) from (
            select n.id, n.source_id, n.status
            from admin_notifications n join audit_events a
                on n.source_id='activity:' || a.id::text and n.user_id=a.admin_user_id
            where a.entity_type='site_section' and a.entity_id=${section}
                and a.action='site_section.updated'
        ) n), '[]'::json)
    )`;
    return JSON.parse(execFileSync('docker', [
        'exec', '-e', 'PGOPTIONS=-c default_transaction_read_only=on',
        container, 'psql', '-XqAt', '-v', 'ON_ERROR_STOP=1',
        '-U', user, '-d', database, '-c', query,
    ], { encoding: 'utf8', timeout: 5000 }).trim());
}

// Storage now loads bounded option pages. Search for the seeded file instead
// of assuming it is among the first entries ordered by upload time.
async function storageImageOption(modal) {
    const picker = panel(modal, 'Image from Storage');
    const search = picker.getByRole('searchbox', { name: 'Search Storage by filename or ALT text' });
    await expect(search).toBeVisible();
    await search.fill('browser-viewer-1.jpg');
    const item = picker.getByRole('option', { name: /browser-viewer-1\.jpg/ });
    await expect(item).toBeVisible();
    return item;
}

test('a delayed Storage options response cannot revert an editor save', async ({ page }) => {
    let { modal, shell, editable } = await openFreshEditor(page);
    let releaseResponse;
    let optionsReceived;
    let responseReleased;
    const held = new Promise(resolve => { releaseResponse = resolve; });
    const received = new Promise(resolve => { optionsReceived = resolve; });
    const released = new Promise(resolve => { responseReleased = resolve; });
    let captured = false;
    const feedback = await observeAdminNotifications(page);
    const intercept = async route => {
        if (captured || !callsLivewireMethod(route.request(), 'callSchemaComponentMethod', 'loadMediaPage')) {
            return route.continue();
        }
        captured = true;
        const response = await route.fetch();
        optionsReceived();
        await held;
        await route.fulfill({ response });
        responseReleased();
    };
    await page.route(isLivewireUpdateUrl, intercept);

    try {
        await shell.getByRole('button', { name: 'Insert image from Storage', exact: true }).click();
        await received;
        await editable.fill('First saved edit');
        const firstSave = page.waitForResponse(response => callsLivewireMethod(response.request(), 'callMountedAction'));
        await modal.getByRole('textbox', { name: 'Name', exact: true }).click();
        expect((await firstSave).ok()).toBe(true);
        await expect.poll(async () => (await feedback()).some(message => message.status === 'success'),
            { message: 'First edit must be saved while the older Storage response is still held' }).toBe(true);
        releaseResponse();
        await released;
        await page.waitForLoadState('networkidle');
        await expect(panel(modal, 'Image from Storage')).toBeHidden();
        await expect(editable).toHaveText('First saved edit');
        await page.unroute(isLivewireUpdateUrl, intercept);

        await editable.fill('Second saved edit');
        const secondSave = page.waitForResponse(response => callsLivewireMethod(response.request(), 'callMountedAction'));
        await modal.getByRole('textbox', { name: 'Name', exact: true }).click();
        expect((await secondSave).ok()).toBe(true);
        await page.keyboard.press('Escape');
        await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeHidden();
        await page.reload();
        ({ modal, shell, editable } = await openExistingEditor(page));
        await expect(editable).toHaveText('Second saved edit');
    } finally {
        releaseResponse();
        await page.unroute(isLivewireUpdateUrl, intercept);
    }
});

test('independent editors reject a genuinely stale Rich Text save', async ({ page, context }) => {
    let first = await openFreshEditor(page);
    const otherPage = await context.newPage();
    await otherPage.goto(page.url(), { waitUntil: 'domcontentloaded', timeout: 30_000 });
    const second = await openExistingEditor(otherPage);
    const firstFeedback = await observeAdminNotifications(page);
    const secondFeedback = await observeAdminNotifications(otherPage);

    await first.editable.fill('First editor saved this');
    await finishEditorFocus(page, first.modal, first.editable);
    await expect.poll(async () => (await firstFeedback()).some(message => message.status === 'success')).toBe(true);

    await second.editable.fill('Second editor attempted this');
    await finishEditorFocus(otherPage, second.modal, second.editable);
    // Validation is surfaced by the canonical AdminNotifier, not solely
    // by a field-local error on the mounted dialog. HTTP 200 is not success.
    await expect.poll(async () => (await secondFeedback()).some(message =>
        message.status === 'danger' && message.title === 'Component unchanged' &&
        message.body === 'This component changed since the editor was opened. Reopen the editor.'
    )).toBe(true);
    expect((await secondFeedback()).filter(message => message.status === 'success')).toEqual([]);
    await expect(second.modal).toBeVisible();

    await page.reload();
    first = await openExistingEditor(page);
    await expect(first.editable).toHaveText('First editor saved this');
    await otherPage.close();
});

test('closed picker openings and forged selections cannot insert an image', async ({ page }) => {
    const { modal, shell, editable } = await openFreshEditor(page);
    const picker = () => panel(modal, 'Image from Storage');
    await shell.getByRole('button', { name: 'Insert image from Storage', exact: true }).click();
    await expect(picker()).toBeVisible();
    // The opening token is registered before the option list is opened.
    await expect(picker().getByRole('combobox')).toHaveAttribute('aria-expanded', 'true');

    const validation = page.waitForResponse(response =>
        callsLivewireMethod(response.request(), 'callSchemaComponentMethod', 'validateStorageImage'));
    await picker().locator('[data-rich-text-media-picker]').evaluate(element => {
        const shell = element.closest('.admin-rich-text-editor-shell');
        const opening = window.Alpine.$data(shell).imageOpeningId;
        element.dispatchEvent(new CustomEvent('artist-rich-media-selected', {
            bubbles: true, detail: { opening, payload: 'forged' },
        }));
    });
    expect((await validation).ok()).toBe(true);
    await expect(editable.locator('img[data-id]')).toHaveCount(0);

    let release;
    let captured;
    let delivered;
    const held = new Promise(resolve => { release = resolve; });
    const received = new Promise(resolve => { captured = resolve; });
    const delivery = new Promise(resolve => { delivered = resolve; });
    let intercepted = false;
    const routeSelection = async route => {
        if (intercepted || !updatesLivewireField(route.request(), 'mediaAssetId')) return route.continue();
        intercepted = true;
        const response = await route.fetch();
        captured();
        await held;
        await route.fulfill({ response });
        delivered();
    };
    await page.route(isLivewireUpdateUrl, routeSelection);
    try {
        await (await storageImageOption(modal)).click();
        await received;
        await page.keyboard.press('Escape');
        await expect(picker()).toBeHidden();
        await shell.getByRole('button', { name: 'Insert image from Storage', exact: true }).click();
        await expect(picker()).toBeVisible();
        release();
        await delivery;
        await page.unroute(isLivewireUpdateUrl, routeSelection);
        await page.waitForLoadState('networkidle');
        await expect(editable.locator('img[data-id]')).toHaveCount(0);
        await (await storageImageOption(modal)).click();
        await expect(editable.locator('img[data-id]')).toHaveCount(1);
    } finally {
        release();
        await page.unroute(isLivewireUpdateUrl, routeSelection);
    }
});

test('one Rich Text popover remains active; Escape, outside click and focus preserve the owning edit dialog', async ({ page }) => {
    const { modal, shell, editable } = await openFreshEditor(page);
    const scrollport = modal.locator('.fi-modal-content').first();

    await shell.getByRole('button', { name: 'Link', exact: true }).click();
    await expect(panel(modal, 'Link')).toBeVisible();
    await expect(visiblePanels(modal)).toHaveCount(1);
    await expect(panel(modal, 'Link').getByRole('textbox', { name: 'Link URL' })).toBeFocused();

    const before = await scrollport.evaluate(element => element.scrollTop);
    await shell.getByRole('button', { name: 'Text color', exact: true }).click();
    await expect(panel(modal, 'Text color')).toBeVisible();
    await expect(visiblePanels(modal)).toHaveCount(1);

    await shell.getByRole('button', { name: 'Line spacing', exact: true }).click();
    await expect(panel(modal, 'Line spacing')).toBeVisible();
    await expect(visiblePanels(modal)).toHaveCount(1);
    await page.keyboard.press('Escape');
    await expect(visiblePanels(modal)).toHaveCount(0);
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeVisible();

    await shell.getByRole('button', { name: 'Insert image from Storage', exact: true }).click();
    await expect(panel(modal, 'Image from Storage')).toBeVisible();
    await expect(visiblePanels(modal)).toHaveCount(1);
    await modal.getByRole('heading', { name: 'Edit component' }).click();
    await expect(visiblePanels(modal)).toHaveCount(0);
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeVisible();
    expect(await scrollport.evaluate(element => element.scrollTop)).toBe(before);

    await editable.click();
    await shell.getByRole('button', { name: 'Link', exact: true }).click();
    const url = panel(modal, 'Link').getByRole('textbox', { name: 'Link URL' });
    await url.fill('javascript:alert(1)');
    await url.press('Enter');
    await expect(url).toHaveAttribute('aria-invalid', 'true');
    await expect(editable.locator('a')).toHaveCount(0);

    await url.fill('https://example.org/');
    await url.press('Enter');
    await expect(editable.locator('a[href="https://example.org/"]')).toHaveCount(1);
    await editable.locator('a[href="https://example.org/"]').click();
    await shell.getByRole('button', { name: 'Link', exact: true }).click();
    const editedUrl = panel(modal, 'Link').getByRole('textbox', { name: 'Link URL' });
    await expect(editedUrl).toHaveValue('https://example.org/');
    await editedUrl.fill('https://example.net/studio');
    await editedUrl.press('Enter');
    await expect(editable.locator('a[href="https://example.net/studio"]')).toHaveCount(1);
    await panel(modal, 'Link').getByRole('button', { name: 'Remove link' }).click();
    await expect(editable.locator('a')).toHaveCount(0);
});

test('each native Storage selection inserts exactly one image and the saved editor retains the caption', async ({ page }) => {
    let { modal, shell, editable } = await openFreshEditor(page);

    for (let count = 1; count <= 2; count++) {
        await shell.getByRole('button', { name: 'Insert image from Storage', exact: true }).click();
        await expect(panel(modal, 'Image from Storage')).toBeVisible();
        const item = (await storageImageOption(modal));
        await expect(item).toBeVisible();
        await item.click();
        await expect(editable.locator('img[data-id]')).toHaveCount(count);
        await expect(panel(modal, 'Image from Storage')).toBeHidden();
    }

    const first = editable.locator('img[data-id]').first();
    await first.click();
    await modal.getByRole('button', { name: 'Image caption', exact: true }).click();
    const caption = panel(modal, 'Image caption').getByRole('textbox', { name: 'Image caption' });
    await expect(caption).toBeFocused();
    // Native toolbar focus may move to the separate caption popover. A real
    // resize must reposition against its selected image, not close the panel
    // simply because Filament has hidden or detached the floating toolbar.
    await page.setViewportSize({ width: 1480, height: 820 });
    await expect(caption).toBeFocused();
    await caption.fill('Studio image and detail');
    await expect(caption).toHaveValue('Studio image and detail');
    await caption.press('Enter');
    await expect(visiblePanels(modal)).toHaveCount(0);
    await expect(first).toHaveAttribute('data-artist-caption', 'Studio image and detail');
    await expect(editable.locator('img[data-artist-caption="Studio image and detail"]')).toHaveCount(1);
    await expect(editable.locator('img[data-id]').nth(1)).not.toHaveAttribute('data-artist-caption', /.+/);

    await editable.locator('img[data-id]').first().click();
    await modal.getByRole('button', { name: 'Image caption', exact: true }).click();
    const editedCaption = panel(modal, 'Image caption').getByRole('textbox', { name: 'Image caption' });
    await expect(editedCaption).toHaveValue('Studio image and detail');
    await editedCaption.fill('Revised caption');
    await editedCaption.press('Enter');
    await expect(editable.locator('img[data-artist-caption="Revised caption"]')).toHaveCount(1);

    // Continue switching within the same owning editor. Caption must never
    // remain visible behind Text Color or the native Storage selector.
    await editable.locator('img[data-id]').first().click();
    await modal.getByRole('button', { name: 'Image caption', exact: true }).click();
    await expect(panel(modal, 'Image caption')).toBeVisible();
    await expect(visiblePanels(modal)).toHaveCount(1);
    await shell.getByRole('button', { name: 'Text color', exact: true }).click();
    await expect(panel(modal, 'Image caption')).toBeHidden();
    await expect(panel(modal, 'Text color')).toBeVisible();
    await expect(visiblePanels(modal)).toHaveCount(1);
    await shell.getByRole('button', { name: 'Insert image from Storage', exact: true }).click();
    await expect(panel(modal, 'Text color')).toBeHidden();
    await expect(panel(modal, 'Image from Storage')).toBeVisible();
    await expect(visiblePanels(modal)).toHaveCount(1);
    await page.keyboard.press('Escape');
    await expect(visiblePanels(modal)).toHaveCount(0);
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeVisible();

    // Edit dialogs persist on native change/focusout; browser navigation must
    // discard any editor-only state and reconstruct the two saved image nodes.
    await finishEditorFocus(page, modal, editable);
    await page.keyboard.press('Escape');
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeHidden();
    await page.reload();

    ({ modal, shell, editable } = await openExistingEditor(page));
    await expect(editable.locator('img[data-id]')).toHaveCount(2);
    await expect(editable.locator('img[data-id]').first()).toHaveAttribute('data-artist-caption', 'Revised caption');
    await expect(editable.locator('img[data-id]').nth(1)).not.toHaveAttribute('data-artist-caption', /.+/);
    await expect(editable.locator('img[data-artist-caption="Revised caption"]')).toHaveCount(1);

    // Removing the caption is an ordinary editor mutation, not an image deletion.
    await editable.locator('img[data-id]').first().click();
    await modal.getByRole('button', { name: 'Image caption', exact: true }).click();
    await panel(modal, 'Image caption').getByRole('textbox', { name: 'Image caption' }).fill('');
    await panel(modal, 'Image caption').getByRole('textbox', { name: 'Image caption' }).press('Enter');
    await expect(editable.locator('img[data-id]')).toHaveCount(2);
    await expect(editable.locator('img[data-artist-caption]')).toHaveCount(0);
});

test('Rich Text toolbar edits a real table and persists colors, spacing and undo/redo after reopening', async ({ page }) => {
    let { modal, shell, editable } = await openFreshEditor(page);

    await editable.click();
    await page.keyboard.press('ControlOrMeta+A');
    await shell.getByRole('button', { name: 'Text color', exact: true }).click();
    const hex = panel(modal, 'Text color').getByRole('textbox', { name: 'Hex color' });
    const spacingTool = shell.getByRole('button', { name: 'Line spacing', exact: true });
    // Record geometry before and after the actual autosave. The open native
    // popover can survive a Livewire morph even if its client-owned style is
    // removed, so a rectangle captured only at timeout is insufficient.
    const readGeometry = () => spacingTool.evaluate(target => {
        const rect = element => {
            if (!element) return null;
            const { x, y, width, height } = element.getBoundingClientRect();
            return { x, y, width, height };
        };
        const bounds = target.getBoundingClientRect();
        const hit = document.elementFromPoint(bounds.x + bounds.width / 2, bounds.y + bounds.height / 2);
        const editor = target.closest('.admin-rich-text-editor-shell');
        const colorTool = editor?.querySelector('[aria-label="Text color"]');
        const toolbar = colorTool?.closest('.fi-fo-rich-editor-floating-toolbar, .fi-fo-rich-editor-toolbar');
        const colorPanel = editor?.querySelector('.admin-rich-text-popover[aria-label="Text color"]');
        const computed = colorPanel ? getComputedStyle(colorPanel) : null;
        const scrollport = target.closest('.fi-modal-content, .admin-visual-stage__field-scroll');
        return {
            viewport: { width: innerWidth, height: innerHeight },
            spacing: rect(target),
            colorTool: rect(colorTool),
            toolbar: rect(toolbar),
            colorPanel: rect(colorPanel),
            colorPanelOpen: colorPanel?.matches(':popover-open') ?? false,
            inline: colorPanel ? {
                present: colorPanel.hasAttribute('style'),
                left: colorPanel.style.left,
                top: colorPanel.style.top,
                maxHeight: colorPanel.style.maxHeight,
            } : null,
            computed: computed ? {
                position: computed.position, left: computed.left, top: computed.top,
                right: computed.right, bottom: computed.bottom, margin: computed.margin,
                transform: computed.transform, translate: computed.translate,
                maxHeight: computed.maxHeight,
            } : null,
            scrollport: rect(scrollport),
            scrollTop: scrollport?.scrollTop ?? null,
            hitTag: hit?.tagName ?? null,
            hitInsideColorPanel: Boolean(colorPanel?.contains(hit)),
            hitInsideTarget: Boolean(target.contains(hit)),
        };
    }, undefined, { timeout: 2000 }).catch(() => null);
    await expect(hex).toBeVisible();
    const opened = await readGeometry();
    const sectionPath = new URL(page.url()).pathname.match(/^\/admin\/pages\/custom\/(\d+)\/?$/);
    expect(sectionPath).not.toBeNull();
    const section = Number(sectionPath[1]);
    const before = colorSaveState(section);
    expect(before.working).toHaveLength(1);
    const block = before.working[0];
    expect(block.type).toBe('text');
    expect(block.body).not.toContain('#3265ac');
    const feedback = await observeAdminNotifications(page);
    let afterSave = null;
    try {
        const [response] = await Promise.all([
            page.waitForResponse(result => callsLivewireMethod(result.request(), 'callMountedAction'),
                { timeout: 15_000 }),
            (async () => {
                await hex.fill('#3265ac');
                await hex.press('Enter');
            })(),
        ]);
        expect(response.ok()).toBe(true);
        expect(await response.finished()).toBeNull();
        await expect(editable.locator('[data-color="#3265ac"]')).toHaveCount(1);

        // A single real editorial change creates one audit and one canonical
        // Activity notification. The fallback "Component saved" title is
        // intentionally replaced by the audit-derived headline. Match the
        // actual mutation and its notification identity, not display text.
        const newAudits = state => state.audits.filter(id => !before.audits.includes(id));
        await expect.poll(() => {
            const state = colorSaveState(section);
            return {
                savedColor: state.working?.find(item => item.id === block.id)?.body?.includes('#3265ac') ?? false,
                newAudits: newAudits(state).length,
            };
        }, { message: 'Color must be persisted with exactly one new page update audit', timeout: 15_000 })
            .toEqual({ savedColor: true, newAudits: 1 });
        const saved = colorSaveState(section);
        expect(saved.committed).toEqual(before.committed);
        expect(saved.working).toHaveLength(1);
        expect(saved.working[0].id).toBe(block.id);
        const auditId = newAudits(saved)[0];
        const notifications = saved.notifications.filter(item => item.source_id === 'activity:' + auditId);
        expect(notifications).toHaveLength(1);
        expect(notifications[0].status).toBe('success');
        await expect.poll(async () => (await feedback()).filter(message =>
            message.notification_id === notifications[0].id && message.status === 'success').length,
        { message: 'The exact audit-linked success notification must reach the browser' }).toBe(1);
        expect((await feedback()).filter(message => message.status === 'danger')).toEqual([]);
        afterSave = await readGeometry();
        // A successful switch must not be a false pass caused by closing the
        // old tool on autosave or repositioning. It must remain available.
        await expect(panel(modal, 'Text color')).toBeVisible();

        // Direct tool switch: no dismissal, forced click or keyboard
        // substitute to hide a pointer defect after the server update.
        await spacingTool.click();
    } catch (error) {
        const failed = await readGeometry();
        // Keep only structural geometry and selected positioning properties.
        // Put it first so bounded CI error export cannot truncate it away.
        throw new Error('Rich Text toolbar hit-test geometry: ' +
            JSON.stringify({ opened, afterSave, failed }) + '\n' + error.message, { cause: error });
    }
    await expect(panel(modal, 'Text color')).toBeHidden();
    await expect(visiblePanels(modal)).toHaveCount(1);
    await panel(modal, 'Line spacing').getByRole('combobox', { name: 'Line spacing' })
        .selectOption('2.0');
    await expect(editable.locator('[data-artist-line-spacing="2.0"]')).toHaveCount(1);

    // Collapse the text selection so inserting a table retains the formatted text.
    await editable.press('ArrowRight');
    await shell.getByRole('button', { name: /^Table$|^Insert table$/i }).click();
    const rows = editable.locator('table tr');
    await expect(rows).toHaveCount(2);
    const cell = rows.nth(1).locator('td').first();
    await cell.click();
    await page.keyboard.type('2026');
    await expect(cell).toContainText('2026');

    await shell.getByRole('button', { name: 'Undo', exact: true }).click();
    await expect(editable).not.toContainText('2026');
    await shell.getByRole('button', { name: 'Redo', exact: true }).click();
    await expect(editable.locator('table')).toContainText('2026');

    await finishEditorFocus(page, modal, editable);
    await page.keyboard.press('Escape');
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeHidden();
    await page.reload();

    ({ modal, shell, editable } = await openExistingEditor(page));
    await expect(editable.locator('table')).toHaveCount(1);
    await expect(editable.locator('table')).toContainText('2026');
    await expect(editable.locator('[data-color="#3265ac"]')).toHaveCount(1);
    await expect(editable.locator('[data-artist-line-spacing="2.0"]')).toHaveCount(1);
});

test('two Rich Text component editors keep independent Storage image selections across reopening', async ({ page }) => {
    let { modal, shell, editable } = await openFreshEditor(page);
    await expect(editable).toContainText('Studio rich text');
    await page.keyboard.press('Escape');
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeHidden();

    await page.getByLabel('Component table tools').getByRole('button', { name: 'Add component', exact: true }).click();
    const creation = adminDialogWindow(page, 'Add component');
    await expect(creation.getByRole('heading', { name: 'Add component' })).toBeVisible({ timeout: 15_000 });
    await (await prepareNewRichTextEditor(page, creation)).fill('Second editor');
    await submitNewRichTextComponent(page, creation);

    const rows = page.locator('.custom-page-component__header[data-component-type="text"]');
    await expect(rows).toHaveCount(2);
    ({ modal, shell, editable } = await openExistingEditor(page, rows.nth(1)));
    await expect(editable).toContainText('Second editor');
    await expect(editable.locator('img[data-id]')).toHaveCount(0);
    await shell.getByRole('button', { name: 'Insert image from Storage', exact: true }).click();
    await (await storageImageOption(modal)).click();
    await expect(editable.locator('img[data-id]')).toHaveCount(1);
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeVisible();

    await finishEditorFocus(page, modal, editable);
    await page.keyboard.press('Escape');
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeHidden();

    ({ modal, shell, editable } = await openExistingEditor(page, rows.first()));
    await expect(editable).toContainText('Studio rich text');
    await expect(editable.locator('img[data-id]')).toHaveCount(0);
    await shell.getByRole('button', { name: 'Insert image from Storage', exact: true }).click();
    await (await storageImageOption(modal)).click();
    await expect(editable.locator('img[data-id]')).toHaveCount(1);
    await finishEditorFocus(page, modal, editable);
    await page.keyboard.press('Escape');
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeHidden();
    await page.reload();

    await expect(rows).toHaveCount(2);
    ({ modal, shell, editable } = await openExistingEditor(page, rows.nth(1)));
    await expect(editable).toContainText('Second editor');
    await expect(editable.locator('img[data-id]')).toHaveCount(1);
    await page.keyboard.press('Escape');
    await expect(modal.getByRole('heading', { name: 'Edit component' })).toBeHidden();

    ({ modal, shell, editable } = await openExistingEditor(page, rows.first()));
    await expect(editable).toContainText('Studio rich text');
    await expect(editable.locator('img[data-id]')).toHaveCount(1);
});

test('Social Media Icon inserts immediately and uses the ordinary Link tool if requested', async ({ page }) => {
    const { modal, shell, editable } = await openFreshEditor(page);
    await editable.focus();
    await editable.press('Control+End');
    await editable.press('Enter');
    const tool = shell.getByRole('button', { name: 'Social Media Icon', exact: true });
    const picker = panel(modal, 'Social Media Icon');
    const icon = editable.locator('[data-artist-social-icon="instagram"]');

    await tool.click();
    await expect(picker.getByRole('button', { name: 'Insert', exact: true })).toHaveCount(0);
    await expect(picker.getByRole('combobox', { name: 'Platform' })).toHaveCSS('font-weight', '400');
    await expect(picker.getByRole('textbox')).toHaveCount(0);
    const colors = picker.getByRole('checkbox', { name: 'Use brand colors' });
    await expect(colors).not.toBeChecked();
    await picker.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(picker).toBeHidden();
    await expect(icon).toHaveCount(0);

    await tool.click();
    const platform = picker.getByRole('combobox', { name: 'Platform' });
    await platform.selectOption('linkedin');
    await expect(editable.locator('[data-artist-social-icon="linkedin"]')).toHaveCount(1);
    await platform.selectOption('instagram');
    await expect(icon).toHaveAttribute('aria-label', 'Instagram');
    await expect(icon).not.toHaveAttribute('data-artist-icon-color', 'brand');
    await colors.check();
    await expect(icon).toHaveAttribute('data-artist-icon-color', 'brand');
    await expect(editable.locator('[data-artist-social-icon]')).toHaveCount(1);
    await picker.getByRole('button', { name: 'Done', exact: true }).click();
    await expect(picker).toBeHidden();
    await expect(editable.locator('a [data-artist-social-icon]')).toHaveCount(0);

    await icon.click();
    await expect(icon).toHaveClass(/artist-social-icon--selected/);
    await editable.press('ArrowRight');
    await editable.press('Shift+ArrowLeft');
    await expect(icon).toHaveClass(/artist-social-icon--selected/);
    await shell.getByRole('button', { name: 'Link', exact: true }).click();
    const link = panel(modal, 'Link');
    const url = link.getByRole('textbox', { name: 'Link URL' });
    await url.fill('https://example.test/artist');
    await url.press('Enter');
    await expect(editable.locator('a[href="https://example.test/artist"] [data-artist-social-icon="instagram"]')).toHaveCount(1);
    await link.getByRole('button', { name: 'Close', exact: true }).click();
    await icon.click();
    await tool.click();
    await expect(colors).toBeChecked();
    await colors.uncheck();
    await expect(icon).not.toHaveAttribute('data-artist-icon-color', 'brand');
    await expect(editable.locator('a[href="https://example.test/artist"] [data-artist-social-icon="instagram"]')).toHaveCount(1);
    await colors.check();
    await picker.getByRole('button', { name: 'Done', exact: true }).click();

    await shell.getByRole('button', { name: 'Link', exact: true }).click();
    await link.getByRole('button', { name: 'Remove link', exact: true }).click();
    await expect(editable.locator('a [data-artist-social-icon]')).toHaveCount(0);
    await expect(icon).toHaveCount(1);
    await finishEditorFocus(page, modal, editable);
    await modal.getByRole('button', { name: 'Close', exact: true }).first().click();

    const reopened = await openExistingEditor(page);
    await expect(reopened.editable.locator('[data-artist-social-icon="instagram"]')).toHaveAttribute('data-artist-icon-color', 'brand');
});
