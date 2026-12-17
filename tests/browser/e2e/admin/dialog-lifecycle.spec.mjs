import { readFileSync } from 'node:fs';
import { randomUUID } from 'node:crypto';
import { test, expect } from '@playwright/test';
import { adminDialogWindow, callsLivewireMethod, createCustomPage, findCustomPage, isLivewireUpdateUrl, signIn } from '../../support/admin.mjs';

test.setTimeout(90_000);

// The teleported list must retain the owning input's unique identity.
// A visible list alone is insufficient: the shared outside-click and blur
// logic relies on this same association to preserve real pointer selection.
async function expectCatalogOwnership(input, listbox, trigger) {
  await expect(input).toHaveAttribute('aria-expanded', 'true');
  await expect(listbox).toBeVisible();
  await expect.poll(async () => {
    const id = await input.getAttribute('aria-controls');
    if (!id) return false;
    const owner = await listbox.evaluate((element, expectedId) =>
      element.id === expectedId &&
      document.getElementById(expectedId) === element &&
      document.querySelectorAll('#' + CSS.escape(expectedId)).length === 1,
    id);
    return owner && await trigger.getAttribute('aria-controls') === id;
  }, { message: 'Catalog input, trigger and teleported listbox must share one unique owner ID' }).toBe(true);
}

test('account password generator fills both native fields without saving the account', async ({ page }) => {
  await signIn(page);
  await page.locator('.fi-user-menu-trigger:visible').click();
  await page.getByRole('button', { name: 'Account', exact: true }).click();

  const dialog = adminDialogWindow(page, 'Account & Security');
  await expect(dialog).toBeVisible();
  const password = dialog.locator('input[data-admin-password-input="account"]');
  const confirmation = dialog.locator('input[data-admin-password-confirmation="account"]');
  const generate = dialog.getByRole('button', { name: 'Generate secure password', exact: true });
  await expect(password).toBeEmpty();
  await expect(confirmation).toBeEmpty();

  let submitted = 0;
  const observeRequest = request => {
    if (callsLivewireMethod(request, 'callMountedAction')) submitted++;
  };
  page.on('request', observeRequest);
  try {
    await generate.click();
    await expect.poll(async () => (await password.inputValue()).length).toBe(28);
    await expect.poll(async () => (await password.inputValue()) === (await confirmation.inputValue())).toBe(true);

    const closed = page.waitForResponse(response => callsLivewireMethod(response.request(), 'unmountAction'));
    await dialog.getByRole('button', { name: 'Close', exact: true }).click();
    expect((await closed).ok()).toBe(true);
    await expect(dialog).toBeHidden();
    expect(submitted).toBe(0);
  } finally {
    page.off('request', observeRequest);
  }
  await page.locator('.fi-user-menu-trigger:visible').click();
  await page.getByRole('button', { name: 'Account', exact: true }).click();
  await expect(dialog).toBeVisible();
  await expect(password).toBeEmpty();
  await expect(confirmation).toBeEmpty();
  await dialog.getByRole('button', { name: 'Close', exact: true }).click();
});

test('authenticator setup centers instructions and separates Back from closing the stack', async ({ page }) => {
  await signIn(page);
  await page.setViewportSize({ width: 1440, height: 900 });
  const account = adminDialogWindow(page, 'Account & Security');
  const setup = adminDialogWindow(page, 'Set up authenticator app');
  const openAccount = async () => {
    await page.locator('.fi-user-menu-trigger:visible').click();
    await page.getByRole('button', { name: 'Account', exact: true }).click();
    await expect(account).toBeVisible();
    await expect(account.locator('[data-admin-dialog-back]')).toHaveCount(0);
  };
  const openSetup = async () => {
    await account.getByRole('button', { name: 'Set up', exact: true }).click();
    await expect(setup).toBeVisible();
  };

  await openAccount();
  await openSetup();
  for (const width of [1440, 390]) {
    await page.setViewportSize({ width, height: 900 });
    const geometry = await setup.evaluate((element, width) => {
      const header = element.querySelector('.fi-modal-header');
      const description = header.querySelector('.fi-modal-description');
      const group = element.querySelector('.admin-dialog-centered-content');
      const instruction = group.querySelector('.fi-sc-text');
      const manual = group.querySelector('.fi-sc-flex');
      const center = el => {
        const rect = el.getBoundingClientRect();
        return rect.left + rect.width / 2;
      };
      const headerStyle = getComputedStyle(header);
      const descStyle = getComputedStyle(description);
      return {
        centered: getComputedStyle(instruction).textAlign === 'center'
          && Math.abs(center(instruction) - center(group)) < 2,
        manualCentered: Array.from(manual.children).every(child =>
          width >= 640 || Math.abs(center(child) - center(group)) < 2)
          && getComputedStyle(manual).justifyContent === 'center',
        fullDescription: Math.abs(description.getBoundingClientRect().width
          - (header.clientWidth - parseFloat(headerStyle.paddingLeft) - parseFloat(headerStyle.paddingRight))) < 3,
        descriptionOneLine: description.clientHeight <= parseFloat(descStyle.lineHeight) + 2,
      };
    }, width);
    expect(geometry.centered).toBe(true);
    expect(geometry.manualCentered).toBe(true);
    expect(geometry.fullDescription).toBe(true);
    if (width === 1440) expect(geometry.descriptionOneLine).toBe(true);
  }

  await setup.locator('[data-admin-dialog-back]').click();
  await expect(setup).toBeHidden();
  await expect(account).toBeVisible();
  await page.setViewportSize({ width: 1440, height: 900 });
  await openSetup();
  await setup.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(setup).toBeHidden();
  await expect(account).toBeHidden();

  await openAccount();
  await openSetup();
  await page.mouse.click(24, 180);
  await expect(setup).toBeHidden();
  await expect(account).toBeHidden();
  await openAccount();
  await openSetup();
  await page.keyboard.press('Escape');
  await expect(setup).toBeHidden();
  await expect(account).toBeHidden();
});

test('admin create dialog closes with Escape and can be opened again', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/pages', { waitUntil: 'domcontentloaded' });
  await expect(page.getByRole('heading', { name: 'Pages', exact: true })).toBeVisible();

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

test.describe('wide touch-first workspace', () => {
  test.use({ hasTouch: true, viewport: { width: 1500, height: 1100 } });

  test('an attached mouse or keyboard can still move a dialog', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/pages', { waitUntil: 'domcontentloaded' });
    expect(await page.evaluate(() => matchMedia('(pointer: coarse)').matches)).toBe(true);
    await page.getByLabel('Page controls').getByRole('button', { name: 'Add page', exact: true }).click();

    const dialog = adminDialogWindow(page, 'Add page');
    const header = dialog.locator('.fi-modal-header');
    await expect(header).toHaveAttribute('tabindex', '0');
    await header.focus();
    await header.press('Alt+ArrowDown');
    const modal = page.getByRole('dialog', { name: 'Add page', exact: true });
    const offset = () => modal.evaluate(el => parseFloat(el.style.getPropertyValue('--admin-dialog-drag-y') || '0'));
    await expect.poll(offset).toBe(12);

    const handle = header.getByRole('heading', { name: 'Add page', exact: true });
    const point = await handle.boundingBox();
    await page.mouse.move(point.x + point.width / 2, point.y + point.height / 2);
    await page.mouse.down();
    await page.mouse.move(point.x + point.width / 2, point.y + point.height / 2 + 40, { steps: 4 });
    await page.mouse.up();
    await expect.poll(offset).toBe(52);

    await dialog.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(dialog).toBeHidden();
  });
});

test('native Edit close remains clickable during blur autosave and the saved value survives reopening', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/pages', { waitUntil: 'domcontentloaded' });
  const title = 'Modal close ' + randomUUID();
  const next = title + ' revised';
  await createCustomPage(page, title, 'modal-close-' + randomUUID());
  const openEdit = name => page.getByRole('row').filter({
    has: page.getByRole('link', { name, exact: true }),
  }).getByRole('button', { name: 'Edit', exact: true }).click();
  await openEdit(title);
  const dialog = adminDialogWindow(page, 'Edit page');
  await expect(dialog).toBeVisible();
  const input = dialog.getByRole('textbox', { name: 'Name', exact: true });
  const close = dialog.getByRole('button', { name: 'Close', exact: true });
  const responses = [];
  const observeResponse = response => {
    for (const method of ['callMountedAction', 'unmountAction']) {
      if (callsLivewireMethod(response.request(), method)) responses.push({ method, response });
    }
  };
  page.on('response', observeResponse);

  // Hold the real blur-triggered autosave request before it reaches the
  // server. The pointer release must reach the native X while Livewire is
  // busy, rather than waiting for loading to finish and masking the bug.
  let releaseSave;
  const gate = new Promise(resolve => { releaseSave = resolve; });
  let held = false;
  let heldHandler;
  const intercept = route => {
    if (!held && callsLivewireMethod(route.request(), 'callMountedAction')) {
      held = true;
      heldHandler = gate.then(() => route.continue());
      return heldHandler;
    }
    return route.continue();
  };
  try {
    await page.route(isLivewireUpdateUrl, intercept);
    let pointerDown = false;
    try {
      await input.fill(next);
      await expect(input).toBeFocused();
      const bounds = await close.boundingBox();
      expect(bounds).not.toBeNull();
      const point = { x: bounds.x + bounds.width / 2, y: bounds.y + bounds.height / 2 };
      await page.mouse.move(point.x, point.y);
      await page.mouse.down();
      pointerDown = true;
      await expect.poll(() => held, { message: 'Pointer down must start the native blur autosave' }).toBe(true);
      await expect(close).toBeEnabled();
      await expect.poll(() => close.evaluate((button, point) =>
        button.contains(document.elementFromPoint(point.x, point.y)), point
      ), { message: 'The X must still receive the real pointer release during autosave' }).toBe(true);
      await page.mouse.up();
      pointerDown = false;
      await expect(dialog).toBeHidden();
    } finally {
      releaseSave();
      try {
        if (pointerDown && !page.isClosed()) await page.mouse.up();
        if (heldHandler) await heldHandler;
      } finally {
        // This fresh page owns only this interception. Wait for any other
        // in-flight Livewire handlers, including the queued unmount request.
        if (!page.isClosed()) await page.unrouteAll({ behavior: 'wait' });
      }
    }

    for (const method of ['callMountedAction', 'unmountAction']) {
      await expect.poll(() => responses.filter(item => item.method === method).length).toBe(1);
      const result = responses.find(item => item.method === method).response;
      expect(result.ok()).toBe(true);
      expect(await result.finished()).toBeNull();
    }
    await expect(dialog).toBeHidden();
    await page.reload({ waitUntil: 'domcontentloaded' });
    await findCustomPage(page, next);
    await openEdit(next);
    await expect(input).toHaveValue(next);
    await close.click();
    await expect(dialog).toBeHidden();
  } finally {
    page.off('response', observeResponse);
  }
});

test('the page is scrollable again after dismissing an open modal', async ({ page }) => {
  await signIn(page);
  await page.setViewportSize({ width: 1280, height: 360 });
  await page.goto('/admin/pages', { waitUntil: 'domcontentloaded' });
  const height = await page.evaluate(() => document.scrollingElement.scrollHeight);
  const viewport = await page.evaluate(() => document.scrollingElement.clientHeight);
  expect(height, 'The fixture must have scrollable content').toBeGreaterThan(viewport);

  const open = page.getByLabel('Page controls').getByRole('button', { name: 'Add page', exact: true });
  await open.click();
  await expect(page.getByRole('heading', { name: 'Add page', exact: true })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('heading', { name: 'Add page', exact: true })).toBeHidden();

  await open.hover();
  const before = await page.evaluate(() => ({
    top: document.scrollingElement.scrollTop,
    remaining: document.scrollingElement.scrollHeight - document.scrollingElement.clientHeight - document.scrollingElement.scrollTop,
  }));
  expect(Math.max(before.top, before.remaining)).toBeGreaterThan(0);
  await page.mouse.wheel(0, before.top > before.remaining ? -420 : 420);
  await expect.poll(() => page.evaluate(() => document.scrollingElement.scrollTop)).not.toBe(before.top);
});

test('admin modal closes from sidebar, topbar and outer page background', async ({ page }) => {
  await signIn(page);
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/admin/pages', { waitUntil: 'domcontentloaded' });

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
  await page.goto('/admin/general', { waitUntil: 'domcontentloaded' });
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
  await second.focus();
  await expect(second).toBeFocused();
  await first.focus();
  await expect(first).toBeFocused();
  await expect(firstPopover).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(firstPopover).toBeHidden();
  await expect(page).toHaveURL(/\/admin\/general(?:[/?#]|$)/);
});

test('Exhibition New stage preserves paired catalog selection, picker ownership and independent disclosure', async ({ page }) => {
  test.setTimeout(90_000);
  const manifest = process.env.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE;
  expect(manifest, 'Supply the isolated browser fixture manifest').toBeTruthy();
  const { exhibitionEditor } = JSON.parse(readFileSync(manifest, 'utf8'));
  expect(exhibitionEditor?.url).toMatch(/^\/admin\/pages\/journal\/\d+$/);

  await signIn(page);
  expect((await page.goto(exhibitionEditor.url, { waitUntil: 'commit', timeout: 30_000 })).ok()).toBe(true);
  const stage = page.getByRole('region', { name: 'Journal editor and live public preview' });
  await stage.getByRole('button', { name: 'New', exact: true }).click();
  const organizer = stage.getByRole('combobox', { name: 'Organizer', exact: true });
  const venue = stage.getByRole('combobox', { name: 'Venue', exact: true });
  const organizers = page.getByRole('listbox', { name: 'Saved organizer entries' });
  const venues = page.getByRole('listbox', { name: 'Saved venue entries' });

  await organizer.fill('Browser Org');
  await expectCatalogOwnership(organizer, organizers,
    stage.getByRole('button', { name: 'Show saved organizer entries', exact: true }));
  await organizers.getByRole('option', { name: 'Browser Organizer', exact: true }).click();
  await expect(organizer).toHaveValue('Browser Organizer');
  await venue.click();
  await expectCatalogOwnership(venue, venues,
    stage.getByRole('button', { name: 'Show saved venue entries', exact: true }));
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

  // Disabled panels are inspectable without turning on their editorial option.
  // Use the owning shared panel, not the global collection of disclosure icons.
  for (const [label, field] of [
    ['Override Exhibition Details', ['textbox', 'Street address']],
    ['Description', null],
    ['Exhibition gallery', ['combobox', 'Presentation']],
  ]) {
    const panel = stage.locator('.admin-option-panel').filter({
      has: page.getByRole('switch', { name: label, exact: true }),
    });
    const toggle = panel.getByRole('switch', { name: label, exact: true });
    const body = panel.locator('.admin-option-panel__body');
    await expect(toggle).not.toBeChecked();
    await expect(body).toBeHidden();
    await panel.getByRole('button', { name: 'Expand options', exact: true }).click();
    await expect(body).toBeVisible();
    await expect(toggle).not.toBeChecked();
    if (field) await expect(body.getByRole(field[0], { name: field[1], exact: true })).toBeDisabled();
    await panel.getByRole('button', { name: 'Collapse options', exact: true }).click();
    await expect(body).toBeHidden();
    await expect(toggle).not.toBeChecked();
  }

  // An enabled panel must remain enabled if its user collapses the fields.
  const details = stage.locator('.admin-option-panel').filter({
    has: page.getByRole('switch', { name: 'Override Exhibition Details', exact: true }),
  });
  const enableDetails = details.getByRole('switch', { name: 'Override Exhibition Details', exact: true });
  await details.getByRole('button', { name: 'Expand options', exact: true }).click();
  await enableDetails.click();
  const street = details.getByRole('textbox', { name: 'Street address', exact: true });
  await expect(street).toBeEnabled();
  await street.fill('Synthetic street address');
  await street.press('Tab');
  await details.getByRole('button', { name: 'Collapse options', exact: true }).click();
  await expect(enableDetails).toBeChecked();
  await details.getByRole('button', { name: 'Expand options', exact: true }).click();
  await expect(street).toHaveValue('Synthetic street address');
});

test('closing a catalog Action leaves no detached listbox and the underlying Stage remains usable', async ({ page }) => {
  test.setTimeout(90_000);
  const manifest = process.env.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE;
  expect(manifest, 'Supply the isolated browser fixture manifest').toBeTruthy();
  const { exhibitionEditor } = JSON.parse(readFileSync(manifest, 'utf8'));
  expect(exhibitionEditor?.url).toBeTruthy();
  await signIn(page);
  expect((await page.goto(exhibitionEditor.url, { waitUntil: 'commit', timeout: 30_000 })).ok()).toBe(true);
  const stage = page.getByRole('region', { name: 'Journal editor and live public preview' });
  await stage.getByRole('button', { name: 'New', exact: true }).click();
  const open = page.getByLabel('Exhibition controls').getByRole('button', { name: 'Add exhibition', exact: true });
  const dialog = adminDialogWindow(page, 'Add exhibition');
  const listboxes = page.locator('[role="listbox"][aria-label="Saved organizer entries"]');

  for (let attempt = 0; attempt < 2; attempt++) {
    await open.click();
    await expect(dialog).toBeVisible({ timeout: 15_000 });
    const trigger = dialog.getByRole('button', { name: 'Show saved organizer entries', exact: true });
    await trigger.click();
    await expect(listboxes).toHaveCount(1);
    await expectCatalogOwnership(dialog.getByRole('combobox', { name: 'Organizer', exact: true }), listboxes, trigger);
    await expect(listboxes.getByRole('option', { name: 'Browser Organizer', exact: true })).toBeVisible();
    await dialog.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(dialog).toBeHidden();
    await expect(listboxes).toHaveCount(0);

    const organizer = stage.getByRole('combobox', { name: 'Organizer', exact: true });
    await organizer.fill('Browser Org');
    await expect(listboxes).toHaveCount(1);
    await expectCatalogOwnership(organizer, listboxes,
      stage.getByRole('button', { name: 'Show saved organizer entries', exact: true }));
    await listboxes.getByRole('option', { name: 'Browser Organizer', exact: true }).click();
    await expect(organizer).toHaveValue('Browser Organizer');
    await expect(listboxes).toHaveCount(0);
  }
});
