import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';
import { signIn } from '../../support/admin.mjs';

test.setTimeout(90_000);

test('admin create dialog closes with Escape and can be opened again', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/pages');

  const open = page.getByLabel('Page controls').getByRole('button', { name: 'Add page', exact: true });
  const heading = page.getByRole('heading', { name: 'Add page', exact: true });

  await open.click();
  await expect(heading).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(heading).toBeHidden();
  await expect(open).toBeEnabled();

  await open.click();
  await expect(heading).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(heading).toBeHidden();
});

test('the page is scrollable again after dismissing an open modal', async ({ page }) => {
  await signIn(page);
  await page.setViewportSize({ width: 1280, height: 360 });
  await page.goto('/admin/pages');
  const height = await page.evaluate(() => document.scrollingElement.scrollHeight);
  const viewport = await page.evaluate(() => document.scrollingElement.clientHeight);
  expect(height, 'The fixture must have scrollable content').toBeGreaterThan(viewport);

  await page.getByLabel('Page controls').getByRole('button', { name: 'Add page', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Add page', exact: true })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('heading', { name: 'Add page', exact: true })).toBeHidden();

  await page.evaluate(() => window.scrollTo(0, document.scrollingElement.scrollHeight));
  await expect.poll(() => page.evaluate(() => document.scrollingElement.scrollTop)).toBeGreaterThan(0);
});

test('admin modal closes from sidebar, topbar and outer page background', async ({ page }) => {
  await signIn(page);
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/admin/pages');

  const open = page.getByLabel('Page controls').getByRole('button', { name: 'Add page', exact: true });
  const heading = page.getByRole('heading', { name: 'Add page', exact: true });

  for (const [region, x, y] of [
    ['sidebar', 24, 180],
    ['topbar', 500, 20],
    ['outer page edge', 1430, 220],
  ]) {
    await open.click();
    await expect(heading).toBeVisible();

    await page.mouse.click(x, y);
    await expect(heading, `clicking ${region} must close the dialog`).toBeHidden();
  }
});

test('shared Admin Help remains a single keyboard- and pointer-accessible native popover', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/general');
  const triggers = page.locator('.admin-help__trigger:visible');
  expect(await triggers.count(), 'The General editor must expose shared help labels')
    .toBeGreaterThanOrEqual(2);
  const first = triggers.nth(0);
  const second = triggers.nth(1);
  const firstPopover = first.locator('xpath=..').locator('.admin-help__popover');
  const secondPopover = second.locator('xpath=..').locator('.admin-help__popover');

  await first.hover();
  await expect(firstPopover).toBeVisible();
  await expect(first).toHaveAttribute('aria-expanded', 'true');
  await first.click();
  await expect(firstPopover).toBeVisible();

  await second.hover();
  await expect(secondPopover).toBeVisible();
  await expect(firstPopover).toBeHidden();
  await expect(second).toHaveAttribute('aria-expanded', 'true');
  await page.keyboard.press('Escape');
  await expect(secondPopover).toBeHidden();

  // Keyboard activation must use the same accessible trigger, not a separate
  // tooltip implementation. Escape dismisses without navigating the editor.
  await first.focus();
  await expect(firstPopover).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(firstPopover).toBeHidden();
  await expect(page).toHaveURL(/\/admin\/general(?:[/?#]|$)/);
});

test('Exhibition New stage preserves paired catalog selection and owns a single date picker', async ({ page }) => {
  const manifest = process.env.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE;
  expect(manifest, 'Supply the isolated browser fixture manifest').toBeTruthy();
  const { exhibitionEditor } = JSON.parse(readFileSync(manifest, 'utf8'));
  expect(exhibitionEditor?.url).toMatch(/^\/admin\/pages\/journal\/\d+$/);

  await signIn(page);
  await page.goto(exhibitionEditor.url);
  const stage = page.getByRole('region', { name: 'Journal editor and live public preview' });
  await stage.getByRole('button', { name: 'New', exact: true }).click();
  const organizer = stage.getByRole('combobox', { name: 'Organizer', exact: true });
  const venue = stage.getByRole('combobox', { name: 'Venue', exact: true });
  const organizers = page.getByRole('listbox', { name: 'Saved organizer entries' });
  const venues = page.getByRole('listbox', { name: 'Saved venue entries' });

  await organizer.fill('Browser Org');
  await organizers.getByRole('option', { name: 'Browser Organizer', exact: true }).click();
  await expect(organizer).toHaveValue('Browser Organizer');
  await venue.click();
  await expect(venues).toBeVisible();
  await venues.getByRole('option', { name: 'Browser Venue', exact: true }).click();
  await expect(venue).toHaveValue('Browser Venue');
  await expect(organizer).toHaveValue('Browser Organizer');

  const starts = stage.getByRole('button', { name: 'Starts: choose year, month or exact date' });
  const ends = stage.getByRole('button', { name: 'Ends: choose year, month or exact date' });
  const startsPicker = page.getByRole('dialog', { name: 'Starts date picker', exact: true });
  const endsPicker = page.getByRole('dialog', { name: 'Ends date picker', exact: true });

  await starts.click();
  await expect(startsPicker).toBeVisible();
  await ends.click();
  await expect(startsPicker).toBeHidden();
  await expect(endsPicker).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(endsPicker).toBeHidden();

  await starts.click();
  await startsPicker.getByRole('button', { name: 'Year', exact: true }).click();
  const year = startsPicker.getByRole('button', { name: /^\d{4}$/ }).first();
  const selectedYear = (await year.textContent()).trim();
  await year.click();
  await expect(starts).toHaveText(selectedYear);
  await starts.click();
  await startsPicker.getByRole('button', { name: 'Clear date', exact: true }).click();
  await expect(starts).toHaveText('Choose date');
  await expect(startsPicker).toBeHidden();
  await expect(organizer).toHaveValue('Browser Organizer');
  await expect(venue).toHaveValue('Browser Venue');
});
