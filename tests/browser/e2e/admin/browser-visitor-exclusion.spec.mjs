import { test, expect } from '@playwright/test';
import { adminDialogWindow, callsLivewireMethod, signIn } from '../../support/admin.mjs';

const cookieName = 'ml_analytics_exclude';

async function openSettings(page) {
  await page.locator('.fi-user-menu-trigger:visible').click();
  await page.getByText('Settings', { exact: true }).filter({ visible: true }).click();
  const dialog = adminDialogWindow(page, 'Settings');
  await expect(dialog).toBeVisible();
  return dialog;
}

function exclusionToggle(dialog) {
  return dialog.locator('[data-admin-control="analytics_excluded"]').getByRole('switch');
}

async function changeExclusion(page, toggle) {
  const [response] = await Promise.all([
    page.waitForResponse(result => callsLivewireMethod(result.request(), 'callMountedAction')),
    toggle.click(),
  ]);
  expect(response.ok()).toBe(true);
  expect(await response.finished()).toBeNull();
  const headers = await response.headersArray();
  const cookie = headers.find(header => header.name.toLowerCase() === 'set-cookie' &&
    header.value.startsWith(cookieName + '='));
  expect(cookie, 'The actual Settings response must contain the ingress cookie').toBeDefined();
  expect(cookie.value).toMatch(/;\s*path=\/(?:;|$)/i);
  expect(cookie.value).toMatch(/;\s*secure(?:;|$)/i);
  expect(cookie.value).toMatch(/;\s*httponly(?:;|$)/i);
  expect(cookie.value).toMatch(/;\s*samesite=lax(?:;|$)/i);
  expect(cookie.value).not.toMatch(/;\s*domain=/i);
  return cookie.value;
}

test('Settings excludes only this browser and restores the actual cookie state across navigation', async ({ page, context, browser }) => {
  test.setTimeout(90_000);
  await signIn(page);
  const localCookie = async () => (await context.cookies()).find(cookie => cookie.name === cookieName);
  let dialog = await openSettings(page);
  let toggle = exclusionToggle(dialog);
  await expect(toggle).not.toBeChecked();
  const enabled = await changeExclusion(page, toggle);
  expect(enabled).toMatch(/^ml_analytics_exclude=1;/);
  await expect.poll(async () => (await localCookie())?.value).toBe('1');
  expect((await localCookie()).expires).toBeGreaterThan(Date.now() / 1000 + 364 * 86400);

  await dialog.getByRole('button', { name: 'Close', exact: true }).click();
  await page.getByRole('link', { name: 'General', exact: true }).click();
  await expect(page).toHaveURL(/\/admin\/general(?:[/?#]|$)/);
  dialog = await openSettings(page);
  toggle = exclusionToggle(dialog);
  await expect(toggle).toBeChecked();
  await dialog.getByRole('button', { name: 'Close', exact: true }).click();

  const publicRequest = page.waitForRequest(request => request.isNavigationRequest() &&
    new URL(request.url()).pathname === '/');
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  expect((await (await publicRequest).allHeaders()).cookie).toMatch(/(?:^|;\s*)ml_analytics_exclude=1(?:;|$)/);

  const other = await browser.newContext({ baseURL: new URL(page.url()).origin });
  try {
    const independentPage = await other.newPage();
    await signIn(independentPage);
    const independentDialog = await openSettings(independentPage);
    await expect(exclusionToggle(independentDialog)).not.toBeChecked();
  } finally {
    await other.close();
  }

  await page.goto('/admin/dashboard', { waitUntil: 'domcontentloaded' });
  dialog = await openSettings(page);
  toggle = exclusionToggle(dialog);
  await expect(toggle).toBeChecked();
  const disabled = await changeExclusion(page, toggle);
  expect(disabled).toMatch(/;\s*max-age=0(?:;|$)/i);
  await expect.poll(localCookie).toBeUndefined();
  await dialog.getByRole('button', { name: 'Close', exact: true }).click();
  await page.reload({ waitUntil: 'domcontentloaded' });
  dialog = await openSettings(page);
  await expect(exclusionToggle(dialog)).not.toBeChecked();
});
