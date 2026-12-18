import { test, expect } from '@playwright/test';
import { signIn, updatesLivewireField } from '../../support/admin.mjs';

test.setTimeout(90_000);

test('General keeps the same Preview frame through autosaves, tab switches and shared device controls', async ({ page }) => {
  await signIn(page);
  // The canonical Narrow workspace (<=64rem), not viewport width,
  // intentionally hides the parallel Preview. Exercise the wide stage.
  await page.setViewportSize({ width: 2200, height: 1000 });
  const dashboardReference = await page.locator('.admin-dashboard .admin-metric:visible').first().boundingBox();
  await page.goto('/admin/general', { waitUntil: 'domcontentloaded', timeout: 30_000 });
  const metrics = page.locator('.general-status-metrics');
  await expect(metrics).toBeVisible();
  for (const label of ['Total constants', 'Unfilled values', 'Complete editions', 'Custom constants', 'Languages with text', 'Selected sections']) {
    await expect(metrics.getByText(label, { exact: true })).toBeVisible();
  }
  await expect(metrics.locator('.admin-metric__detail:visible')).toHaveCount(6);
  for (const cell of await metrics.locator('.admin-metric:visible').all()) {
    expect((await cell.boundingBox()).height).toBeCloseTo(dashboardReference.height, 0);
  }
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
  const headerTab = stage.getByRole('button', { name: 'Header', exact: true });
  await headerTab.click();
  const visibility = stage.locator('[data-appearance-panel="header"]')
    .getByRole('switch', { name: 'Title', exact: true });
  const originalVisibility = (await visibility.getAttribute('aria-checked')) === 'true';
  const choose = async value => {
    await headerTab.click();
    if ((await visibility.getAttribute('aria-checked')) === String(value)) return;
    const saved = page.waitForResponse(response => updatesLivewireField(response.request(), 'header_name_visible'));
    await visibility.click();
    expect((await saved).ok()).toBe(true);
    await expect(visibility).toHaveAttribute('aria-checked', String(value));
    await expect.poll(retained).toBe(true);
  };
  const toolbar = preview.getByRole('toolbar', { name: 'Live preview controls' });
  const device = toolbar.getByRole('combobox', { name: /^Device and viewport resolution:/ });
  const originalDevice = await device.inputValue();
  const reset = toolbar.getByRole('button', { name: 'Reset zoom to fitted size' });
  try {
    await choose(!originalVisibility);
    for (const tab of ['Footer', 'Page', 'Global', 'Header']) {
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
    await headerTab.click();
    await expect(visibility).toHaveAttribute('aria-checked', String(!originalVisibility));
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

test('a disabled Title color panel does not dim or disable active Title fields', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/general');
  const stage = page.locator('.general-appearance-stage');
  await stage.getByRole('button', { name: 'Header', exact: true }).click();

  const header = stage.locator('[data-appearance-panel="header"]');
  const titleSwitch = header.getByRole('switch', { name: 'Title', exact: true });
  const titlePanel = titleSwitch.locator('xpath=ancestor::*[contains(concat(" ",normalize-space(@class)," ")," admin-option-panel ")][1]');
  const titleBody = titlePanel.locator('.admin-option-panel__body').first();
  const colorSwitch = titlePanel.getByRole('switch', { name: 'Title color', exact: true });
  const titleText = titlePanel.getByRole('textbox', { name: 'Text', exact: true });

  const setSwitch = async (control, field, checked) => {
    if ((await control.getAttribute('aria-checked')) !== String(checked)) {
      const match = page.waitForResponse(response => updatesLivewireField(response.request(), field));
      await control.click();
      expect((await match).ok()).toBe(true);
    }
    await expect(control).toHaveAttribute('aria-checked', String(checked));
  };

  const startTitle = (await titleSwitch.getAttribute('aria-checked')) === 'true';
  await setSwitch(titleSwitch, 'header_name_visible', true);
  const disclosure = titlePanel.locator('.admin-option-panel__disclosure').first();
  if ((await disclosure.getAttribute('aria-expanded')) === 'false') await disclosure.click();
  const startColor = (await colorSwitch.getAttribute('aria-checked')) === 'true';
  try {
    await setSwitch(colorSwitch, 'header_name_enabled', false);
    await expect(titleBody).toHaveAttribute('data-admin-panel-disabled', 'false');
    await expect(titleBody).toHaveCSS('opacity', '1');
    await expect(titleText).toBeEnabled();
    await titleText.click();
    await expect(titleText).toBeFocused();
    await setSwitch(titleSwitch, 'header_name_visible', false);
    if ((await disclosure.getAttribute('aria-expanded')) === 'false') await disclosure.click();
    await expect(titleBody).toHaveAttribute('data-admin-panel-disabled', 'true');
    await expect(titleText).toBeDisabled();
  } finally {
    await setSwitch(titleSwitch, 'header_name_visible', true);
    if ((await disclosure.getAttribute('aria-expanded')) === 'false') await disclosure.click();
    await setSwitch(colorSwitch, 'header_name_enabled', startColor);
    await setSwitch(titleSwitch, 'header_name_visible', startTitle);
  }
});

test('General keeps Formats and Legal page controls in Settings', async ({ page }) => {
  await signIn(page);
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto('/admin/general', { waitUntil: 'domcontentloaded' });

  const stage = page.locator('.general-appearance-stage');
  const global = stage.locator('[data-appearance-panel="global"]');
  await expect(global.getByText('Formats', { exact: true })).toHaveCount(0);
  await expect(global.getByRole('switch', { name: 'Legal page' })).toHaveCount(0);
  const toolbar = page.getByLabel('General controls', { exact: true });
  const settingsButton = toolbar.getByRole('button', { name: 'Settings', exact: true });
  const settings = page.getByRole('dialog', { name: 'General settings' });
  await settingsButton.click();
  const panel = settings.locator('.admin-option-panel').filter({ has: page.getByText('Formats', { exact: true }) });
  await expect(panel).toBeVisible();
  await expect(panel.getByRole('switch')).toHaveCount(0);
  const disclosure = panel.locator('.admin-option-panel__disclosure');
  await expect(disclosure).toHaveCount(0);
  const dates = panel.getByRole('combobox', { name: /^Dates/ });
  const original = await dates.inputValue();
  expect(['de-DE', 'en-GB', 'en-US']).toContain(original);
  await expect(panel.locator('.admin-panel-inline-field')).toHaveCount(4);
  for (const field of await panel.locator('.admin-panel-inline-field.fi-fo-field, .admin-panel-inline-field .fi-fo-field').all()) {
    await expect(field).toHaveCSS('display', 'flex');
  }

  const zone = panel.locator('.fi-select-input-btn');
  const selectedZone = zone.locator('.fi-select-input-value-label');
  const time = panel.getByRole('combobox', { name: /^Time(?! zone)/ });
  const numbers = panel.getByRole('combobox', { name: /^Numbers/ });
  await expect(zone).not.toHaveCSS('background-image', 'none');
  await expect(zone).toHaveCSS('background-repeat', 'no-repeat');
  await expect(zone).not.toHaveCSS('background-size', 'auto');
  await expect(zone).not.toHaveCSS('background-position', '0% 0%');
  for (const native of [dates, numbers, time]) {
    for (const property of ['background-image', 'background-repeat', 'background-size', 'background-position']) {
      const expected = await zone.evaluate((element, name) => getComputedStyle(element).getPropertyValue(name), property);
      await expect(native).toHaveCSS(property, expected);
    }
  }
  // Equal field groups, not equal label widths: short labels must not
  // steal space from the selected value merely to align different rows.
  const geometry = () => panel.evaluate(node => {
    return ['regional_format', 'number_format', 'time_format', 'time_zone'].map(name => {
      const wrapper = node.querySelector('[data-admin-control="' + name + '"]');
      const field = wrapper.matches('.fi-fo-field') ? wrapper : wrapper.querySelector('.fi-fo-field');
      const label = field.querySelector('.fi-fo-field-label-col');
      const content = field.querySelector('.fi-fo-field-content-col');
      const box = field.getBoundingClientRect();
      return { x: box.x, y: box.y, width: box.width, right: box.right,
        gap: content.getBoundingClientRect().left - label.getBoundingClientRect().right,
        labelMinWidth: getComputedStyle(label).minWidth };
    });
  });
  await expect.poll(async () => {
    const [d, n, t, z] = await geometry();
    return Math.max(Math.abs(d.width - n.width), Math.abs(t.width - z.width),
      Math.abs(d.x - t.x), Math.abs(n.x - z.x), Math.abs(n.right - z.right),
      Math.abs(d.y - n.y), Math.abs(t.y - z.y));
  }).toBeLessThan(2);
  for (const field of await geometry()) {
    expect(field.labelMinWidth).toBe('0px');
    expect(field.gap).toBeLessThan(9);
  }
  await dates.hover();
  await expect(dates).toHaveAttribute('title', await dates.evaluate(node => node.selectedOptions[0].label));
  await expect(selectedZone).not.toHaveText('');
  await expect(selectedZone).toHaveCSS('white-space', 'nowrap');
  await expect(selectedZone).toHaveCSS('text-overflow', 'ellipsis');
  await zone.hover();
  await expect(zone).toHaveAttribute('title', (await selectedZone.textContent()).trim());
  await expect.poll(async () => {
    const [nativeBox, searchableBox] = await Promise.all([time.boundingBox(), zone.boundingBox()]);
    return Math.abs(nativeBox.height - searchableBox.height);
  }).toBeLessThan(1);
  await zone.click();
  const listId = await zone.getAttribute('aria-controls');
  const search = page.locator('input[aria-controls="' + listId + '"]');
  await expect(search).toBeVisible();
  await search.fill('Berlin');
  await expect(page.locator('[id="' + listId + '"]').getByRole('option', { name: /Europe\/Berlin/ })).toBeVisible();
  await search.fill('Paris');
  const paris = page.locator('[id="' + listId + '"]').getByRole('option', { name: /Europe\/Paris/ });
  await expect(paris).toBeVisible();
  await paris.hover();
  await expect(paris).toHaveAttribute('title', /Europe\/Paris/);
  await search.press('Escape');
  await page.keyboard.press('Escape');
  await expect(settings).toBeHidden();
  await settingsButton.click();
  await expect(dates).toHaveValue(original);

  const legalSwitch = settings.getByRole('switch', { name: /^Legal page/ });
  await expect(legalSwitch).toBeVisible();
  const legalPanel = settings.locator('.admin-option-panel').filter({ has: page.getByRole('switch', { name: /^Legal page/ }) });
  await expect(legalPanel.getByText('Published sections', { exact: true })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Preview Legal page', exact: true })).toHaveCount(0);
  const legalSections = legalPanel.locator('[data-admin-control="legal_page_sections"]');
  await expect(legalSections).toHaveClass(/admin-control-field/);
  const sectionInputs = legalSections.locator('input[type="checkbox"]');
  await expect(sectionInputs).toHaveCount(4);
  await expect(sectionInputs.first()).toHaveCSS('margin-top', '0px');
  const checkboxSize = await sectionInputs.first().evaluate(input => ({
    actual: parseFloat(getComputedStyle(input).width),
    expected: .72 * parseFloat(getComputedStyle(document.documentElement).fontSize),
  }));
  expect(Math.abs(checkboxSize.actual - checkboxSize.expected)).toBeLessThan(.1);
  await expect(legalSections.locator('.fi-fo-checkbox-list-option').first()).toHaveCSS('display', 'grid');
  await expect(page.getByText('Regional Formats', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Social profiles', { exact: true })).toHaveCount(0);
  await expect(page.locator('.general-social-section')).toHaveCount(0);
  const table = page.getByRole('table', { name: 'Constants' });
  await page.keyboard.press('Escape');
  await expect(settings).toBeHidden();
  await expect(toolbar.getByRole('searchbox')).toBeVisible();
  await expect(toolbar.getByRole('button', { name: 'Add constant' })).toBeVisible();
  await expect(toolbar.getByRole('button', { name: /^(List|Grid|Dense)$/ })).toHaveCount(0);
  await expect(table.getByRole('columnheader', { name: 'Icon' })).toHaveCount(0);
  await page.locator('#constant-group-contact').click();
  await expect(table.locator('#constant-rows-contact tr[data-constant-id]')).toHaveCount(3);
  await expect(table.locator('#constant-rows-contact .admin-constants-table__member-identity strong')).toHaveText([
    'Public email', 'Contact form recipient', 'Contact form button',
  ]);
  await page.locator('#constant-group-site').click();
  await expect(table.locator('#constant-rows-site .admin-constants-table__member-identity strong')).toHaveText([
    'Title', 'Favicon',
  ]);

  await page.setViewportSize({ width: 390, height: 844 });
  await expect.poll(() => table.evaluate(element => element.scrollWidth - element.parentElement.clientWidth)).toBeLessThanOrEqual(1);
});

test('Constants retains its type filter in the same popover across viewport changes', async ({ page }) => {
  await page.setViewportSize({ width: 1700, height: 950 });
  await signIn(page);
  await page.goto('/admin/general');
  const controls = page.getByLabel('General controls');
  const type = controls.getByLabel('Constant type', { exact: true });
  const trigger = controls.getByRole('button', { name: 'Filters', exact: true });
  const table = page.getByRole('table', { name: 'Constants' });
  await expect(type).toBeHidden();
  await expect(trigger).toBeVisible();
  await trigger.click();
  await type.selectOption('legal');
  await expect(table.locator('tr[data-constant-id]')).toHaveCount(4);

  await page.setViewportSize({ width: 390, height: 900 });
  await expect(trigger).toBeVisible();
  await expect(trigger).toHaveAttribute('aria-expanded', 'true');
  await expect(type).toBeVisible();
  await expect(type).toHaveValue('legal');
  await type.selectOption('contact');
  await expect(table.locator('tr[data-constant-id]')).toHaveCount(3);
  await expect(table.getByText('Public email', { exact: true })).toBeVisible();
  await expect.poll(() => table.evaluate(element => element.scrollWidth - element.parentElement.clientWidth)).toBeLessThanOrEqual(1);

  await page.setViewportSize({ width: 1700, height: 950 });
  await expect(trigger).toBeVisible();
  await expect(type).toBeVisible();
  await expect(type).toHaveValue('contact');
  await page.keyboard.press('Escape');
  await expect(type).toBeHidden();
});

test('Scrollbar uses the shared inline hex controls and a paired opacity field', async ({ page }) => {
  await page.setViewportSize({ width: 2200, height: 1000 });
  await signIn(page);
  await page.goto('/admin/general');
  const stage = page.locator('.general-appearance-stage');
  await stage.getByRole('button', { name: 'Page', exact: true }).click();
  const enabled = stage.locator('[data-appearance-panel="page"]').getByRole('switch', { name: 'Scrollbar', exact: true });
  const panel = enabled.locator('xpath=ancestor::*[contains(concat(" ",normalize-space(@class)," ")," admin-option-panel ")][1]');
  const disclosure = panel.locator('.admin-option-panel__disclosure');
  const colors = panel.getByRole('combobox', { name: 'Colors', exact: true });
  const originalEnabled = (await enabled.getAttribute('aria-checked')) === 'true';
  const setEnabled = async value => {
    if ((await enabled.getAttribute('aria-checked')) === String(value)) return;
    const saved = page.waitForResponse(response => updatesLivewireField(response.request(), 'scrollbar_enabled'));
    await enabled.click();
    expect((await saved).ok()).toBe(true);
    await expect(enabled).toHaveAttribute('aria-checked', String(value));
  };
  const setMode = async value => {
    if (await colors.inputValue() === value) return;
    const saved = page.waitForResponse(response => updatesLivewireField(response.request(), 'scrollbar_color_mode'));
    await colors.selectOption(value);
    expect((await saved).ok()).toBe(true);
    await expect(colors).toHaveValue(value);
  };
  let originalMode;
  try {
    await setEnabled(true);
    if ((await disclosure.getAttribute('aria-expanded')) === 'false') await disclosure.click();
    originalMode = await colors.inputValue();
    await setMode('custom');

    const field = name => panel.locator('[data-admin-control="' + name + '"]');
    const thumb = field('scrollbar_thumb_color');
    const track = field('scrollbar_track_hex');
    const opacity = field('scrollbar_track_opacity');
    await expect(thumb.locator('input.fi-input')).toHaveValue(/^#[0-9a-f]{6}$/i);
    await expect(track.locator('input.fi-input')).toHaveValue(/^#[0-9a-f]{6}$/i);
    await expect(opacity.locator('input.fi-input')).toBeVisible();

    for (const control of [thumb, track, opacity]) {
      await expect(control).toHaveClass(/admin-panel-inline-field/);
      const inner = control.locator('.fi-fo-field').or(control.and(panel.locator('.fi-fo-field')));
      await expect(inner).toHaveCSS('display', 'flex');
    }

    await expect.poll(async () => {
      const [widthBox, colorsBox, trackBox, opacityBox] = await Promise.all([
        field('scrollbar_width').boundingBox(), colors.boundingBox(), track.boundingBox(), opacity.boundingBox(),
      ]);
      if (!widthBox || !colorsBox || !trackBox || !opacityBox) return Infinity;
      return Math.max(Math.abs(widthBox.y + widthBox.height / 2 - colorsBox.y - colorsBox.height / 2),
        Math.abs(trackBox.y - opacityBox.y));
    }).toBeLessThan(3);

    const savedHex = await track.locator('input.fi-input').inputValue();
    const savedOpacity = await opacity.locator('input.fi-input').inputValue();
    await setMode('system');
    await expect(thumb).toBeHidden();
    await expect(track).toBeHidden();
    await expect(opacity).toBeHidden();
    await setMode('custom');
    await expect(track.locator('input.fi-input')).toHaveValue(savedHex);
    await expect(opacity.locator('input.fi-input')).toHaveValue(savedOpacity);
  } finally {
    if (originalMode) await setMode(originalMode);
    await setEnabled(originalEnabled);
  }
});
