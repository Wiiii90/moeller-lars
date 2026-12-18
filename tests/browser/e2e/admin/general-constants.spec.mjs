import { expect, test } from '@playwright/test';
import { signIn } from '../../support/admin.mjs';

test('Constants remember explicit groups without retaining filter reveals', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/general');
    const group = key => page.locator('#constant-group-' + key);
    const expanded = (key, value) => expect(group(key)).toHaveAttribute('aria-expanded', String(value));
    const filter = page.getByRole('combobox', { name: 'Constant type' });

    const filters = page.getByRole('button', { name: 'Filters', exact: true });
    const selectType = async type => {
        if (await filters.getAttribute('aria-expanded') !== 'true') await filters.click();
        await filter.selectOption(type);
        await page.keyboard.press('Escape');
    };

    await selectType('all');
    await expanded('contact', false);
    await group('legal').click();
    await expanded('legal', true);
    await selectType('contact');
    await expanded('contact', true);
    await selectType('all');
    await expanded('contact', false);
    await expanded('legal', true);

    await page.goto('/admin/pages');
    await page.goto('/admin/general');
    await expanded('legal', true);
    await expanded('contact', false);

    await group('legal').click();
    await page.reload();
    await expanded('legal', false);
});

test('Constants put Edit on one axis for group, ordered and static rows', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/general');
    for (const key of ['site', 'contact', 'legal']) {
        await page.locator('#constant-group-' + key).click();
    }

    const table = page.getByRole('table', { name: 'Constants' });
    for (const width of [1920, 960, 390, 320]) {
        await page.setViewportSize({ width, height: 900 });
        const geometry = await table.evaluate(node => {
            const edits = Array.from(node.querySelectorAll('tr [data-admin-row-action="edit"] .admin-action__icon'));
            const columns = Array.from(node.tHead.rows[0].cells);
            const centers = edits
                .filter(icon => icon.getClientRects().length > 0)
                .map(icon => {
                    const { x, width } = icon.getBoundingClientRect();
                    return x + width / 2;
                });
            const frame = node.closest('.admin-table');
            return {
                count: centers.length,
                spread: Math.max(...centers) - Math.min(...centers),
                overflow: frame.scrollWidth - frame.clientWidth,
                name: columns[0].getBoundingClientRect().width,
                value: columns[1].getBoundingClientRect().width,
            };
        });
        const nameOffsets = await table.evaluate(node => ['site', 'contact', 'legal'].flatMap(key => {
            const groupName = node.querySelector('#constant-group-' + key + ' strong');
            return Array.from(node.querySelectorAll('#constant-rows-' + key + ' [data-constant-id] td:first-child strong'))
                .map(member => member.getBoundingClientRect().left - groupName.getBoundingClientRect().left);
        }));
        expect(nameOffsets.length).toBeGreaterThan(5);
        expect(nameOffsets.every(offset => Math.abs(offset) < 0.1)).toBe(true);
        const baseline = await table.locator('#constant-group-legal').evaluate(group => {
            const measure = element => {
                const probe = document.createElement('span');
                probe.style.cssText = 'display:inline-block;width:0;height:0;vertical-align:baseline';
                element.append(probe);
                const y = probe.getBoundingClientRect().top;
                probe.remove();
                return y;
            };
            return Math.abs(measure(group.querySelector('strong')) - measure(group.querySelector('.admin-dashboard__group-count')));
        });
        expect(baseline).toBeLessThan(1);
        expect(geometry.count).toBeGreaterThan(5);
        expect(geometry.spread).toBeLessThan(1);
        expect(geometry.overflow).toBeLessThan(2);
        if (width >= 960) expect(geometry.value).toBeGreaterThan(geometry.name);
    }
});

test('Legal quick edit stays in the row while Edit opens the shared dialog', async ({ page }) => {
    await signIn(page);
    await page.setViewportSize({ width: 390, height: 900 });
    await page.goto('/admin/general');
    await page.locator('#constant-group-legal[aria-expanded=false]').click();
    const table = page.getByRole('table', { name: 'Constants' });
    const picker = table.locator('[data-constant-id=imprint]').getByRole('combobox');
    const privacy = table.locator('[data-constant-id=privacy]').getByRole('combobox');
    await expect(picker.locator('option')).toHaveText(['EN', 'DE', 'ES', 'FR']);
    const flag = table.locator('[data-constant-id=imprint] [data-language-flag]');
    await expect(flag).toHaveAttribute('data-language-flag', 'en');
    const code = flag.locator('..').locator('.admin-constants-table__locale-code');
    const expectAlignedLocale = async (value) => {
        await expect(flag).toHaveAttribute('data-language-flag', value.toLowerCase());
        await expect(code).toHaveText(value);
        for (const width of [390, 1200]) {
            await page.setViewportSize({ width, height: 900 });
            const [flagBox, codeBox] = await Promise.all([flag.boundingBox(), code.boundingBox()]);
            expect(Math.abs(flagBox.y + flagBox.height / 2 - codeBox.y - codeBox.height / 2)).toBeLessThan(0.5);
            expect(codeBox.x - flagBox.x - flagBox.width).toBeGreaterThan(0);
        }
        await page.setViewportSize({ width: 390, height: 900 });
    };
    await expectAlignedLocale('EN');
    await expect(picker).toHaveCSS('background-image', 'none');
    const beforeHover = await picker.evaluate(node => {
        const styles = getComputedStyle(node);
        return [styles.backgroundColor, styles.borderInlineEndColor];
    });
    await picker.hover();
    await expect(picker).toHaveCSS('background-color', beforeHover[0]);
    await expect(picker).toHaveCSS('border-inline-end-color', beforeHover[1]);
    await expect(picker).toHaveCSS('text-decoration-line', 'none');
    const legalRowIds = () => table.locator('#constant-rows-legal tr[data-constant-id]')
        .evaluateAll(rows => rows.map(row => row.dataset.constantId));
    const originalOrder = await legalRowIds();
    await picker.selectOption('de');
    await expect(table.getByRole('button', { name: 'Quick edit Impressum', exact: true })).toBeVisible();
    expect(await legalRowIds()).toEqual(originalOrder);
    await expect(privacy).toHaveValue('en');
    await page.reload();
    await expect(picker).toHaveValue('de');
    await expectAlignedLocale('DE');
    await expect(privacy).toHaveValue('en');
    const quick = table.getByRole('button', { name: 'Quick edit Impressum', exact: true });
    await quick.click();
    const inline = table.locator('.admin-table__row-continuation');
    await expect(inline.locator('[contenteditable=true]')).toBeVisible();
    for (const width of [320, 390, 492, 580, 1200]) {
        await page.setViewportSize({ width, height: 900 });
        const geometry = await table.evaluate(node => {
            const frame = node.closest('.admin-table');
            const tail = node.querySelector('#constant-rows-legal tr[data-constant-id] td:last-child');
            const continuation = node.querySelector('.admin-table__row-continuation td');
            return {
                overflow: frame.scrollWidth - frame.clientWidth,
                edgeDifference: Math.abs(continuation.getBoundingClientRect().right - tail.getBoundingClientRect().right),
            };
        });
        expect(geometry.overflow).toBeLessThan(2);
        expect(geometry.edgeDifference).toBeLessThan(2);
    }
    await page.setViewportSize({ width: 390, height: 900 });

    await table.getByRole('button', { name: 'Edit Impressum', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Impressum', exact: true });
    await expect(dialog.locator('[contenteditable=true]')).toBeVisible();
    await expect(inline).toHaveCount(0);
});

test('Favicon Value opens Storage directly, separate from the Edit dialog', async ({ page }) => {
    await signIn(page);
    await page.setViewportSize({ width: 390, height: 900 });
    await page.goto('/admin/general');
    await page.locator('#constant-group-site[aria-expanded=false]').click();
    const row = page.locator('[data-constant-id=favicon_media_asset_id]');
    const picker = row.getByRole('combobox');
    await picker.click();
    await expect(picker).toHaveAttribute('aria-expanded', 'true');
    const dropdown = row.getByRole('searchbox', { name: 'Search Storage by filename or ALT text' });
    await expect(dropdown).toBeFocused();
    const dialog = page.getByRole('dialog', { name: 'Favicon', exact: true });
    await expect(dialog).toHaveCount(0);
    await dropdown.press('Escape');
    await row.getByRole('button', { name: 'Edit Favicon', exact: true }).click();
    await expect(dialog.getByRole('combobox')).toBeVisible();
});

test('Constants keep Copyright fixed without group-level Edit or Reorder', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/general');
    const table = page.getByRole('table', { name: 'Constants' });
    await expect(table.getByRole('columnheader', { name: 'Position', exact: true })).toHaveCount(0);
    await expect(table.locator('.admin-drag-handle')).toHaveCount(0);
    await page.locator('#constant-group-texts[aria-expanded=false]').click();
    const copyright = table.locator('[data-constant-id=default_media_copyright_notice]');
    await expect(copyright).toBeVisible();
    await expect(copyright.getByRole('button', { name: 'Edit Copyright Notice' })).toBeVisible();
    await expect(copyright.getByRole('checkbox')).toHaveCount(0);
    await expect(copyright.getByRole('button', { name: 'Delete Copyright Notice' })).toHaveCount(0);

    await expect(table.getByRole('button', { name: 'Reorder Legal' })).toHaveCount(0);
    await expect(table.getByRole('button', { name: 'Edit Legal', exact: true })).toHaveCount(0);
    await expect(table.getByRole('button', { name: 'Edit Links', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('General controls').locator('.admin-data-control-label')
        .filter({ hasText: /^General$/ })).toBeVisible();
});

test('Clear keeps the chosen Constant type and the Add row has one boundary', async ({ page }) => {
    await signIn(page);
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/admin/general');
    await page.locator('#constant-group-legal[aria-expanded=false]').click();
    const table = page.getByRole('table', { name: 'Constants' });
    const pixels = await table.evaluate(node => {
        const owner = node.closest('.admin-table');
        const last = Array.from(node.tBodies).filter(body => body.getClientRects().length > 0).at(-1).rows;
        return [getComputedStyle(last[last.length-1].cells[0]).borderBottomWidth,
            getComputedStyle(owner).borderBottomWidth,
            getComputedStyle(owner.nextElementSibling).borderTopWidth].reduce((sum, width) => sum + parseFloat(width), 0);
    });
    expect(pixels).toBe(1);

    await page.locator('.admin-add-row').click();
    const dialog = page.getByRole('dialog', { name: 'Add constant', exact: true });
    const type = dialog.getByRole('combobox', { name: 'Type', exact: true });
    const name = dialog.getByRole('textbox', { name: 'Name', exact: true });
    const clear = dialog.getByRole('button', { name: 'Clear form', exact: true });
    for (const [key, selector] of [['image', '[role=combobox][aria-controls$="-options"]'], ['rich-text', '[contenteditable=true]']]) {
        await type.selectOption(key);
        await expect(dialog.locator(selector)).toBeVisible();
        await name.fill('Unsubmitted sample');
        await clear.click();
        await expect(name).toHaveValue('');
        await expect(type).toHaveValue(key);
        await expect(dialog.locator(selector)).toBeVisible();
    }
});

test('Public email keeps its address when its footer icon is changed', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/general');
    await page.locator('#constant-group-contact[aria-expanded=false]').click();
    const row = page.locator('[data-constant-id=public_email]');
    const openEdit = () => row.getByRole('button', { name: 'Edit Public email' }).click();
    await openEdit();
    const dialog = page.getByRole('dialog', { name: 'Public email', exact: true });
    const envelope = dialog.getByRole('switch', { name: 'Show envelope icon in footer' });
    const address = dialog.locator('input[type=email]');
    await expect(envelope).toBeVisible();
    const before = await envelope.getAttribute('aria-checked');
    const beforeAddress = await address.inputValue();
    async function changeIcon(state) {
        const [response] = await Promise.all([
            page.waitForResponse(response => response.request().postData()?.includes('"method":"callMountedAction"')),
            envelope.click(),
        ]);
        expect(response.ok()).toBe(true);
        await expect(envelope).toHaveAttribute('aria-checked', state);
    }
    await changeIcon(before === 'true' ? 'false' : 'true');
    await page.reload();
    await openEdit();
    await expect(address).toHaveValue(beforeAddress);
    await expect(envelope).toHaveAttribute('aria-checked', before === 'true' ? 'false' : 'true');
    await changeIcon(before);
});

test('The fixed contact button stores a custom label and an independent icon preference', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/general');
    await page.locator('#constant-group-contact[aria-expanded=false]').click();
    const row = page.locator('[data-constant-id=footer_contact_action_text]');
    const openEdit = () => row.getByRole('button', { name: 'Edit Contact form button' }).click();
    await openEdit();
    const dialog = page.getByRole('dialog', { name: 'Contact form button', exact: true });
    const text = dialog.getByRole('textbox');
    const icon = dialog.getByRole('switch', { name: 'Show message icon' });
    const beforeText = await text.inputValue();
    const beforeIcon = await icon.getAttribute('aria-checked');
    async function save(change) {
        const [response] = await Promise.all([
            page.waitForResponse(item => item.request().postData()?.includes('"method":"callMountedAction"')),
            change(),
        ]);
        expect(response.ok()).toBe(true);
    }
    const label = 'Send a note';
    await text.fill(label);
    await save(() => text.press('Enter'));
    await save(() => icon.click());
    await page.reload();
    await openEdit();
    await expect(text).toHaveValue(label);
    await expect(icon).toHaveAttribute('aria-checked', beforeIcon === 'true' ? 'false' : 'true');
    await text.fill('');
    await save(() => text.press('Enter'));
    await page.reload();
    await expect(row.getByRole('button', { name: 'Contact form button', exact: true })).toHaveText('Write a message!');
    await openEdit();
    await expect(text).toHaveValue('');
    await save(() => icon.click());
    if (beforeText !== '') {
        await text.fill(beforeText);
        await save(() => text.press('Enter'));
    }
});
