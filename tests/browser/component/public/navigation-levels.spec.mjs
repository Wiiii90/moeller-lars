import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

// Isolated real-browser regression: no Laravel server, DB or application session.
const style = readFileSync(new URL('../../../../resources/css/public-presentation.css', import.meta.url), 'utf8');
const navigationScript = readFileSync(new URL('../../../../resources/js/public-navigation.js', import.meta.url), 'utf8');

function fixture(path) {
    const withinAbout = path === '/about' || path === '/biography';
    const parentLink = `<a href="/about" data-navigation-parent-link aria-controls="child-about" aria-expanded="${withinAbout}"><span class="site-navigation__label">ABOUT</span></a>`;
    const link = (label, url, selected = false) =>
        `<div class="site-navigation__item ${selected ? 'is-active' : ''}" data-navigation-item data-navigation-key="${url}"><div class="site-navigation__primary"><a href="${url}" ${selected ? 'aria-current="page"' : ''}><span class="site-navigation__label">${label}</span></a></div></div>`;
    return `<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>${style}</style></head>
        <body class="public-site">
        <header class="site-header">
          <div class="site-navigation" data-site-navigation>
            <div class="site-navigation__rail" data-navigation-main ${withinAbout ? 'hidden' : ''}>
              <button type="button" class="site-navigation__control" data-direction="previous" aria-label="Previous page" hidden>‹</button>
              <nav aria-label="Main navigation" data-navigation-window-scroll>
                ${link('HOME', '/')}
                ${link('PRINTS', '/prints')}
                ${link('PAINTING', '/painting')}
                <div class="site-navigation__item ${withinAbout ? 'is-active' : ''}" data-navigation-item data-navigation-key="about"><div class="site-navigation__primary">${parentLink}</div></div>
                ${link('DRAWINGS', '/drawings')}
                ${link('EXHIBITIONS', '/exhibitions')}
              </nav>
              <button type="button" class="site-navigation__control" data-direction="next" aria-label="Next page" hidden>›</button>
            </div>
            <div class="site-navigation__submenu" id="child-about" data-navigation-submenu ${withinAbout ? '' : 'hidden'}>
              <button type="button" class="site-navigation__control" data-direction="previous" aria-label="Previous subpage" hidden>‹</button>
              <div class="site-navigation__content" data-navigation-content>
                <button class="site-navigation__back" type="button" data-navigation-back aria-label="Return to main navigation from About" title="Return to main navigation">
                    <svg class="public-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M9 14 4 9l5-5M20 20v-7a4 4 0 0 0-4-4H4"/></svg>
                    <span class="site-navigation__back-label">ABOUT</span>
                </button>
                <span class="site-navigation__breadcrumb-separator" aria-hidden="true"></span>
                <nav aria-label="About subnavigation" data-navigation-window-scroll>
                  ${link('ABOUT', '/about', path === '/about')}
                  ${link('BIOGRAPHY', '/biography', path === '/biography')}
                  ${link('CHRONOLOGY', '/chronology')}
                  ${link('EXHIBITIONS', '/about-exhibitions')}
                  ${link('CONTACT', '/contact')}
                </nav>
              </div>
              <button type="button" class="site-navigation__control" data-direction="next" aria-label="Next subpage" hidden>›</button>
            </div>
          </div>
        </header><main id="content"></main>
        <script type="module">import { initializePublicNavigation } from '/public-navigation.js'; initializePublicNavigation();</script>
        </body></html>`;
}

test.beforeEach(async ({ page }) => {
    await page.route('https://navigation.test/**', async (route) => {
        const path = new URL(route.request().url()).pathname;
        await route.fulfill(path === '/public-navigation.js'
            ? { status: 200, contentType: 'text/javascript', body: navigationScript }
            : { status: 200, contentType: 'text/html', body: fixture(path) });
    });
});

test('parent switches to contextual child navigation and back', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 700 });
    await page.goto('https://navigation.test/');
    await expect(page.locator('[data-navigation-main]')).toBeVisible();
    await expect(page.locator('#child-about')).toBeHidden();
    await page.locator('[data-navigation-parent-link]').click();

    await expect(page.locator('[data-navigation-main]')).toBeHidden();
    await expect(page.locator('#child-about')).toBeVisible();
    await expect(page.locator('[data-navigation-back] .site-navigation__back-label')).toHaveText('ABOUT');
    await expect(page.locator('[data-navigation-back] .public-icon')).toBeVisible();
    await expect(page.locator('[data-navigation-back]')).toHaveAttribute('aria-label', 'Return to main navigation from About');
    expect(await page.locator('[data-navigation-main]:visible, [data-navigation-submenu]:visible').count()).toBe(1);

    // A parent with its own URL remains reachable from the new level.
    await page.locator('#child-about a[href="/about"]').click();
    await expect(page).toHaveURL('https://navigation.test/about');
    await expect(page.locator('#child-about')).toBeVisible();
    await expect(page.locator('#child-about a[href="/about"]')).toHaveAttribute('aria-current', 'page');

    await page.getByRole('button', { name: 'Return to main navigation from About' }).click();
    await expect(page.locator('[data-navigation-main]')).toBeVisible();
    await expect(page.locator('#child-about')).toBeHidden();
});

test('direct child route remains selected and Escape returns to main', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 700 });
    await page.goto('https://navigation.test/biography');
    await expect(page.locator('#child-about')).toBeVisible();
    await expect(page.locator('[data-navigation-main]')).toBeHidden();
    await expect(page.locator('#child-about a[href="/biography"]')).toHaveAttribute('aria-current', 'page');

    await page.getByRole('button', { name: 'Return to main navigation from About' }).focus();
    await page.keyboard.press('Escape');
    await expect(page.locator('[data-navigation-main]')).toBeVisible();
    await expect(page.locator('#child-about')).toBeHidden();
});


test('General reading inset preserves the title and Artwork caption edges in wide shallow windows', async ({ page }) => {
    await page.setContent(`<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
        <style>${style}
        * { box-sizing: border-box; }
        body { margin: 0; }
        :root {
            --public-shell-max: 1920px;
            --public-art-max: 1770px;
            --public-content-padding: 75px;
            --public-content-padding-ratio: .0390625;
            --public-gallery-available-height: 200px;
        }
        </style>
        <body class="public-site">
        <header class="site-header site-header--name-inside site-header--title-align-left">
            <div class="site-navigation-surface"><div class="site-navigation">
                <h1 class="site-name-heading"><a class="site-title">Artist</a></h1>
            </div></div>
        </header>
        <main class="site-content" id="content">
            <div class="artwork-list">
                <article class="artwork-card artwork-card--gallery-dimensioned" data-fitted-caption="side">
                    <div class="artwork-card__composition" style="--gallery-media-aspect: 1">
                        <div class="artwork-card__link"><div style="width: 100%; aspect-ratio: 1; background: gray"></div></div>
                        <div class="artwork-card__footer">Artwork information</div>
                    </div>
                </article>
            </div>
        </main></body>`);
    const measure = () => page.evaluate(() => {
        const content = document.querySelector('#content');
        const rect = content.getBoundingClientRect();
        const title = document.querySelector('.site-title').getBoundingClientRect();
        const caption = document.querySelector('.artwork-card__footer').getBoundingClientRect();
        return {
            width: rect.width,
            inset: parseFloat(getComputedStyle(content).paddingRight),
            titleInset: title.left - rect.left,
            captionInset: rect.right - caption.right,
        };
    });
    let tall;
    for (const height of [900, 390]) {
        await page.setViewportSize({ width: 1264, height });
        const g = await measure();
        expect(g.inset).toBeGreaterThan(40);
        expect(Math.abs(g.inset - g.width * .0390625)).toBeLessThan(1);
        expect(Math.abs(g.titleInset - g.inset)).toBeLessThan(1);
        expect(Math.abs(g.captionInset - g.inset)).toBeLessThan(1);
        if (tall) expect(g.inset).toBeCloseTo(tall.inset, 2);
        else tall = g;
    }
    await page.setViewportSize({ width: 2100, height: 900 });
    expect((await measure()).inset).toBeCloseTo(75, 2);
    await page.locator('.artwork-card').evaluate(node => delete node.dataset.fittedCaption);
    await page.setViewportSize({ width: 390, height: 844 });
    const narrow = await measure();
    expect(narrow.inset).toBeGreaterThanOrEqual(10);
    expect(narrow.width - 2 * narrow.inset).toBeGreaterThanOrEqual(320);
    expect(Math.abs(narrow.titleInset - narrow.inset)).toBeLessThan(1);
});
