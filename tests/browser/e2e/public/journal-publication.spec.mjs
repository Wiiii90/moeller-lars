import { expect, test } from '@playwright/test';

// The disposable BrowserProfilingSeeder commits 26 entries per Journal.
// Admin ordering tests may change Working, but cannot alter this baseline
// without a publication commit (which requires a separate isolated fixture).
test('public Blog lists every committed entry in editorial order and opens its canonical detail', async ({ page }) => {
    const response = await page.goto('/browser-sort-blog');
    expect(response.status()).toBe(200);

    const entries = page.locator('.blog-entry__title a');
    const titles = Array.from({ length: 26 }, (_, index) => `Browser blog entry ${index + 1}`);
    await expect(entries).toHaveText(titles);
    const paths = await entries.evaluateAll(nodes => nodes.map(node => new URL(node.href).pathname));
    expect(new Set(paths).size).toBe(26);
    for (const path of paths) expect(path).toMatch(/^\/browser-sort-blog\/\d+$/);

    // Check an entry beyond the Admin table's first 25 rows through real navigation.
    await entries.last().click();
    await expect(page).toHaveURL(new RegExp(paths.at(-1) + '$'));
    await expect(page.locator('.blog-post__title')).toHaveText(titles.at(-1));
    await expect(page.locator('.blog-post__body')).toContainText('Synthetic Journal ordering content.');
    await page.locator('.blog-post__footer a').click();
    await expect(page).toHaveURL(/\/browser-sort-blog$/);
    await expect(entries).toHaveText(titles);
});

test('public Exhibitions retain the canonical equal-date order and all entries on narrow screens', async ({ page }) => {
    const response = await page.goto('/browser-sort-exhibitions');
    expect(response.status()).toBe(200);
    const titles = Array.from({ length: 26 }, (_, index) => `Browser exhibitions entry ${index + 1}`);
    const entries = page.locator('.exhibition-entry__title');
    await expect(entries).toHaveText(titles);
    await expect(page.locator('.exhibition-entry__date')).toHaveCount(26);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(entries).toHaveText(titles);
    await expect(entries.last()).toBeVisible();
});
