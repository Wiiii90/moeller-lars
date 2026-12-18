import { test, expect } from '@playwright/test';
import { signIn, callsLivewireMethod } from '../../support/admin.mjs';

for (const colorScheme of ['light', 'dark']) {
    test('login follows system ' + colorScheme + ' and preserves the flat auth surface', async ({ page }) => {
        await page.emulateMedia({ colorScheme, reducedMotion: 'reduce' });
        await page.goto('/admin/login', { waitUntil: 'domcontentloaded' });
        const main = page.locator('.fi-simple-main');
        const backdrop = page.locator('.fi-simple-layout > svg.admin-auth-light-field');
        await expect(main).toBeVisible();
        await expect(backdrop).toBeVisible();
        const styles = await main.evaluate(element => ({
            shadow: getComputedStyle(element).boxShadow,
            surface: getComputedStyle(element).backgroundColor,
            dark: document.documentElement.classList.contains('dark'),
            overflow: document.documentElement.scrollWidth > window.innerWidth,
        }));
        expect(styles).toEqual({ shadow: 'none', surface: 'rgba(0, 0, 0, 0)', dark: colorScheme === 'dark', overflow: false });
        // A wide window must not expose a dialog-sized artwork edge. A short
        // mobile viewport should retain the same coverage and horizontal fit.
        for (const viewport of [{ width: 2048, height: 1037 }, { width: 390, height: 667 }]) {
            await page.setViewportSize(viewport);
            await expect.poll(() => main.evaluate(element => {
                const field = element.closest('.fi-simple-layout').querySelector(':scope > .admin-auth-light-field');
                const { left, top, width, height } = field.getBoundingClientRect();
                const surface = getComputedStyle(element, '::before');
                const frame = getComputedStyle(element);
                return {
                    coverage: [left, top, width, height].map(Math.round),
                    mask: getComputedStyle(field).maskImage,
                    fittedSurface: parseFloat(surface.inset) === parseFloat(frame.getPropertyValue('--admin-auth-frame-width')),
                    radius: surface.borderTopLeftRadius,
                    narrowGutters: window.innerWidth > 736 || (
                        element.getBoundingClientRect().left + parseFloat(surface.inset) >= 34
                        && parseFloat(frame.paddingLeft) - parseFloat(surface.inset) >= 16
                    ),
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                };
            })).toEqual({
                coverage: [0, 0, viewport.width, viewport.height],
                mask: 'none',
                fittedSurface: true,
                radius: '4px',
                narrowGutters: true,
                overflow: false,
            });
        }
        // Tapered shapes are filled and softened, never stroked outlines.
        await expect(backdrop.locator(':is(line, polyline, [stroke])')).toHaveCount(0);
        const pigmentPaths = backdrop.locator('.auth-pigment-field path');
        expect(await pigmentPaths.count()).toBeGreaterThan(8);
        const cores = backdrop.locator('.auth-electric-field').first();
        if (colorScheme === 'dark') await expect(cores).toBeVisible();
        else await expect(cores).toBeHidden();
        await expect(page.locator('[data-admin-auth-boot]')).toBeHidden();
        for (const viewport of [{ width: 2048, height: 1037 }, { width: 390, height: 667 }]) {
            await page.setViewportSize(viewport);
            const geometry = async () => ({
                frame: await main.boundingBox(),
                heading: await main.getByRole('heading', { level: 1 }).evaluate(el => {
                    const { x, y, height } = el.getBoundingClientRect();
                    return { x, y, height };
                }),
                email: await main.locator('input[type="email"]').boundingBox(),
            });
            const login = await geometry();
            const forgotPassword = main.getByRole('link', { name: /forgot password/i });
            await forgotPassword.click();
            await expect(backdrop).toBeVisible();
            await expect(page.locator('[data-admin-auth-boot]')).toHaveCount(0);
            const back = main.getByRole('link', { name: /back to login/i });
            await expect(back).toBeVisible();
            await expect.poll(geometry).toEqual(login);
            await back.click();
            await expect(forgotPassword).toBeVisible();
            await expect.poll(geometry).toEqual(login);
        }
    });
}

test('successful native sign in reaches real startup milestones and releases the shell', async ({ page }) => {
    await signIn(page);
    await page.waitForFunction(() => performance.getEntriesByName('admin:boot:4').length > 0);
    await expect(page.locator('[data-admin-auth-boot]')).toBeHidden();
    await expect(page.locator('[data-admin-boot-blocked]')).toHaveCount(0);
    // The local chart must have been mounted before the handoff released
    // the dashboard, rather than replacing the fallback in a later frame.
    await expect(page.locator('.admin-dashboard [data-admin-viz="storage-capacity"]')).toHaveClass(/\bis-ready\b/);
    const milestones = await page.evaluate(() => [2, 3, 4].map(phase =>
        performance.getEntriesByName('admin:boot:' + phase).at(-1)?.startTime));
    expect(milestones.every(Number.isFinite)).toBe(true);
    expect(milestones[0]).toBeLessThanOrEqual(milestones[1]);
    expect(milestones[1]).toBeLessThanOrEqual(milestones[2]);
    const prepared = await page.evaluate(() => performance.getEntriesByName('admin:boot:visuals-ready').at(-1)?.startTime);
    expect(Number.isFinite(prepared)).toBe(true);
    expect(prepared).toBeLessThanOrEqual(milestones[2]);
    const surface = await page.evaluate(() => performance.getEntriesByName('admin:boot:surface-ready').at(-1)?.startTime);
    expect(Number.isFinite(surface)).toBe(true);
    expect(surface).toBeLessThanOrEqual(prepared);
    const documentIdentity = await page.evaluate(() => performance.timeOrigin);
    await page.getByRole('link', { name: 'Pages', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Pages', exact: true })).toBeVisible();
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(documentIdentity);
    await expect(page.locator('[data-admin-auth-boot]')).toHaveCount(0);
});

for (const colorScheme of ['light', 'dark']) {
    test('stored ' + colorScheme + ' choice overrides the system before login', async ({ page }) => {
        await page.emulateMedia({ colorScheme: colorScheme === 'light' ? 'dark' : 'light' });
        await page.addInitScript(mode => localStorage.setItem('filament:theme:mode', mode), colorScheme);
        await page.goto('/admin/login');
        await expect(page.locator('.fi-simple-main')).toBeVisible();
        await expect.poll(() => page.evaluate(() => document.documentElement.classList.contains('dark')))
            .toBe(colorScheme === 'dark');
        await expect(page.locator('.fi-theme-switcher')).toHaveCount(0);
    });
}

test('native authentication animates the pending startup with reduced motion set and releases failed login', async ({ page }) => {
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    await page.emulateMedia({ colorScheme: 'light', reducedMotion: 'reduce' });
    await page.route(/\/livewire(?:-[^/]+)?\/update$/, async route => {
        if (callsLivewireMethod(route.request(), 'authenticate')) await gate;
        await route.continue();
    });
    try {
        await page.goto('/admin/login');
        await page.locator('input[type="email"]').fill('invalid@example.test');
        await page.locator('input[type="password"]').fill('incorrect-password');
        await page.getByRole('button', { name: /sign in/i }).click();
        const boot = page.locator('[data-admin-auth-boot]');
        await expect(boot).toBeVisible();
        await expect(boot).toHaveAttribute('data-phase', 'pending');
        await expect(boot.getByRole('status')).toHaveText('Signing in');
        const backdrop = boot.locator(':scope > svg.admin-auth-light-field');
        await expect(backdrop).toBeVisible();
        await expect(backdrop).toHaveCSS('mask-image', 'none');
        expect(await backdrop.evaluate(element => {
            const { x, y, width, height } = element.getBoundingClientRect();
            return [x, y, width - window.innerWidth, height - window.innerHeight];
        })).toEqual([0, 0, 0, 0]);
        const rail = boot.getByRole('progressbar');
        await expect(rail).toBeVisible();
        await expect(rail).not.toHaveAttribute('aria-valuenow');
        const movement = await rail.evaluate(async element => {
            const before = getComputedStyle(element, '::before').transform;
            await new Promise(resolve => setTimeout(resolve, 220));
            const after = getComputedStyle(element, '::before').transform;
            return { before, after, animation: getComputedStyle(element, '::before').animationName };
        });
        expect(movement.animation).toBe('admin-auth-rail');
        expect(movement.before).not.toBe(movement.after);
        await expect(page.locator('.fi-simple-layout')).toHaveAttribute('data-admin-boot-blocked', '');
        const pigment = boot.locator('.auth-pigment-field').first();
        await expect(pigment).toHaveCSS('animation-name', 'admin-auth-pigment-pulse');
        const pigmentOpacity = await pigment.evaluate(element => getComputedStyle(element).opacity);
        await expect.poll(() => pigment.evaluate(element => getComputedStyle(element).opacity)).not.toBe(pigmentOpacity);
        const region = boot.locator('.auth-light-region').first();
        await expect(region).toHaveCSS('animation-name', 'admin-auth-energy');
        const transform = await region.evaluate(element => getComputedStyle(element).transform);
        await expect.poll(() => region.evaluate(element => getComputedStyle(element).transform)).not.toBe(transform);
    } finally {
        release();
    }
    await expect(page.locator('.fi-simple-layout')).not.toHaveAttribute('data-admin-boot-blocked', '');
    await expect(page.locator('[data-admin-auth-boot]')).toBeHidden();
});

test('native theme changes settle in one paint transaction without reloading the document', async ({ page }) => {
    await signIn(page);
    await page.waitForFunction(() => performance.getEntriesByName('admin:boot:4').length > 0);
    const initialDocument = await page.evaluate(() => performance.timeOrigin);
    const initialDark = await page.evaluate(() => document.documentElement.classList.contains('dark'));
    const chart = page.locator('.admin-dashboard [data-admin-viz="storage-capacity"] canvas').first();
    await expect(chart).toBeAttached();
    const canvas = await chart.elementHandle();
    for (const dark of [!initialDark, initialDark]) {
        const previous = await page.evaluate(() => performance.getEntriesByName('admin:theme:switch').length);
        await page.evaluate(dark => window.dispatchEvent(new CustomEvent('theme-changed', {
            detail: dark ? 'dark' : 'light',
        })), dark);
        await page.waitForFunction(({ previous, dark }) =>
            document.documentElement.classList.contains('dark') === dark
            && performance.getEntriesByName('admin:theme:switch').length > previous
            && !document.documentElement.hasAttribute('data-admin-theme-switching'), { previous, dark });
        expect(await page.evaluate(() => performance.timeOrigin)).toBe(initialDocument);
        expect(await chart.evaluate((element, original) => element === original, canvas)).toBe(true);
    }
    await canvas.dispose();
});

test('an existing session has an opaque first-document cover before the admin runtime initializes', async ({ page }) => {
    await signIn(page);
    await page.waitForFunction(() => performance.getEntriesByName('admin:boot:4').length > 0);
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    const asset = /\/(?:build\/assets\/admin-viz-[^/]+\.js|resources\/js\/admin-viz\.js)(?:\?.*)?$/;
    let requested = false;
    await page.route(asset, async route => {
        requested = true;
        await gate;
        await route.continue();
    });
    try {
        await page.reload({ waitUntil: 'commit' });
        await expect.poll(() => requested).toBe(true);
        const boot = page.locator('[data-admin-auth-boot]');
        await expect(boot).toBeVisible();
        await expect(boot).toHaveAttribute('data-arrival', '');
        await expect(boot).not.toHaveAttribute('data-boot-owned');
        await expect(boot.getByRole('status')).toHaveText('Loading Dashboard');
        // The cover precedes the shell in the actual document and is opaque
        // before any application script can display a partial main surface.
        expect(await boot.evaluate(element =>
            element.parentElement === document.body
            && Number(getComputedStyle(element).opacity) === 1
            && !!(element.compareDocumentPosition(document.querySelector('.fi-layout')) & Node.DOCUMENT_POSITION_FOLLOWING)
        )).toBe(true);
    } finally {
        release();
    }
    await page.waitForFunction(() => performance.getEntriesByName('admin:boot:4').length > 0);
    await expect(page.locator('[data-admin-auth-boot]')).toBeHidden();
    await expect(page.locator('.fi-main-ctn')).toHaveCSS('opacity', '1');
    await expect(page.locator('.admin-dashboard [data-admin-viz="storage-capacity"]')).toHaveClass(/\bis-ready\b/);
    await page.getByRole('link', { name: 'Pages', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Pages', exact: true })).toBeVisible();
    await expect(page.locator('[data-admin-auth-boot]')).toHaveCount(0);
});
