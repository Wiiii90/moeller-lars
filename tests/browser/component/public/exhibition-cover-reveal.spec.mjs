import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

const source = path => readFileSync(new URL('../../../../resources/'+path, import.meta.url), 'utf8');
const svg = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="80"><rect width="100" height="80" fill="green"/></svg>');

async function load(page, { video = false, poster = true } = {}) {
    await page.setContent('<style>'+source('css/public-presentation.css')+'</style>'+
        '<article class="exhibition-entry"><details class="exhibition-entry__disclosure">'+
        '<summary class="exhibition-entry__summary"><span class="exhibition-entry__teaser">'+
        '<span class="exhibition-entry__teaser-media"><img src="'+svg+'"></span>'+
        '</span><span class="exhibition-entry__title">Exhibition</span></summary>'+
        '<figure class="exhibition-entry__cover">'+(video
            ? '<video controls preload="metadata" '+(poster ? 'poster="'+svg+'"' : '')+'></video>'
            : '<img src="'+svg+'" width="100" height="80" loading="lazy" alt="Cover">')+
        '</figure></details></article>');
    await page.locator('.exhibition-entry__teaser-media img').evaluate(image => image.decode());
    await page.evaluate(({ video }) => {
        const image = document.querySelector(video ? '.exhibition-entry__teaser-media img' : '.exhibition-entry__cover img');
        window.coverDecodes = [];
        image.decode = () => new Promise((resolve, reject) => window.coverDecodes.push({ resolve, reject }));
    }, { video });
    await page.addScriptTag({ content: source('js/journal-presentation.js').replace(/^export /gm, '')+
        '\nwindow.disposeJournal = initializeJournalPresentation();' });
    return {
        disclosure: page.locator('details'),
        teaser: page.locator('.exhibition-entry__teaser'),
        cover: page.locator('.exhibition-entry__cover'),
        title: page.locator('.exhibition-entry__title'),
    };
}

const toggle = (disclosure, open) => disclosure.evaluate((node, value) => new Promise(resolve => {
    node.addEventListener('toggle', resolve, { once: true });
    node.open = value;
}), open);

test('Exhibition keeps the teaser through decode and reveals without fading', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    const { disclosure, teaser, cover, title } = await load(page);
    await expect(cover.locator('img')).toHaveAttribute('loading', 'lazy');
    await title.click();
    await expect(disclosure).toHaveAttribute('open', '');
    await expect(disclosure).toHaveAttribute('data-exhibition-cover-state', 'pending');
    await expect(teaser).toBeVisible();
    await expect(cover.locator('img')).toBeHidden();
    await expect(cover.locator('img')).toHaveAttribute('loading', 'eager');
    await expect.poll(() => page.evaluate(() => window.coverDecodes.length)).toBe(1);
    await page.evaluate(() => window.coverDecodes[0].resolve());
    await expect(disclosure).toHaveAttribute('data-exhibition-cover-state', 'ready');
    await expect(teaser).toBeHidden();
    await expect(cover.locator('img')).toBeVisible();
    expect(await cover.evaluate(node => getComputedStyle(node).animationName)).toBe('exhibition-cover-enter');
    expect(await cover.evaluate(node => getComputedStyle(node).opacity)).toBe('1');
});

test('closing or disposing cancels stale handoffs and a failed decode releases the cover', async ({ page }) => {
    const { disclosure, teaser, cover } = await load(page);
    await toggle(disclosure, true);
    await expect.poll(() => page.evaluate(() => window.coverDecodes.length)).toBe(1);
    await toggle(disclosure, false);
    await toggle(disclosure, true);
    await expect.poll(() => page.evaluate(() => window.coverDecodes.length)).toBe(2);
    await page.evaluate(() => window.coverDecodes[0].resolve());
    await expect(disclosure).toHaveAttribute('data-exhibition-cover-state', 'pending');
    await expect(teaser).toBeVisible();
    await page.evaluate(() => window.coverDecodes[1].reject(new Error('decode failed')));
    await expect(disclosure).toHaveAttribute('data-exhibition-cover-state', 'error');
    await expect(cover.locator('img')).toBeVisible();
    expect(await cover.evaluate(node => getComputedStyle(node).animationName)).toBe('none');
    await toggle(disclosure, false);
    await toggle(disclosure, true);
    await expect.poll(() => page.evaluate(() => window.coverDecodes.length)).toBe(3);
    await page.evaluate(() => { window.disposeJournal(); window.coverDecodes[2].resolve(); });
    await expect(disclosure).not.toHaveAttribute('data-exhibition-cover-state', /.+/);
});

test('reduced motion suppresses the transform without changing readiness', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    const { disclosure, cover } = await load(page);
    await toggle(disclosure, true);
    await expect.poll(() => page.evaluate(() => window.coverDecodes.length)).toBe(1);
    await page.evaluate(() => window.coverDecodes[0].resolve());
    await expect(disclosure).toHaveAttribute('data-exhibition-cover-state', 'ready');
    expect(await cover.evaluate(node => getComputedStyle(node).animationName)).toBe('none');
});

test('video controls stay visible while the canonical poster decodes', async ({ page }) => {
    const { disclosure, teaser, cover } = await load(page, { video: true });
    await toggle(disclosure, true);
    await expect.poll(() => page.evaluate(() => window.coverDecodes.length)).toBe(1);
    await expect(teaser).toBeVisible();
    await expect(cover.locator('video')).toBeVisible();
    await expect(cover.locator('video')).toHaveAttribute('controls', '');
    await page.evaluate(() => window.coverDecodes[0].resolve());
    await expect(disclosure).toHaveAttribute('data-exhibition-cover-state', 'ready');
    await expect(teaser).toBeHidden();
});

test('video without a poster hands off when the first frame is available', async ({ page }) => {
    const { disclosure, teaser, cover } = await load(page, { video: true, poster: false });
    await toggle(disclosure, true);
    await expect(disclosure).toHaveAttribute('data-exhibition-cover-state', 'pending');
    await expect(cover.locator('video')).toBeVisible();
    await cover.locator('video').evaluate(video => {
        Object.defineProperty(video, 'readyState', { value: HTMLMediaElement.HAVE_CURRENT_DATA });
        video.dispatchEvent(new Event('loadeddata'));
    });
    await expect(disclosure).toHaveAttribute('data-exhibition-cover-state', 'ready');
    await expect(teaser).toBeHidden();
});
