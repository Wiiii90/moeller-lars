import { test, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { createCustomPage, findCustomPage, signIn } from '../../support/admin.mjs';

test('creating an unpublished Page persists across reload without publishing a public route', async ({ page, request }, testInfo) => {
  await signIn(page);
  await page.goto('/admin/pages');
  // Targeted reruns may reuse the same disposable database.
  const suffix = randomUUID() + '-' + testInfo.repeatEachIndex + '-' + testInfo.retry;
  const title = 'Browser creation ' + suffix;
  const slug = 'browser-creation-' + suffix;

  await createCustomPage(page, title, slug);

  await page.reload();
  await findCustomPage(page, title);
  // The standalone API request fixture does not inherit the signed-in page cookies.
  const publicResponse = await request.get('/' + slug, { maxRedirects: 0 });
  expect(publicResponse.status()).toBe(404);
});

test('New Stage shows the selectable No parent default and persists the actual chosen parent', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/pages');
  const stage = page.getByLabel('Pages editor and live public preview');
  await stage.getByRole('button', { name: 'New', exact: true }).click();
  const form = stage.locator('.admin-visual-stage__field-scroll:visible');
  const parent = form.getByRole('combobox', { name: 'Parent', exact: true });
  const name = form.getByRole('textbox', { name: 'Name', exact: true });
  const submit = stage.getByLabel('New page actions').getByRole('button', { name: 'Submit', exact: true });

  await expect(parent).toHaveValue('');
  await expect(parent.locator('option:checked')).toHaveText('No parent');
  const rootChoice = parent.locator('option[value=""]');
  await expect(rootChoice).toBeEnabled();

  const parentId = await parent.locator('option').evaluateAll(options =>
    options.find(option => option.value !== '' && !option.disabled)?.value);
  expect(parentId, 'The fixture needs an eligible parent page').toBeTruthy();

  const suffix = randomUUID();
  for (const [title, selectedId, expectedId] of [
    ['Stage root ' + suffix, null, ''],
    ['Stage child ' + suffix, parentId, parentId],
    ['Stage cleared ' + suffix, '', ''],
  ]) {
    await expect(parent).toHaveValue('');
    if (selectedId === '') {
      await parent.selectOption(parentId);
      await parent.selectOption('');
      await expect(parent.locator('option:checked')).toHaveText('No parent');
    } else if (selectedId !== null) {
      await parent.selectOption(selectedId);
    }
    await name.fill(title);
    await submit.click();
    await expect(name).toHaveValue('');
    await expect(parent).toHaveValue('');
    await page.getByPlaceholder('Search pages').fill(title);
    const row = page.locator('.admin-pages__row').filter({ hasText: title });
    await expect(row).toHaveAttribute('data-parent-id', expectedId);
    await page.getByPlaceholder('Search pages').fill('');
  }
});
