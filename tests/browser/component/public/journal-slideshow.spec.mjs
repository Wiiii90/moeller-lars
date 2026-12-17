import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

// Run the real journal presentation script in an isolated browser DOM.
// Full page CSS layout is reviewed separately; the caption test below isolates
// the shared script's actual measured-media behavior in a real browser.
const source = readFileSync(new URL('../../../../resources/js/journal-presentation.js', import.meta.url), 'utf8');
const galleryStyles = readFileSync(new URL('../../../../resources/css/journal-presentation.css', import.meta.url), 'utf8');

test('Blog slideshow cycles the real slides and maintains accessible state', async ({ page }) => {
  await page.setContent(`<!doctype html><html><body>
    <section data-journal-slideshow aria-label="Post images">
      <button type="button" data-journal-slide-prev>Previous image</button>
      <span data-journal-slide-status aria-live="polite"></span>
      <button type="button" data-journal-slide-next>Next image</button>
      <div data-journal-slide>First image</div>
      <div data-journal-slide hidden>Second image</div>
      <div data-journal-slide hidden>Third image</div>
    </section>
  </body></html>`);

  await page.addScriptTag({
    content: source.replace(/^export /gm, '') + '\nwindow.initializeJournalPresentation = initializeJournalPresentation;',
  });
  await page.evaluate(() => window.initializeJournalPresentation());

  const slides = page.locator('[data-journal-slide]');
  const status = page.locator('[data-journal-slide-status]');
  const previous = page.getByRole('button', { name: 'Previous image' });
  const next = page.getByRole('button', { name: 'Next image' });

  await expect(status).toHaveText('1 / 3');
  await expect(slides.nth(0)).toBeVisible();
  await expect(slides.nth(1)).toBeHidden();
  await expect(slides.nth(2)).toBeHidden();
  await expect(slides.nth(0)).toHaveAttribute('aria-hidden', 'false');

  await previous.click();
  await expect(status).toHaveText('3 / 3');
  await expect(slides.nth(2)).toBeVisible();
  await expect(slides.nth(0)).toHaveAttribute('aria-hidden', 'true');
  await expect(slides.nth(2)).toHaveAttribute('aria-hidden', 'false');

  await next.click();
  await expect(status).toHaveText('1 / 3');
  await expect(slides.nth(0)).toBeVisible();

  await next.focus();
  await page.keyboard.press('Enter');
  await expect(status).toHaveText('2 / 3');
  await expect(slides.nth(1)).toBeVisible();
  await expect(next).toBeFocused();
});

test('a one-image Blog slideshow remains visible without navigation controls', async ({ page }) => {
  await page.setContent(`<!doctype html><html><body>
    <section data-journal-slideshow aria-label="Single image">
      <div data-journal-slide>Only image</div>
    </section>
  </body></html>`);

  await page.addScriptTag({
    content: source.replace(/^export /gm, '') + '\nwindow.initializeJournalPresentation = initializeJournalPresentation;',
  });
  await page.evaluate(() => window.initializeJournalPresentation());

  await expect(page.locator('[data-journal-slide]')).toBeVisible();
  await expect(page.getByRole('button')).toHaveCount(0);
});

test('failed Exhibition map loading preserves the opener, dialog, location link and explicit retry', async ({ page }) => {
  const applicationErrors = [];
  page.on('pageerror', error => applicationErrors.push(error.message));
  // Exercise the real asynchronous asset loader and controlled tile events.
  // No real provider requests are necessary for the failure-state contract.
  const runtime = `window.L = {
    map() { return {
      attributionControl: { setPrefix() {} }, setView() { return this; },
      invalidateSize() {}, remove() { window.__mapRemoved = true; }
    }; },
    tileLayer() { return {
      on(handlers) { this.handlers = handlers; return this; },
      addTo() {
        queueMicrotask(() => {
          this.handlers.loading();
          if (window.__failTiles) this.handlers.tileerror();
          else this.handlers.tileload();
          this.handlers.load();
        });
        return this;
      }
    }; },
    control: { zoom() { return { addTo() {} }; } },
    circleMarker() { return { addTo() {} }; }
  };`;
  const mapView = readFileSync(new URL('../../../../resources/views/pages/exhibitions/partials/list.blade.php', import.meta.url), 'utf8');
  const assetUrl = (attribute, filename) => {
    const asset = mapView.match(new RegExp(`data-leaflet-${attribute}="{{ asset\\('([^']+)'\\) }}"`))?.[1];
    expect(asset).toBe(`assets/leaflet/${filename}`);
    expect(readFileSync(new URL(`../../../../public/${asset}`, import.meta.url)).length).toBeGreaterThan(0);
    return `https://journal.test/${asset}`;
  };
  const scriptUrl = assetUrl('script', 'leaflet.js');
  const styleUrl = assetUrl('style', 'leaflet.css');
  let failStyles = true;
  let scriptLoads = 0;
  let styleLoads = 0;
  await page.route(scriptUrl, route => {
    scriptLoads++;
    return route.fulfill({ contentType: 'text/javascript', body: runtime });
  });
  await page.route(styleUrl, route => {
    styleLoads++;
    return failStyles ? route.abort() : route.fulfill({ contentType: 'text/css', body: '.leaflet-container {}' });
  });
  await page.setContent(`<!doctype html><html><head><style>
    html { overflow-y:scroll; scrollbar-gutter:stable; }
    html:has(dialog:modal) { overflow:hidden; }
    dialog { position:fixed; inset:0; }
    .spacer { height:1500px; }
  </style></head><body>
    <div class="spacer"></div><article>
      <p>Exhibition editorial description remains visible</p>
      <button type="button" data-exhibition-map-open aria-controls="synthetic-map">View map</button>
      <dialog id="synthetic-map">
        <button type="button" data-exhibition-map-close>Close map</button>
        <div data-exhibition-map-canvas data-latitude="53.5" data-longitude="10.0"
             data-leaflet-script="${scriptUrl}" data-leaflet-style="${styleUrl}">
          <p data-exhibition-map-status role="status">Loading map…</p>
        </div>
        <a href="https://www.openstreetmap.org/">OpenStreetMap</a>
      </dialog>
    </article><div class="spacer"></div></body></html>`);
  await page.evaluate(() => { window.__failTiles = true; });
  await page.addScriptTag({
    content: source.replace(/^export /gm, '') + '\nwindow.disposeGallery = initializeJournalPresentation();',
  });
  const button = page.getByRole('button', { name: 'View map' });
  const dialog = page.locator('#synthetic-map');
  const status = dialog.getByRole('status');
  const scroll = () => page.evaluate(() => window.scrollY);
  await button.evaluate(node => node.scrollIntoView({ block: 'center' }));
  const start = await scroll();
  expect(start).toBeGreaterThan(100);
  expect(scriptLoads).toBe(0);
  expect(styleLoads).toBe(0);

  await button.click();
  await expect(dialog).toBeVisible();
  await expect(status).toContainText('Map unavailable');
  await expect(dialog.getByRole('link', { name: 'OpenStreetMap' })).toBeVisible();
  await expect(dialog.getByRole('button', { name: 'Close map' })).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(dialog).not.toBeVisible();
  await expect(button).toBeFocused();
  expect(await scroll()).toBe(start);
  expect(scriptLoads).toBe(1);
  expect(styleLoads).toBe(1);

  failStyles = false;
  await button.click();
  await expect(status).toContainText('Map unavailable');
  expect(await page.evaluate(() => window.__mapRemoved)).toBe(true);
  expect(scriptLoads).toBe(2);
  expect(styleLoads).toBe(2);
  await dialog.getByRole('button', { name: 'Close map' }).click();
  await expect(button).toBeFocused();
  expect(await scroll()).toBe(start);

  await page.evaluate(() => { window.__failTiles = false; });
  await button.click();
  await expect(dialog).toBeVisible();
  await expect(status).toBeHidden();
  expect(scriptLoads).toBe(2);
  expect(styleLoads).toBe(2);
  await dialog.getByRole('button', { name: 'Close map' }).click();
  await expect(button).toBeFocused();
  expect(await scroll()).toBe(start);
  await expect(page.getByText('Exhibition editorial description remains visible')).toBeVisible();
  expect(applicationErrors).toEqual([]);
  await page.evaluate(() => window.disposeGallery());
});


for (const mode of ['slideshow', 'carousel']) {
  test(mode + ' tracks the active painted media width across navigation and resizing and disposes its measurements', async ({ page }) => {
    await page.setViewportSize({ width: 900, height: 700 });
    const image = (w, h) => 'data:image/svg+xml,' + encodeURIComponent(
      '<svg xmlns="http://www.w3.org/2000/svg" width="' + w + '" height="' + h + '"><rect width="100%" height="100%" fill="gray"/></svg>'
    );
    await page.setContent(`<!doctype html><html><head><style>
      .journal-entry-media > img { display:block; width:min(60vw,260px); height:min(35vw,120px); object-fit:contain; }
      figcaption { width:var(--journal-caption-width,100%); }
    </style></head><body>
      <section data-journal-${mode} aria-label="Test gallery">
        <button data-journal-slide-prev>Previous image</button>
        <span data-journal-slide-status></span>
        <button data-journal-slide-next>Next image</button>
        <div data-journal-slide><figure class="journal-entry-media">
          <img src="${image(320,160)}" alt="Landscape" width="320" height="160"><figcaption>Long landscape credit</figcaption>
        </figure></div>
        <div data-journal-slide hidden><figure class="journal-entry-media">
          <img src="${image(80,160)}" alt="Portrait" width="80" height="160"><figcaption>Long portrait credit</figcaption>
        </figure></div>
      </section>
    </body></html>`);
    await page.addScriptTag({
      content: source.replace(/^export /gm, '') + '\nwindow.disposeGallery = initializeJournalPresentation();',
    });
    const active = page.locator('[data-journal-slide][aria-hidden="false"]');
    const captionDifference = () => active.evaluate(slide => {
      const media = slide.querySelector('img');
      const caption = slide.querySelector('figcaption');
      if (!media.complete || !media.naturalWidth) return 10000;
      const rect = media.getBoundingClientRect();
      const painted = Math.min(rect.width, rect.height * media.naturalWidth / media.naturalHeight);
      return Math.abs(caption.getBoundingClientRect().width - painted);
    });
    await expect.poll(captionDifference).toBeLessThan(1);
    await page.getByRole('button', { name: 'Next image' }).click();
    await expect(active.getByAltText('Portrait')).toBeVisible();
    await expect.poll(captionDifference).toBeLessThan(1);
    await page.setViewportSize({ width: 240, height: 700 });
    await expect.poll(captionDifference).toBeLessThan(1);
    await page.evaluate(() => window.disposeGallery());
    expect(await page.locator('figcaption').evaluateAll(nodes =>
      nodes.every(node => !node.style.getPropertyValue('--journal-caption-width'))
    )).toBe(true);
    await page.getByRole('button', { name: 'Previous image' }).click();
    await expect(active.getByAltText('Portrait')).toBeVisible();
  });
}

test('authored Carousel uses one, three or five real slots according to its lane and retains the current media', async ({ page }) => {
  await page.setViewportSize({ width: 1200, height: 800 });
  const image = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="640" height="480"><rect width="100%" height="100%" fill="gray"/></svg>');
  await page.setContent(`<!doctype html><html><head><style>${galleryStyles}
    #lane { container-type:inline-size; width:800px; }
  </style></head><body>
    <div id="lane">
      <section class="journal-entry-gallery journal-entry-gallery--carousel" data-journal-carousel aria-label="Exhibition media">
        <nav class="journal-entry-gallery__controls">
          <button type="button" data-journal-slide-prev>Previous media</button>
          <span data-journal-slide-status></span>
          <button type="button" data-journal-slide-next>Next media</button>
        </nav>
        ${Array.from({ length: 6 }, (_, index) => `<div class="journal-entry-gallery__item" data-journal-slide${index ? ' hidden' : ''}><figure class="journal-entry-media"><img src="${image}" alt="Image ${index + 1}" width="640" height="480" tabindex="0"></figure></div>`).join('')}
      </section>
    </div></body></html>`);
  await page.addScriptTag({
    content: source.replace(/^export /gm, '') + '\nwindow.disposeGallery = initializeJournalPresentation();',
  });
  const root = page.locator('[data-journal-carousel]');
  const visible = root.locator('[data-journal-slide]:visible');
  const current = root.locator('[data-journal-slide][data-journal-slide-position="active"]');
  const status = root.locator('[data-journal-slide-status]');
  const next = root.getByRole('button', { name: 'Next media' });
  const resizeLane = width => page.locator('#lane').evaluate((node, value) => node.style.width = value + 'px', width);
  await expect(visible).toHaveCount(5);
  await next.click();
  await expect(status).toHaveText('2 / 6');
  await resizeLane(650);
  await expect(visible).toHaveCount(3);
  await expect(status).toHaveText('2 / 6');
  await resizeLane(330);
  await expect(visible).toHaveCount(1);
  await expect(root).toHaveClass(/journal-entry-gallery--slideshow/);
  await expect(current.getByAltText('Image 2')).toBeVisible();
  expect((await current.boundingBox()).width).toBeGreaterThan(320);
  const controlBounds = await next.boundingBox();
  expect(controlBounds.y + controlBounds.height).toBeLessThanOrEqual((await current.boundingBox()).y + 1);
  // All six images are landscape (4:3). Neither this narrow gallery
  // nor a 210px Exhibition text lane needs a viewport-height stage.
  const stageHeight = () => current.evaluate(node => node.getBoundingClientRect().height);
  const fittedHeight = width => Math.ceil(width * 480 / 640);
  await expect.poll(stageHeight).toBe(fittedHeight(330));
  await resizeLane(210);
  await expect.poll(stageHeight).toBe(fittedHeight(210));
  expect(await current.evaluate(node => {
    const slot = node.getBoundingClientRect();
    const media = node.querySelector('img').getBoundingClientRect();
    return Math.max(media.top - slot.top, slot.bottom - media.bottom);
  })).toBeLessThan(1);
  await resizeLane(330);
  await expect.poll(stageHeight).toBe(fittedHeight(330));
  await expect(next).toBeFocused();
  await next.press('ArrowRight');
  await expect(status).toHaveText('3 / 6');

  // Exercise the touch pointer handler without emulating a native video gesture.
  // A swipe must not bubble a synthetic image click into the Viewer.
  await page.evaluate(() => {
    window.viewerClicks = 0;
    document.addEventListener('click', event => {
      if (event.target.matches('[data-journal-slide] img')) window.viewerClicks++;
    });
    const target = document.querySelector('[data-journal-slide-position="active"] img');
    const pointer = { pointerId: 1, pointerType: 'touch', isPrimary: true, bubbles: true };
    target.dispatchEvent(new PointerEvent('pointerdown', { ...pointer, clientX: 240, clientY: 140 }));
    target.dispatchEvent(new PointerEvent('pointerup', { ...pointer, clientX: 130, clientY: 145 }));
    document.querySelector('[data-journal-slide-position="active"] img').dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 1, cancelable: true }));
  });
  await expect(status).toHaveText('4 / 6');
  await expect.poll(stageHeight).toBe(fittedHeight(330));
  expect(await page.evaluate(() => window.viewerClicks)).toBe(0);
  await resizeLane(800);
  await expect(visible).toHaveCount(5);
  await expect(current.getByAltText('Image 4')).toBeVisible();
  await expect(status).toHaveText('4 / 6');
  expect(await root.evaluate(node => node.style.getPropertyValue('--journal-slideshow-fit-height'))).toBe('');
  await page.evaluate(() => window.disposeGallery());
});

test('slideshow reserves the tallest fitting media in a mixed set, independent of the selected image', async ({ page }) => {
  await page.setViewportSize({ width: 446, height: 846 });
  const image = (width, height) => 'data:image/svg+xml,' + encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}"><rect width="100%" height="100%" fill="gray"/></svg>`
  );
  await page.setContent(`<!doctype html><html><head><style>${galleryStyles}
    #lane { container-type:inline-size; width:210px; }
  </style></head><body>
    <details><summary>Exhibition</summary><div id="lane">
      <section class="journal-entry-gallery journal-entry-gallery--slideshow" data-journal-slideshow>
        <nav class="journal-entry-gallery__controls">
          <button type="button" data-journal-slide-prev>Previous media</button>
          <span data-journal-slide-status></span>
          <button type="button" data-journal-slide-next>Next media</button>
        </nav>
        ${[[640, 480], [400, 600], [80, 120]].map(([width, height], index) =>
          `<div class="journal-entry-gallery__item" data-journal-slide${index ? ' hidden' : ''}><figure class="journal-entry-media"><img src="${image(width, height)}" width="${width}" height="${height}" alt="Image ${index + 1}"></figure></div>`).join('')}
      </section>
      <p id="after-gallery">Following text</p>
    </div></details>
  </body></html>`);
  await page.addScriptTag({
    content: source.replace(/^export /gm, '') + '\nwindow.disposeGallery = initializeJournalPresentation();',
  });
  await page.getByText('Exhibition', { exact: true }).click();
  const root = page.locator('[data-journal-slideshow]');
  const active = root.locator('[data-journal-slide-position="active"]');
  const stageHeight = () => active.evaluate(node => node.getBoundingClientRect().height);
  await expect.poll(stageHeight).toBe(315);
  const following = page.locator('#after-gallery');
  const followingTop = (await following.boundingBox()).y;
  const next = root.getByRole('button', { name: 'Next media' });
  await next.click();
  await expect(active.getByAltText('Image 2')).toBeVisible();
  expect(await stageHeight()).toBe(315);
  expect((await following.boundingBox()).y).toBe(followingTop);
  await next.click();
  await expect(active.getByAltText('Image 3')).toBeVisible();
  expect(await stageHeight()).toBe(315);
  expect((await following.boundingBox()).y).toBe(followingTop);
  await page.evaluate(() => window.disposeGallery());
  expect(await root.evaluate(node => node.style.getPropertyValue('--journal-slideshow-fit-height'))).toBe('');
});


test('shallow Journal stage fits below header, reserves adjacent caption room and preserves the selected slide', async ({ page }) => {
    await page.setViewportSize({ width: 844, height: 390 });
    const image = (w, h) => 'data:image/svg+xml,' + encodeURIComponent(
        `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}"><rect width="100%" height="100%" fill="gray"/></svg>`
    );
    await page.setContent(`<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>${galleryStyles}
      body { margin: 0; } .site-header { height: 48px; } #lane { container-type:inline-size; width:min(100%, 700px); }
      </style></head><body><header class="site-header"></header><div id="lane">
      <section class="journal-entry-gallery journal-entry-gallery--slideshow" data-journal-slideshow>
      <nav class="journal-entry-gallery__controls"><button data-journal-slide-prev>Previous</button><span data-journal-slide-status></span><button data-journal-slide-next>Next</button></nav>
      ${[600, 800].map((w, index) => `<div class="journal-entry-gallery__item" data-journal-slide${index ? ' hidden' : ''}><figure class="journal-entry-media"><img src="${image(w, 1200)}" width="${w}" height="1200"><figcaption>Authored credit and caption</figcaption></figure></div>`).join('')}
      </section></div></body></html>`);
    await page.addScriptTag({ content: source.replace(/^export /gm, '') + '\nwindow.disposeGallery = initializeJournalPresentation();' });
    const gallery = page.locator('[data-journal-slideshow]');
    const active = gallery.locator('[data-journal-slide-position="active"] .journal-entry-media');
    await expect(active).toHaveAttribute('data-caption-side', '');
    const size = await gallery.boundingBox();
    expect(size.height + 48).toBeLessThanOrEqual(390);
    const media = await active.locator('img').boundingBox();
    const caption = await active.locator('figcaption').boundingBox();
    expect(caption.x).toBeGreaterThan(media.x + media.width);
    expect(Math.abs(caption.y + caption.height - media.y - media.height)).toBeLessThanOrEqual(1);
    await gallery.getByRole('button', { name: 'Next' }).click();
    await expect(gallery.locator('[data-journal-slide-status]')).toHaveText('2 / 2');
    expect((await gallery.boundingBox()).height).toBeCloseTo(size.height, 0);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(active).not.toHaveAttribute('data-caption-side', '');
    await expect(gallery.locator('[data-journal-slide-status]')).toHaveText('2 / 2');
    await page.setViewportSize({ width: 844, height: 390 });
    await expect(active).toHaveAttribute('data-caption-side', '');
    await page.evaluate(() => window.disposeGallery());
    await expect(active).not.toHaveAttribute('data-caption-side', '');
});

test('Journal Grid and Blog Mosaic fit an unusually narrow embedded lane', async ({ page }) => {
    await page.setContent(`<!doctype html><style>${galleryStyles}
        #lane { width:160px; container-type:inline-size; } .journal-entry-gallery { display:grid; }
        </style><div class="blog-post" id="lane">
        <div class="journal-entry-gallery journal-entry-gallery--grid"><div>One</div><div>Two</div></div>
        <div class="journal-entry-gallery journal-entry-gallery--mosaic"><div class="journal-entry-gallery__column">One</div><div class="journal-entry-gallery__column">Two</div></div>
        </div>`);
    for (const gallery of await page.locator('.journal-entry-gallery').all()) {
        expect(await gallery.evaluate(node => getComputedStyle(node).gridTemplateColumns.split(' ').length)).toBe(1);
        expect(await gallery.evaluate(node => node.scrollWidth <= node.clientWidth + 1)).toBe(true);
    }
});
