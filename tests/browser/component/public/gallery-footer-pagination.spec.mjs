import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const source = path => readFileSync(new URL('../../../../resources/'+path, import.meta.url), 'utf8');
const css = source('css/public-presentation.css');
const script = source('js/public-gallery-batches.js').replace('export function ', 'function ')
    + '\nwindow.disposeGalleryBatches = initializeGalleryBatches(document.body);';
const deferred = () => {
    let release;
    const promise = new Promise(resolve => { release = resolve; });
    return { promise, release };
};

function gallery(id, { more = true, embedded = false } = {}) {
    const list = `<div data-gallery-infinite><article>First artwork ${id}</article></div>
        ${more ? `<a data-gallery-load-more href="/batch/${id}?gallery_page=2">
            <span data-gallery-load-more-label>Load more artworks</span>
            <span data-gallery-load-more-dots hidden><span>...</span></span>
        </a>` : ''}`;
    return embedded ? `<section class="custom-page__component">${list}</section>` : list;
}

async function load(page, markup, respond, { native = false } = {}) {
    if (native) {
        await page.addInitScript(() => { delete window.IntersectionObserver; });
    }
    await page.route('http://gallery-footer.test/**', async route => {
        const url = new URL(route.request().url());
        if (url.pathname !== '/') return respond(route, url);
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><style>${css}</style>
            <body class="public-site">
                <main id="content">${markup}</main>
                <footer class="site-footer"><a href="/legal#legal-imprint">Imprint</a></footer>
                <script>${script}</script>
            </body>` });
    });
    await page.goto('http://gallery-footer.test/');
    return page.locator('.site-footer');
}

test('standalone Gallery keeps the Footer out of interim batches, including a slow final response', async ({ page }) => {
    const second = deferred();
    const last = deferred();
    const footer = await load(page, gallery('a'), async (route, url) => {
        const index = Number(url.searchParams.get('gallery_page'));
        await (index === 2 ? second.promise : last.promise);
        await route.fulfill({ json: { html: `<article>Artwork batch ${index}</article>`, nextPage: index === 2 ? 3 : null } });
    });
    await expect(page.locator('[data-gallery-load-more]')).toHaveAttribute('aria-busy', 'true');
    await expect(footer).toBeHidden();
    second.release();
    await expect(page.getByText('Artwork batch 2')).toBeVisible();
    await expect(page.locator('[data-gallery-load-more]')).toHaveAttribute('aria-busy', 'true');
    await expect(footer).toBeHidden();
    last.release();
    await expect(page.getByText('Artwork batch 3')).toBeVisible();
    await expect(page.locator('[data-gallery-load-more]')).toHaveCount(0);
    await expect(footer.getByRole('link', { name: 'Imprint' })).toBeVisible();
});

test('Custom Page waits for each embedded Gallery independently', async ({ page }) => {
    const first = deferred();
    const second = deferred();
    const markup = gallery('a', { embedded: true }) + gallery('b', { embedded: true });
    const footer = await load(page, markup, async (route, url) => {
        const a = url.pathname.endsWith('/a');
        await (a ? first.promise : second.promise);
        await route.fulfill({ json: { html: `<article>Last ${a ? 'A' : 'B'}</article>`, nextPage: null } });
    });
    await expect(footer).toBeHidden();
    first.release();
    await expect(page.getByText('Last A')).toBeVisible();
    await expect(footer).toBeHidden();
    second.release();
    await expect(page.getByText('Last B')).toBeVisible();
    await expect(footer).toBeVisible();
});

test('after a failed batch the Footer is reachable while the native retry remains usable', async ({ page }) => {
    let count = 0;
    const last = deferred();
    const footer = await load(page, gallery('a'), async route => {
        if (++count === 1) return route.fulfill({ status: 503 });
        await last.promise;
        return route.fulfill({ json: { html: '<article>Recovered artwork</article>', nextPage: null } });
    });
    const link = page.getByRole('link', { name: 'Retry loading artworks' });
    await expect(link).toBeVisible();
    await expect(footer).toBeVisible();
    await link.click();
    await expect(footer).toBeHidden();
    last.release();
    await expect(page.getByText('Recovered artwork')).toBeVisible();
    await expect(footer).toBeVisible();
});

test('a native pagination link and lazy Exhibition images do not affect Footer visibility', async ({ page }) => {
    const footer = await load(page, gallery('a') + '<article><img loading="lazy" alt="Exhibition photo"></article>', route => route.abort(), { native: true });
    await expect(page.getByRole('link', { name: 'Load more artworks' })).toHaveAttribute('href', '/batch/a?gallery_page=2');
    await expect(footer).toBeVisible();
});

test('a single-batch Gallery or lazy Exhibition never hides the Footer', async ({ page }) => {
    const footer = await load(page, gallery('a', { more: false })
        + '<article><img loading="lazy" alt="Exhibition photo"></article>', route => route.abort());
    await expect(page.locator('[data-gallery-load-more]')).toHaveCount(0);
    await expect(footer).toBeVisible();
});
