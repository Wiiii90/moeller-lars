import { expect, test } from '@playwright/test';
import { signIn } from '../../support/admin.mjs';

test('Dashboard and Activity keep a common clock frame on navigation', async ({ page }) => {
    await signIn(page);
    const geometry = async () => {
        const clock = page.locator('.activity-clock');
        await expect(clock).toBeVisible();

        return clock.evaluate(element => {
            const dial = element.querySelector('.activity-clock__dial').getBoundingClientRect();
            const caption = element.querySelector('.activity-clock__caption');
            const stage = element.closest('.admin-visual-stage').getBoundingClientRect();
            return {
                x: dial.x,
                y: dial.y,
                width: dial.width,
                height: dial.height,
                captionGap: caption.getBoundingClientRect().top - dial.bottom,
                captionEnd: stage.bottom - Math.max(...[...caption.children].map(node => node.getBoundingClientRect().bottom)),
            };
        });
    };
    const compare = (current, original) => {
        expect(current.width).toBeGreaterThan(0);
        expect(Math.abs(current.width - current.height)).toBeLessThan(1);
        expect(current.captionGap).toBeGreaterThan(0);
        expect(current.captionEnd).toBeGreaterThanOrEqual(0);
        for (const dimension of ['x', 'y', 'width', 'height']) {
            expect(Math.abs(current[dimension] - original[dimension]), dimension).toBeLessThan(1);
        }
    };

    for (const width of [390, 1024, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/admin/dashboard');
        const mobileActivity = page.locator('label[for="dashboard-overview-activity"]');
        if (await mobileActivity.isVisible()) await mobileActivity.click();
        const original = await geometry();

        await page.locator('.activity-clock').getByRole('link', { name: 'Open' }).click();
        await expect(page).toHaveURL(/\/admin\/activity(?:\?|$)/);
        const activityTabs = page.getByRole('group', { name: 'Activity stage' });
        if (await activityTabs.isVisible()) await activityTabs.getByRole('button', { name: 'Clock' }).click();
        compare(await geometry(), original);

        await page.goBack();
        await expect(page).toHaveURL(/\/admin\/dashboard(?:\?|$)/);
        if (await mobileActivity.isVisible()) await mobileActivity.click();
        compare(await geometry(), original);
    }
});
