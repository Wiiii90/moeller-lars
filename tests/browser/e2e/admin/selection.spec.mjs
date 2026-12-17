import { expect, test } from '@playwright/test';
import { signIn } from '../../support/admin.mjs';

test.setTimeout(90_000);

test.beforeEach(async ({ page }) => {
    await signIn(page);
});

async function expectSelectionMenuDismissesOnEscape(page, selection) {
    const trigger = selection.locator('.admin-selection__trigger');
    const menu = selection.getByRole('menu');
    const count = selection.locator('.admin-selection__count');
    const selected = await count.textContent();
    await trigger.click();
    await expect(menu).toBeVisible();
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await expect(count).toHaveText(selected.trim());
}

async function expectSelection(header, rows, countBadge, selected, total) {
    await expect.poll(async () => rows.evaluateAll((inputs) => inputs.filter((input) => input.checked).length))
        .toBe(selected);
    await expect(countBadge).toHaveText(String(selected));
    await expect(header).toHaveJSProperty('checked', selected === total);
    await expect(header).toHaveJSProperty('indeterminate', selected > 0 && selected < total);
    const accessibility = await header.ariaSnapshot();
    if (selected > 0 && selected < total) {
        expect(accessibility).toContain('[checked=mixed]');
    } else {
        expect(accessibility).not.toContain('[checked=mixed]');
    }
}

test('Pages select-all stays synchronized after mixed selection and repeated clicks', async ({ page }) => {
    await page.goto('/admin/pages');
    const header = page.getByRole('checkbox', { name: 'Select all visible pages' });
    const rows = page.locator('.admin-pages__row input[type="checkbox"]');
    const countBadge = page.locator('.admin-pages__selection .admin-selection__count');
    const total = await rows.count();
    expect(total, 'Browser fixture requires two Pages').toBeGreaterThanOrEqual(2);

    await expectSelection(header, rows, countBadge, 0, total);
    await header.click();
    await expectSelection(header, rows, countBadge, total, total);
    await expectSelectionMenuDismissesOnEscape(page, page.locator('.admin-pages__selection'));

    await rows.first().uncheck();
    await expectSelection(header, rows, countBadge, total - 1, total);

    // Mixed -> all; all -> none. A remembered partial selection is not restored.
    await header.click();
    await expectSelection(header, rows, countBadge, total, total);
    await header.click();
    await expectSelection(header, rows, countBadge, 0, total);

    await rows.first().check();
    await expectSelection(header, rows, countBadge, 1, total);
    await header.click();
    await expectSelection(header, rows, countBadge, total, total);
    await header.click();
    await expectSelection(header, rows, countBadge, 0, total);
});

test('Dashboard select-all follows the same native three-state selection contract', async ({ page }) => {
    const header = page.getByRole('checkbox', { name: 'Select all visible feed entries' });
    const table = page.locator('.admin-dashboard__feed-table');
    // Group header checkboxes represent several existing entries, not
    // additional feed keys. Expand their members for real row interactions.
    const groups = table.locator('input[data-group-keys]');
    const collapsed = table.locator('.admin-dashboard__group-toggle[aria-expanded="false"]');
    while (await collapsed.count() > 0) {
        const previous = await collapsed.count();
        await collapsed.first().click();
        await expect(collapsed).toHaveCount(previous - 1);
    }
    const rows = table.locator('.admin-dashboard__feed-row:not(.admin-dashboard__feed-row--group) input[type="checkbox"]');
    const countBadge = page.locator('.admin-dashboard__selection .admin-selection__count');
    const keys = JSON.parse(await header.getAttribute('data-visible-keys'));
    const rowKeys = await rows.evaluateAll(inputs => inputs.map(input => input.value));
    expect(new Set(rowKeys).size).toBe(rowKeys.length);
    expect([...rowKeys].sort()).toEqual([...keys].sort());
    const total = keys.length;
    const verify = async selected => {
        await expectSelection(header, rows, countBadge, selected, total);
        const selectedKeys = await rows.evaluateAll(inputs => inputs.filter(input => input.checked).map(input => input.value));
        for (const group of await groups.all()) {
            const members = JSON.parse(await group.getAttribute('data-group-keys'));
            const selectedMembers = members.filter(key => selectedKeys.includes(key)).length;
            await expect(group).toHaveJSProperty('checked', selectedMembers === members.length);
            await expect(group).toHaveJSProperty('indeterminate', selectedMembers > 0 && selectedMembers < members.length);
        }
    };
    expect(total, 'Browser fixture requires two dashboard entries').toBeGreaterThanOrEqual(2);

    await verify(0);
    await header.click();
    await verify(total);
    await expectSelectionMenuDismissesOnEscape(page, page.locator('.admin-dashboard__selection'));
    await rows.first().uncheck();
    await verify(total - 1);
    await header.click();
    await verify(total);
    await header.click();
    await verify(0);
});
