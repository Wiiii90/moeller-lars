import { expect } from '@playwright/test';

export async function signIn(page) {
  const email = process.env.PLAYWRIGHT_ADMIN_EMAIL;
  const password = process.env.PLAYWRIGHT_ADMIN_PASSWORD;
  expect(email, 'Disposable browser admin email is required').toBeTruthy();
  expect(password, 'Disposable browser admin password is required').toBeTruthy();

  await page.goto('/admin/login', { waitUntil: 'domcontentloaded' });
  await page.locator('input[type="email"]').fill(email);
  await page.locator('input[type="password"]').fill(password);
  await page.getByRole('button', { name: /sign in/i }).click();
  await expect(page).toHaveURL(/\/admin\/dashboard(?:[/?#]|$)/, { timeout: 60_000 });
}

/** Filament's semantic dialog wrapper can have zero height: its backdrop
 * and window container are fixed-position children. Assert the real window,
 * not the wrapper's bounding box (also when checking dismissal).
 */
export function adminDialogWindow(page, name) {
  return page.getByRole('dialog', { name, exact: true })
    .locator(':scope > .fi-modal-window-ctn > .fi-modal-window');
}

/** Prepare the existing Text Editor panel using real form controls.
 * A new component's panel can be disabled or collapsed while its editor
 * is not mounted. The test is about editing text, not the default switch.
 * Never set Livewire/Alpine state directly or bypass a disabled editor.
 */
export async function prepareNewRichTextEditor(page, dialog) {
  const panel = dialog.locator('.admin-option-panel').filter({
    has: page.getByRole('switch', { name: 'Text Editor', exact: true }),
  });
  const toggle = panel.getByRole('switch', { name: 'Text Editor', exact: true });
  await expect(toggle).toBeVisible();
  if (!await toggle.isChecked()) {
    await toggle.click();
  }
  await expect(toggle).toBeChecked();
  const body = panel.locator('.admin-option-panel__body');
  if (await panel.getByRole('button', { name: 'Expand options', exact: true }).isVisible()) {
    await panel.getByRole('button', { name: 'Expand options', exact: true }).click();
  }
  await expect(body).toBeVisible();
  const editor = body.locator('.admin-rich-text-editor-shell [contenteditable="true"]');
  await expect(editor).toHaveCount(1);
  await expect(editor).toBeEditable();
  return editor;
}

export async function submitNewRichTextComponent(page, dialog) {
  const [response] = await Promise.all([
    page.waitForResponse(result => callsLivewireMethod(result.request(), 'callMountedAction')),
    dialog.getByRole('button', { name: 'Add component', exact: true }).click(),
  ]);
  expect(response.ok()).toBe(true);
  await expect(dialog).toBeHidden();
}

/** Create a real Custom Page through its owning dialog, not the Stage editor. */
export async function createCustomPage(page, title, slug) {
  await page.getByLabel('Page controls').getByRole('button', { name: 'Add page', exact: true }).click();
  const dialog = adminDialogWindow(page, 'Add page');
  await expect(dialog).toBeVisible();
  await dialog.getByRole('textbox', { name: 'Name', exact: true }).fill(title);
  await dialog.getByRole('textbox', { name: 'Public slug', exact: true }).fill(slug);
  await dialog.getByRole('button', { name: 'Create page', exact: true }).click();
  await expect(dialog).toBeHidden({ timeout: 20_000 });
  return findCustomPage(page, title);
}

/** A new Page may be on a later result page; prove the actual table row exists. */
export async function findCustomPage(page, title) {
  await page.getByPlaceholder('Search pages').fill(title);
  const table = page.getByRole('table', { name: 'Pages', exact: true });
  const destination = table.getByRole('link', { name: title, exact: true });
  await expect(destination).toBeVisible();
  await expect(destination).toHaveAttribute('href', /\/admin\/pages\/custom\/\d+(?:[/?#]|$)/);
  // A 404 on Public alone only proves absence from Committed. The fixture
  // must also remain unpublished in Working, before and after reload.
  const row = table.getByRole('row').filter({
    has: page.getByRole('link', { name: title, exact: true }),
  });
  await expect(row.getByRole('button', { name: 'Publish', exact: true })).toBeVisible();
  await expect(row.getByRole('button', { name: 'Unpublish', exact: true })).toHaveCount(0);
  return destination;
}

/** Recognize both the plain and hashed Livewire update endpoint. */
export function isLivewireUpdateUrl(url) {
  return /\/livewire(?:-[^/]+)?\/update$/.test(new URL(url).pathname);
}

export function callsLivewireMethod(request, method, argument) {
  if (request.method() !== 'POST' || !isLivewireUpdateUrl(request.url())) return false;
  try {
    return request.postDataJSON().components.some(component =>
      (component.calls ?? []).some(call => call.method === method &&
        (argument === undefined || call.params?.[1] === argument)));
  } catch {
    return false;
  }
}

/** Match a Livewire update by its submitted field, not by an obsolete route. */
export function updatesLivewireField(request, field) {
  if (request.method() !== 'POST' || !isLivewireUpdateUrl(request.url())) return false;
  try {
    return request.postDataJSON().components.some(component =>
      Object.keys(component.updates ?? {}).some(key => key === field || key.endsWith('.' + field)));
  } catch {
    return false;
  }
}

/** Observe genuine AdminNotifier feedback from the mounted interaction. */
export async function observeAdminNotifications(page) {
  await page.evaluate(() => {
    window.__adminTestNotifications = [];
    window.addEventListener('admin-header-notification', event => {
      window.__adminTestNotifications.push(event.detail.notification ?? event.detail);
    });
  });
  return () => page.evaluate(() => window.__adminTestNotifications);
}

/** Verify the real session-backed Gallery Grid preference, without changing it. */
export async function expectGalleryGridMode(page, grid) {
  const option = page.getByRole('group', { name: 'Artwork view', exact: true })
    .getByRole('button', { name: 'Grid', exact: true });
  const picker = page.getByRole('combobox', { name: 'Artwork view', exact: true });
  if (await picker.isVisible()) {
    await expect(picker, 'Gallery Grid preference must survive reload').toHaveValue('grid');
  } else {
    await expect(option, 'Gallery Grid preference must survive a completed update and reload')
      .toHaveAttribute('aria-pressed', 'true');
  }
  await expect(page.locator('.gallery-workspace__result-surface')).toHaveAttribute('data-admin-view-mode', 'grid');
  await expect(grid).toBeVisible();
}

/** Use the actual hydrated view switch and wait for its persisted update. */
export async function selectGalleryGrid(page, grid) {
  const surface = page.locator('.gallery-workspace__result-surface');
  // The server-rendered aria-pressed value is visible before Alpine has
  // installed the entangled view switch. Do not lose the real click to
  // that hydration window, particularly on slower device projects.
  await expect.poll(() => surface.evaluate(element => {
    const owner = element.closest('[wire\\:id]');
    const id = owner?.getAttribute('wire:id');
    const mode = window.Alpine?.$data?.(element)?.viewMode;
    const wire = id ? window.Livewire?.find?.(id) : null;
    return typeof mode === 'string' && wire?.$get('viewMode') === mode
      && element.dataset.adminViewMode === mode;
  }), { message: 'Gallery view switch must have its live Alpine/Livewire owner' }).toBe(true);
  const option = page.getByRole('group', { name: 'Artwork view', exact: true })
    .getByRole('button', { name: 'Grid', exact: true });
  const picker = page.getByRole('combobox', { name: 'Artwork view', exact: true });
  const compact = await picker.isVisible();
  const selected = compact ? (await picker.inputValue()) === 'grid' : (await option.getAttribute('aria-pressed')) === 'true';
  if (!selected) {
    const [response] = await Promise.all([
      page.waitForResponse(result => updatesLivewireField(result.request(), 'viewMode')),
      compact ? picker.selectOption('grid') : option.click(),
    ]);
    expect(response.ok()).toBe(true);
    expect(await response.finished()).toBeNull();
  }
  await expectGalleryGridMode(page, grid);
}
