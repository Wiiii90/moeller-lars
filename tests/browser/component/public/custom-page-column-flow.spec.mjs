import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

const source = path => readFileSync(new URL('../../../../resources/'+path, import.meta.url), 'utf8');
const css = ['surface-tokens', 'app', 'public-content', 'public-presentation', 'custom-pages', 'journal-presentation']
    .map(name => source('css/'+name+'.css')).join('\n');

const exhibitions = count => '<section data-layout-flow="stream" class="custom-page__component custom-page__embedded custom-page__embedded--exhibitions"><section class="exhibitions-page" data-layout-flow="stream">'+
    Array.from({ length: count }, (_, index) => '<article class="exhibition-entry" data-layout-flow="unit"><details class="exhibition-entry__disclosure"><summary class="exhibition-entry__summary"><span class="exhibition-entry__schedule">2026</span><span class="exhibition-entry__heading"><span class="exhibition-entry__title">Exhibition '+index+'</span></span></summary><div class="exhibition-entry__body">Details</div></details></article>').join('<div class="exhibition-entry-boundary" data-layout-flow="unit" aria-hidden="true"></div>')+'</section></section>';
const gallery = count => '<section data-layout-flow="stream" class="custom-page__component custom-page__embedded custom-page__embedded--gallery"><div class="artwork-list" data-layout-flow="stream">'+
    Array.from({ length: count }, (_, index) => '<article class="artwork-card artwork-card--gallery-index" data-layout-flow="unit"><div class="artwork-card__composition">Artwork '+index+'</div></article>').join('')+'</div></section>';
const photo = height => '<div data-layout-flow="unit"><figure class="custom-page__media"><div class="photo" style="height:'+height+'px"></div></figure></div>';
const text = '<section class="custom-page__component" data-layout-flow="stream"><div class="custom-page__copy" data-layout-flow="stream"><div class="rich-text"><p>'+('A paragraph of authored text with enough words to exercise the continuous native line wrapping. ').repeat(35)+'</p></div></div></section>';

async function load(page, areas, mode = 'columns', widths = null) {
    await page.evaluate(() => window.disposeFlow?.());
    await page.setViewportSize({ width: 1200, height: 900 });
    const tracks = widths ?? areas.map(() => 1);
    await page.setContent('<style>'+css+
        '.fixture { width: min(100%, 900px); margin: 0 auto; }'+
        '.fixture .exhibition-entry, .fixture .artwork-card { min-height: 90px; }'+
        '.fixture .photo { background: gray; }'+
        '.fixture .exhibition-entry__body { min-height: 160px; }'+
        '</style><main class="fixture custom-page">'+
        '<section class="custom-page__layout custom-page__layout--mode-'+mode+' custom-page__layout--columns-'+areas.length+' custom-page__layout--gap-medium" style="--custom-page-layout-tracks: '+tracks.map(n => 'minmax(0,'+n+'fr)').join(' ')+'">'+
        areas.map((body, index) => '<div class="custom-page__layout-area" data-layout-area="'+index+'"><div class="custom-page custom-page--embedded">'+body+'</div></div>').join('')+
        '</section></main>');
    await page.addScriptTag({ content: '(() => {\n'+source('js/public-column-flow.js').replace('export function ', 'function ')+'\nwindow.disposeFlow = initializeIndependentColumns();\n})();' });
    if (mode === 'columns' && areas.length > 1) await expect(page.locator('.custom-page__layout')).toHaveAttribute('data-flow-active', '');
}

const box = async locator => {
    const rect = await locator.boundingBox();
    if (!rect) throw new Error('Expected visible box');
    return rect;
};

for (const [kind, render, selector] of [['exhibitions', exhibitions, '.exhibition-entry'], ['gallery', gallery, '.artwork-card']]) {
    for (const direction of ['left', 'right']) {
        test(kind+' reclaims adjacent width in '+direction+' direction', async ({ page }) => {
            const body = render(10);
            await load(page, direction === 'left' ? [body, photo(280)] : [photo(280), body], 'columns', [60, 40]);
            const layout = await box(page.locator('.custom-page__layout'));
            const aside = await box(page.locator('.photo'));
            const entries = page.locator(selector);
            const first = await box(entries.first());
            const last = await box(entries.last());

            expect(first.y).toBeLessThan(aside.y + aside.height);
            if (direction === 'left') expect(first.x + first.width).toBeLessThanOrEqual(aside.x + 1);
            else expect(first.x).toBeGreaterThanOrEqual(aside.x + aside.width - 1);
            expect(last.y).toBeGreaterThan(aside.y + aside.height);
            expect(last.width).toBeCloseTo(layout.width, 0);
            expect(await page.locator('[data-layout-area]').evaluateAll(nodes => nodes.map(node => node.dataset.layoutArea))).toEqual(['0','1']);
        });
    }
}

for (const count of [3, 4]) {
    test(count+' areas reclaim finished contiguous tracks without overlapping entries', async ({ page }) => {
        await load(page, count === 3 ? [exhibitions(7), photo(100), exhibitions(12)] : [exhibitions(12), exhibitions(5), photo(100), exhibitions(8)]);
        const layout = await box(page.locator('.custom-page__layout'));
        const areas = page.locator('[data-layout-area]');
        const medium = areas.nth(count === 3 ? 0 : 1).locator('.exhibition-entry');
        const longest = areas.nth(count === 3 ? 2 : 0).locator('.exhibition-entry');
        expect((await box(medium.last())).width).toBeGreaterThan((await box(medium.first())).width + 20);
        expect((await box(longest.last())).width).toBeCloseTo(layout.width, 0);
        const entries = await page.locator('.exhibition-entry, .photo').evaluateAll(nodes => nodes.map(node => {
            const rect = node.getBoundingClientRect();
            return { area: node.closest('[data-layout-area]').dataset.layoutArea, left: rect.left, right: rect.right, top: rect.top, bottom: rect.bottom };
        }));
        for (const first of entries) for (const second of entries) {
            if (first.area === second.area) continue;
            const overlap = Math.min(first.right, second.right) - Math.max(first.left, second.left) > 1 &&
                Math.min(first.bottom, second.bottom) - Math.max(first.top, second.top) > 1;
            expect(overlap).toBe(false);
        }
    });
}

test('Exhibition expands at its original position beside a tall neighbouring area', async ({ page }) => {
    await load(page, [exhibitions(3), photo(950)]);
    const entry = page.locator('.exhibition-entry').first();
    const before = await box(entry);
    await entry.locator('summary').click();
    await expect(entry.locator('details')).toHaveAttribute('open', '');
    await expect.poll(async () => (await box(entry)).height).toBeGreaterThan(before.height);
    const opened = await box(entry);
    const aside = await box(page.locator('.photo'));
    expect(opened.y).toBeCloseTo(before.y, 0);
    expect(opened.x + opened.width).toBeLessThanOrEqual(aside.x + 1);
    await entry.locator('summary').click();
    await expect(entry.locator('details')).not.toHaveAttribute('open', '');
    expect((await box(entry)).y).toBeCloseTo(before.y, 0);
});

test('opening and closing an Exhibition below the fold keeps it in view', async ({ page }) => {
    await load(page, [photo(340), exhibitions(36)], 'columns', [40, 60]);
    const entry = page.locator('.exhibition-entry').nth(24);
    const title = entry.locator('.exhibition-entry__title');
    const disclosure = entry.locator('details');
    await title.evaluate(node => window.scrollTo(0, node.getBoundingClientRect().top + window.scrollY - 240));
    const start = await page.evaluate(() => window.scrollY);
    expect(start).toBeGreaterThan(900);

    for (const open of [true, false]) {
        await title.click();
        await expect.poll(() => disclosure.evaluate(node => node.open)).toBe(open);
        // Let the column layout's scheduled measurement run before sampling.
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        expect(Math.abs(await page.evaluate(() => window.scrollY) - start)).toBeLessThan(3);
        expect((await box(title)).y).toBeGreaterThan(200);
        expect((await box(title)).y).toBeLessThan(280);
    }
});

test('plain text wraps line by line beside the exclusion and beneath it', async ({ page }) => {
    await load(page, [text, photo(150)]);
    const aside = await box(page.locator('.photo'));
    const layout = await box(page.locator('.custom-page__layout'));
    const lines = await page.locator('.rich-text p').evaluate(paragraph => {
        const range = document.createRange();
        range.selectNodeContents(paragraph);
        return [...range.getClientRects()].map(rect => ({ top: rect.top, right: rect.right }));
    });
    expect(lines[0].right).toBeLessThanOrEqual(aside.x + 1);
    expect(lines.some(line => line.top > aside.y + aside.height && line.right > layout.x + layout.width * .8)).toBe(true);
});

test('aligned rows keep their grid and compact columns retain source order', async ({ page }) => {
    await load(page, [exhibitions(10), photo(280)], 'rows');
    const entries = page.locator('.exhibition-entry');
    expect((await box(entries.last())).width).toBeCloseTo((await box(entries.first())).width, 0);
    await load(page, [exhibitions(10), photo(280)]);
    await page.setViewportSize({ width: 380, height: 800 });
    await expect(page.locator('.custom-page__layout')).not.toHaveAttribute('data-flow-active', '');
    const layout = await box(page.locator('.custom-page__layout'));
    expect((await box(entries.first())).width).toBeCloseTo(layout.width, 0);
    expect((await box(page.locator('.photo'))).y).toBeGreaterThan((await box(entries.last())).y);
});

test('a changing neighbouring height releases new space without a page reload', async ({ page }) => {
    await load(page, [exhibitions(10), photo(900)]);
    const third = page.locator('.exhibition-entry').nth(3);
    const narrow = (await box(third)).width;
    await page.locator('.photo').evaluate(node => { node.style.height = '100px'; });
    await expect.poll(async () => (await box(third)).width).toBeGreaterThan(narrow + 20);
});


test('four authored columns fold according to available width and selected gaps', async ({ page }) => {
    await load(page, [photo(100), photo(100), photo(100), photo(100)], 'rows');
    const layout = page.locator('.custom-page__layout');
    const tracks = () => layout.evaluate(node => getComputedStyle(node).gridTemplateColumns.split(' ').length);
    await expect.poll(tracks).toBe(4);
    await page.setViewportSize({ width: 810, height: 390 });
    await expect.poll(tracks).toBe(2);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect.poll(tracks).toBe(1);
    await page.setViewportSize({ width: 1200, height: 900 });
    await expect.poll(tracks).toBe(4);
    expect(await layout.locator('[data-layout-area]').count()).toBe(4);
});

test('Exhibition feature releases its cover width before the following gallery', async ({ page }) => {
    await page.setViewportSize({ width: 844, height: 390 });
    await page.setContent(`<!doctype html><style>${css}
        .fixture { width:min(100%, 720px); margin:auto; }
        .fixture .exhibition-entry__cover { height:100px; background:gray; }
        </style><main class="fixture custom-page"><section class="exhibitions-page">
        <article class="exhibition-entry exhibition-entry--with-cover"><details open class="exhibition-entry__disclosure">
        <summary class="exhibition-entry__summary"><span class="exhibition-entry__title">Title</span></summary>
        <div class="exhibition-entry__body"><div class="exhibition-entry__feature exhibition-entry__feature--with-cover">
        <figure class="journal-entry-media exhibition-entry__cover"></figure><div class="exhibition-entry__content">
        <div class="exhibition-entry__description"><p>${'Exhibition description. '.repeat(60)}</p></div></div></div>
        <div class="exhibition-entry__gallery-lane"><div class="journal-entry-gallery journal-entry-gallery--grid">Gallery</div></div>
        </div></details></article></section></main>`);
    const geometry = () => page.locator('.exhibition-entry__body').evaluate(body => {
        const cover = body.querySelector('.exhibition-entry__cover').getBoundingClientRect();
        const gallery = body.querySelector('.exhibition-entry__gallery-lane').getBoundingClientRect();
        const feature = body.querySelector('.exhibition-entry__feature').getBoundingClientRect();
        return { width: gallery.width, featureWidth: feature.width, left: gallery.left, featureLeft: feature.left, top: gallery.top, coverBottom: cover.bottom };
    });
    const wide = await geometry();
    expect(wide.width).toBeCloseTo(wide.featureWidth, 0);
    expect(wide.left).toBeCloseTo(wide.featureLeft, 0);
    expect(wide.top).toBeGreaterThanOrEqual(wide.coverBottom - 1);
    const font = () => page.locator('.exhibition-entry__title').evaluate(node => getComputedStyle(node).fontSize);
    const before = await font();
    await page.setViewportSize({ width: 390, height: 844 });
    expect(await font()).toBe(before);
    const narrow = await geometry();
    expect(narrow.width).toBeCloseTo(narrow.featureWidth, 0);
});


test('Exhibition boundaries reclaim the width at their own vertical position', async ({ page }) => {
    await load(page, [exhibitions(10), photo(180)]);
    const entries = page.locator('.exhibition-entry');
    const boundaries = page.locator('.exhibition-entry-boundary');
    const layout = page.locator('.custom-page__layout');
    const first = entries.first();
    const boundary = boundaries.first();
    const aside = page.locator('.photo');
    const stroke = locator => locator.evaluate(node => getComputedStyle(node).borderBlockStartWidth);

    await expect(boundaries).toHaveCount(9);
    expect(await stroke(boundary)).toBe('0px');
    await first.locator('details').evaluate(node => { node.open = true; });
    await expect.poll(() => stroke(boundary)).toBe('1px');
    const fullWidth = (await box(layout)).width;
    await expect.poll(async () => (await box(boundary)).width).toBeCloseTo(fullWidth, 0);
    const opened = await box(first);
    const image = await box(aside);
    const rule = await box(boundary);
    expect(opened.x + opened.width).toBeLessThanOrEqual(image.x + 1);
    expect(rule.y).toBeGreaterThan(image.y + image.height);
    expect(rule.y).toBeGreaterThanOrEqual(opened.y + opened.height - 1);
    expect(await first.locator('details').evaluate(node => getComputedStyle(node).borderBottomWidth)).toBe('0px');

    await entries.nth(1).locator('details').evaluate(node => { node.open = true; });
    expect(await stroke(boundary)).toBe('1px');
    expect(await stroke(boundaries.nth(1))).toBe('1px');
    await first.locator('details').evaluate(node => { node.open = false; });
    expect(await stroke(boundary)).toBe('1px');
    await entries.nth(1).locator('details').evaluate(node => { node.open = false; });
    expect(await stroke(boundary)).toBe('0px');
    expect(await stroke(boundaries.nth(1))).toBe('0px');
});

test('Exhibition boundaries remain narrow while the neighbouring area is occupied', async ({ page }) => {
    await load(page, [exhibitions(12), photo(650)]);
    const first = page.locator('.exhibition-entry').first();
    const boundary = page.locator('.exhibition-entry-boundary').first();
    await first.locator('details').evaluate(node => { node.open = true; });
    const image = await box(page.locator('.photo'));
    const rule = await box(boundary);
    expect(rule.y).toBeLessThan(image.y + image.height);
    expect(rule.x + rule.width).toBeLessThanOrEqual(image.x + 1);
    expect(await boundary.evaluate(node => getComputedStyle(node).borderBlockStartWidth)).toBe('1px');
});


test('Exhibition gallery keeps the Venue axis after the outer column is reclaimed', async ({ page }) => {
    const entry = '<article class="exhibition-entry exhibition-entry--with-cover" data-layout-flow="unit">'+
        '<details class="exhibition-entry__disclosure" open><summary class="exhibition-entry__summary">Art Empire</summary>'+
        '<div class="exhibition-entry__body"><div class="exhibition-entry__feature exhibition-entry__feature--with-cover">'+
        '<figure class="exhibition-entry__cover" style="height:120px"></figure>'+
        '<div class="exhibition-entry__content"><div class="exhibition-entry__info">'+
        '<dl class="exhibition-entry__facts"><div class="exhibition-entry__fact"><dt>Venue</dt><dd>Hamburg</dd></div></dl>'+
        '</div></div></div><div class="exhibition-entry__gallery-lane">'+
        '<div class="journal-entry-gallery journal-entry-gallery--grid"><div class="journal-entry-gallery__item" style="height:100px"></div></div>'+
        '</div></div></details></article>';
    const earlier = exhibitions(10);
    const sequence = earlier.replace('</section></section>', '<div class="exhibition-entry-boundary" data-layout-flow="unit" aria-hidden="true"></div>'+entry+'</section></section>');
    await load(page, [sequence, photo(180)]);
    const exhibit = page.locator('.exhibition-entry--with-cover');
    const venue = exhibit.locator('dt');
    const lane = exhibit.locator('.exhibition-entry__gallery-lane');
    const body = exhibit.locator('.exhibition-entry__body');
    await expect.poll(async () => Math.abs((await box(lane)).x - (await box(venue)).x)).toBeLessThan(1);
    expect((await box(lane)).x).toBeGreaterThan((await box(body)).x + 50);
    expect((await box(lane)).y).toBeGreaterThanOrEqual((await box(exhibit.locator('.exhibition-entry__cover'))).y + 120);
    const rightEdge = await body.evaluate(node => node.getBoundingClientRect().right - parseFloat(getComputedStyle(node).paddingRight));
    expect((await box(lane)).x + (await box(lane)).width).toBeCloseTo(rightEdge, 0);

    await page.setViewportSize({ width: 360, height: 800 });
    await expect.poll(async () => Math.abs((await box(lane)).x - (await box(venue)).x)).toBeLessThan(1);
    expect(await lane.evaluate(node => getComputedStyle(node).marginInlineStart)).toBe('0px');
});

for (const photoOnLeft of [false, true]) {
    test('open Exhibition gallery reclaims released space on the '+(photoOnLeft ? 'left' : 'right'), async ({ page }) => {
        const entries = exhibitions(10).replace('>Details</div>',
            '><div class="exhibition-entry__feature" style="height:260px"></div>'+
            '<div class="exhibition-entry__gallery-lane"><div class="journal-entry-gallery journal-entry-gallery--grid" style="height:100px"></div></div></div>');
        await load(page, photoOnLeft ? [photo(230), entries] : [entries, photo(230)]);
        const entry = page.locator('.exhibition-entry').first();
        const lane = entry.locator('.exhibition-entry__gallery-lane');
        const image = page.locator('.photo');
        const layout = page.locator('.custom-page__layout');
        await entry.locator('.exhibition-entry__title').click();

        const edges = () => Promise.all([box(entry), box(lane), box(image), box(layout)]).then(([entry, lane, photo, grid]) => {
            const inset = Math.min(lane.x - entry.x, entry.x + entry.width - lane.x - lane.width);
            return {
                titleIsNarrow: photoOnLeft ? entry.x >= photo.x + photo.width - 1 : entry.x + entry.width <= photo.x + 1,
                summaryStillBesidePhoto: entry.y < photo.y + photo.height,
                laneBelowPhoto: lane.y > photo.y + photo.height,
                left: lane.x - grid.x,
                right: grid.x + grid.width - lane.x - lane.width,
                inset,
            };
        });
        await expect.poll(async () => { const { left, right } = await edges(); return Math.max(left, right); }).toBeLessThan(20);
        const reclaimed = await edges();
        expect(reclaimed).toMatchObject({ titleIsNarrow: true, summaryStillBesidePhoto: true, laneBelowPhoto: true });
        expect(reclaimed.right).toBeCloseTo(reclaimed.left, 0);
        expect(reclaimed.left).toBeGreaterThan(0);

        await image.evaluate(node => { node.style.height = '650px'; });
        await expect.poll(async () => { const { left, right } = await edges(); return photoOnLeft ? left : right; }).toBeGreaterThan(300);
        const narrow = await edges();
        expect(narrow.laneBelowPhoto).toBe(false);
        expect(narrow.inset).toBeGreaterThan(0);
    });
}
