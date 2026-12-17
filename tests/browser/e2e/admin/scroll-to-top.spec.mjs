import { expect, test } from '@playwright/test';
import { signIn } from '../../support/admin.mjs';

const utility = page => page.locator('[data-admin-scroll-to-top]');
const scrollToBottom = page => page.evaluate(() => window.scrollTo({
    top: document.documentElement.scrollHeight,
    behavior: 'instant',
}));

test('one protected shell control returns document scroll and keyboard focus to the top', async ({ page }) => {
    await page.goto('/admin/login');
    await expect(utility(page)).toHaveCount(0);
    await signIn(page);
    await page.setViewportSize({ width: 1280, height: 360 });
    await page.goto('/admin/pages');
    const button = utility(page);
    await expect(button).toHaveCount(1);
    await expect(button).toBeHidden();

    await scrollToBottom(page);
    await expect(button).toBeVisible();
    const box = await button.boundingBox();
    expect(box.x + box.width).toBeGreaterThan(1200);
    expect(box.y + box.height).toBeGreaterThan(290);

    await button.focus();
    await page.keyboard.press('Enter');
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
    await expect(button).toBeHidden();
    await expect(page.locator('.fi-main .admin-workspace__title')).toBeFocused();

    await page.setViewportSize({ width: 1280, height: 3000 });
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollHeight <= document.documentElement.clientHeight)).toBe(true);
    await expect(button).toBeHidden();

    await page.locator('.fi-sidebar').getByRole('link', { name: 'Dashboard', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Dashboard', exact: true })).toBeVisible();
    await expect(utility(page)).toHaveCount(1);
    await expect(utility(page)).toBeHidden();
});

test('a blocking dialog retains its own focus and document scroll lifecycle', async ({ page }) => {
    await signIn(page);
    await page.setViewportSize({ width: 1280, height: 360 });
    await page.goto('/admin/pages');
    await scrollToBottom(page);
    await expect(utility(page)).toBeVisible();

    const open = page.getByLabel('Page controls').getByRole('button', { name: 'Add page', exact: true });
    await open.scrollIntoViewIfNeeded();
    const before = await page.evaluate(() => window.scrollY);
    await open.click();
    await expect(page.getByRole('heading', { name: 'Add page', exact: true })).toBeVisible();
    await expect(utility(page)).toBeHidden();
    expect(await page.evaluate(() => window.scrollY)).toBe(before);

    await page.keyboard.press('Escape');
    await expect(page.getByRole('heading', { name: 'Add page', exact: true })).toBeHidden();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(before);
    await scrollToBottom(page);
    await expect(utility(page)).toBeVisible();
});

test('the mobile navigation drawer takes precedence over the floating control', async ({ page }) => {
    await signIn(page);
    await page.setViewportSize({ width: 390, height: 640 });
    await page.goto('/admin/pages');
    await scrollToBottom(page);
    await expect(utility(page)).toBeVisible();

    const topButton = await utility(page).boundingBox();
    const burger = await page.locator('.fi-topbar-open-sidebar-btn').boundingBox();
    const user = await page.locator('.fi-topbar .fi-user-menu-trigger').boundingBox();
    expect(topButton.width).toBe(burger.width);
    expect(topButton.height).toBe(user.height);

    // Revisit the document end after the button has appeared: any last
    // action, not only pagination, must be able to scroll above the circle.
    await scrollToBottom(page);
    const pager = await page.getByLabel('Pages pagination').boundingBox();
    expect(pager.y + pager.height).toBeLessThan(topButton.y);

    await page.locator('.fi-topbar-open-sidebar-btn').click();
    await expect(page.locator('.admin-sidebar-close-button')).toBeVisible();
    await expect(utility(page)).toBeHidden();

    await page.locator('.admin-sidebar-close-button').click();
    await expect(page.locator('.admin-sidebar-close-button')).toBeHidden();
    await expect(utility(page)).toBeVisible();
});
