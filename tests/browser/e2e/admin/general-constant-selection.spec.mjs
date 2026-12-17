import { expect, test } from '@playwright/test';
import { signIn } from '../../support/admin.mjs';

test('Constants selection cannot leave checked or mixed boxes after rapid select-all and row toggles', async ({ page }) => {
    await signIn(page);
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/admin/general');
    const prefix = 'Selection proof ' + Date.now();
    const addConstant = async (label, type) => {
        await page.locator('.admin-add-row').click();
        const dialog = page.getByRole('dialog', { name: 'Add constant', exact: true });
        await dialog.getByRole('combobox', { name: 'Type', exact: true }).selectOption(type);
        await dialog.getByRole('textbox', { name: 'Name', exact: true }).fill(prefix + ' ' + label);
        const value = type === 'text' ? 'Value' : 'Link address';
        await dialog.getByRole('textbox', { name: value, exact: true })
            .fill(type === 'text' ? label : 'https://gallery.example.test/');
        await dialog.getByRole('button', { name: 'Add', exact: true }).click();
        await expect(dialog).toBeHidden();
    };
    await addConstant('first', 'text');
    await addConstant('second', 'text');
    await addConstant('external', 'external');
    await page.getByPlaceholder('Name, type or value').fill(prefix);

    const table = page.getByRole('table', { name: 'Constants' });
    const checkbox = name => table.getByRole('checkbox', { name, exact: true });
    const masterName = 'Select all visible constants';
    const textsName = 'Select all visible items in Texts';
    const firstName = 'Select ' + prefix + ' first';
    const secondName = 'Select ' + prefix + ' second';
    const linkName = 'Select ' + prefix + ' external';
    const master = checkbox(masterName);
    const group = checkbox(textsName);
    const first = checkbox(firstName);
    const second = checkbox(secondName);
    const link = checkbox(linkName);
    const checkState = async (box, checked, partial = false) => {
        await expect(box).toHaveAttribute('aria-checked', partial ? 'mixed' : String(checked));
        await expect(box).toHaveJSProperty('indeterminate', partial);
        if (checked) await expect(box).toBeChecked();
        else await expect(box).not.toBeChecked();
    };
    const empty = async () => {
        await expect(page.getByRole('button', { name: 'Selected constants: 0', exact: true })).toBeDisabled();
        await expect(table.locator('input:checked, input:indeterminate')).toHaveCount(0);
        for (const box of [master, group, first, second, link]) await checkState(box, false);
    };

    await expect(table.locator('[data-constant-id]')).toHaveCount(3);
    await expect(table.getByRole('columnheader', { name: 'Group / Name', exact: true })).toBeVisible();
    expect(await table.locator('tbody[id^="constant-rows-"]').evaluateAll(nodes => nodes.map(node => node.id))).toEqual(['constant-rows-links', 'constant-rows-texts']);
    await expect(table.locator('#constant-rows-texts [data-constant-id] td strong')).toHaveText([prefix + ' first', prefix + ' second']);
    await master.click();
    await checkState(group, true);
    await first.click();
    await checkState(first, false);
    await checkState(second, true);
    await checkState(link, true);
    await checkState(group, false, true);
    await checkState(master, false, true);

    // One browser task intentionally batches the scope changes. The final
    // authoritative state is empty; none of the dirty inputs may stay checked.
    await page.evaluate(labels => {
        for (const label of labels) document.querySelector('input[aria-label="' + label + '"]').click();
    }, [textsName, firstName, textsName, masterName]);
    // Texts was mixed and becomes full, a single row is deselected, then Texts
    // is filled again. Clearing the now-full table clears all three scopes.
    await empty();

    await group.click();
    await checkState(group, true);
    await checkState(master, false, true);
    await group.click();
    await empty();
});
