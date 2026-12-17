import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const modules = ['gallery-hero.js', 'matomo.js', 'public-media-playback.js'];
async function loadHero(page, slides, { media = false } = {}) {
    const markup = [
        '<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">',
        '<div data-gallery-hero data-artwork-viewer-sequence>',
        ...slides.map((name, index) => [
            '<div data-gallery-hero-slide ' + (index ? 'hidden' : '') + ' data-test-slide="' + name + '">',
            media ? '<video data-public-loop-video data-video-sound="0" width="100" height="100"></video>' : '',
            '<nav class="artwork-card__actions">',
            '<button data-gallery-hero-direction="previous">Previous</button>',
            '<button data-gallery-hero-direction="next">Next</button>',
            '</nav></div>',
        ].join('')),
        '</div>',
    ].join('');
    await page.route('http://hero.test/**', async route => {
        const name = new URL(route.request().url()).pathname.slice(1);
        if (!name) return route.fulfill({ contentType: 'text/html', body: markup });
        if (!modules.includes(name)) return route.abort();
        const body = readFileSync(new URL('../../../../resources/js/'+name, import.meta.url), 'utf8');
        return route.fulfill({ contentType: 'application/javascript', body });
    });
    await page.goto('http://hero.test/');
    await page.evaluate(async useMedia => {
        if (useMedia) {
            for (const video of document.querySelectorAll('video')) {
                let paused = true;
                Object.defineProperty(video, 'paused', { get: () => paused });
                video.play = async () => { paused = false; video.dispatchEvent(new Event('play')); };
                video.pause = () => { paused = true; video.dispatchEvent(new Event('pause')); };
            }
            const { initializePublicMediaPlayback } = await import('/public-media-playback.js');
            initializePublicMediaPlayback();
        }
        const { initializeGalleryHero } = await import('/gallery-hero.js');
        initializeGalleryHero();
    }, media);
}

test('Hero group arrows cycle only the rendered group members and retain keyboard focus', async ({ page }) => {
    await loadHero(page, ['one', 'two', 'three']);
    const slides = page.locator('[data-gallery-hero-slide]');
    await expect(slides.nth(0)).toBeVisible();
    await slides.nth(0).locator('[data-gallery-hero-direction="previous"]').click();
    await expect(slides.nth(2)).toBeVisible();
    await expect(slides.nth(0)).toBeHidden();
    await expect(slides.nth(2).locator('[data-gallery-hero-direction="previous"]')).toBeFocused();

    await slides.nth(2).locator('[data-gallery-hero-direction="next"]').click();
    await expect(slides.nth(0)).toBeVisible();

    await slides.nth(0).locator('[data-gallery-hero-direction="next"]').focus();
    await page.keyboard.press('Enter');
    await expect(slides.nth(1)).toBeVisible();
    await expect(slides.nth(1).locator('[data-gallery-hero-direction="next"]')).toBeFocused();
});

test('Hero slide changes pause the outgoing video through the shared playback controller', async ({ page }) => {
    await loadHero(page, ['one', 'two'], { media: true });
    const first = page.locator('[data-test-slide="one"]');
    const second = page.locator('[data-test-slide="two"]');
    await expect.poll(() => first.locator('video').evaluate(video => video.paused)).toBe(false);
    await first.getByRole('button', { name: 'Next' }).click();
    await expect.poll(() => first.locator('video').evaluate(video => video.paused)).toBe(true);
    await expect.poll(() => second.locator('video').evaluate(video => video.paused)).toBe(false);
    await expect(second.getByRole('button', { name: 'Next' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect.poll(() => second.locator('video').evaluate(video => video.paused)).toBe(true);
    await expect.poll(() => first.locator('video').evaluate(video => video.paused)).toBe(false);
});
