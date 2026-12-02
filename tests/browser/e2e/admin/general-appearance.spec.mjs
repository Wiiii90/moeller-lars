import { test, expect } from '@playwright/test';
import { signIn, updatesLivewireField } from '../../support/admin.mjs';

test.setTimeout(90_000);

test('General keeps the same Preview frame through autosaves, tab switches and shared device controls', async ({ page }) => {
  await signIn(page);
  // The canonical Narrow workspace (<=64rem), not viewport width,
  // intentionally hides the parallel Preview. Exercise the wide stage.
  await page.setViewportSize({ width: 2200, height: 1000 });
  await page.goto('/admin/general', { waitUntil: 'domcontentloaded', timeout: 30_000 });
  const stage = page.locator('.general-appearance-stage');
  const preview = stage.locator('.admin-live-preview');
  const frame = preview.locator('iframe');
  await expect(frame).toHaveCount(1);
  await expect.poll(() => stage.evaluate(node => {
    const workspace = node.closest('.admin-workspace');
    return workspace.clientWidth / parseFloat(getComputedStyle(document.documentElement).fontSize);
  }), { message: 'General fixture must exceed the 64rem workspace preview breakpoint' }).toBeGreaterThan(64);
  await expect(frame).toBeVisible();
  await frame.evaluate(node => { window.generalFrameIdentity = node; });
  const retained = () => frame.evaluate(node => node === window.generalFrameIdentity && node.isConnected && node.clientWidth > 0);
  const titleTab = stage.getByRole('button', { name: 'Title', exact: true });
  await titleTab.click();
  const visibility = stage.locator('[data-appearance-panel="title"]')
    .getByRole('combobox', { name: 'Title', exact: true });
  const originalVisibility = await visibility.inputValue();
  const choose = async value => {
    await titleTab.click();
    if (await visibility.inputValue() === value) return;
    const saved = page.waitForResponse(response => updatesLivewireField(response.request(), 'header_name_visible'));
    await visibility.selectOption(value);
    expect((await saved).ok()).toBe(true);
    await expect(visibility).toHaveValue(value);
    await expect.poll(retained).toBe(true);
  };
  const toolbar = preview.getByRole('toolbar', { name: 'Live preview controls' });
  const device = toolbar.getByRole('combobox', { name: /^Device and viewport resolution:/ });
  const originalDevice = await device.inputValue();
  const reset = toolbar.getByRole('button', { name: 'Reset zoom to fitted size' });
  try {
    await choose(originalVisibility === '1' ? '0' : '1');
    for (const tab of ['Menu', 'Page', 'Global', 'Title']) {
      await stage.getByRole('button', { name: tab, exact: true }).click();
      await expect.poll(retained).toBe(true);
    }
    await device.selectOption('tablet-mini');
    await expect(preview).toHaveAttribute('data-preview-device', 'tablet');
    await toolbar.getByRole('button', { name: 'Rotate device', exact: true }).click();
    await expect(toolbar.getByRole('button', { name: 'Restore device orientation' })).toBeVisible();
    await toolbar.getByRole('button', { name: 'Zoom in preview' }).click();
    await expect(reset).toBeEnabled();
    await reset.click();
    await expect(reset).toBeDisabled();
    await expect.poll(retained).toBe(true);

    // Check an actual persisted value on reload, not merely Alpine state.
    await page.reload();
    await titleTab.click();
    await expect(visibility).toHaveValue(originalVisibility === '1' ? '0' : '1');
    await frame.evaluate(node => { window.generalFrameIdentity = node; });
  } finally {
    await choose(originalVisibility);
    await device.selectOption(originalDevice);
  }
});

test('General Site icon retains searchable Storage dropdown outside the clipped field pane', async ({ page }) => {
  await signIn(page);
  await page.setViewportSize({ width: 1900, height: 1000 });
  await page.goto('/admin/general', { waitUntil: 'domcontentloaded', timeout: 30_000 });

  const siteIcon = page.locator('.general-site-icon-control');
  const trigger = siteIcon.getByRole('combobox');
  await expect(trigger).toBeVisible();
  await trigger.click();
  await expect(trigger).toHaveAttribute('aria-expanded', 'true');

  const dropdown = siteIcon.locator('.admin-media-picker__dropdown');
  await expect(dropdown).toBeVisible();

  const search = dropdown.getByRole('searchbox', { name: 'Search Storage by filename or ALT text', exact: true });
  await expect(search).toBeVisible();
  await search.fill('no-browser-fixture-asset-matches-this-name');
  await expect(dropdown.getByText('No matching files in Storage')).toBeVisible();

  await search.press('Escape');
  await expect(trigger).toHaveAttribute('aria-expanded', 'false');
  await expect(dropdown).toBeHidden();
});
