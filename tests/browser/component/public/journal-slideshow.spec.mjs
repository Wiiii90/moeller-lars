import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

// Run the real journal presentation script in an isolated browser DOM.
// Full page CSS layout is reviewed separately; the caption test below isolates
// the shared script's actual measured-media behavior in a real browser.
const source = readFileSync(new URL('../../../../resources/js/journal-presentation.js', import.meta.url), 'utf8');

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

test('unavailable optional Exhibition tiles remove only their map controls without an application error', async ({ page }) => {
  const applicationErrors = [];
  page.on('pageerror', error => applicationErrors.push(error.message));
  await page.setContent('<!doctype html><html><body>'
    + '<article data-synthetic-exhibition>'
    + '<p>Exhibition editorial description remains visible</p>'
    + '<button type="button" data-exhibition-map-open aria-controls="synthetic-map">View map</button>'
    + '<dialog id="synthetic-map">'
    + '<button type="button" data-exhibition-map-close>Close map</button>'
    + '<p data-exhibition-map-status hidden></p>'
    + '<div data-exhibition-map-canvas data-latitude="53.5" data-longitude="10.0"></div>'
    + '</dialog><a href="https://www.openstreetmap.org/">OpenStreetMap</a>'
    + '</article></body></html>');
  await page.evaluate(() => {
    // Emulate real map tile events without external provider/network flakiness.
    window.L = {
      map() {
        return {
          attributionControl: { setPrefix() {} },
          setView() { return this; },
          invalidateSize() {},
          remove() { window.__mapRemoved = true; },
        };
      },
      tileLayer() {
        return {
          on(handlers) { this.handlers = handlers; return this; },
          addTo() {
            queueMicrotask(() => {
              this.handlers.loading();
              this.handlers.tileerror();
              this.handlers.load();
            });
            return this;
          },
        };
      },
      control: { zoom() { return { addTo() {} }; } },
      circleMarker() { return { addTo() {} }; },
    };
  });
  await page.addScriptTag({
    content: source.replace(/^export /gm, '') + '\nwindow.initializeJournalPresentation = initializeJournalPresentation;',
  });
  await page.evaluate(() => window.initializeJournalPresentation());

  await page.getByRole('button', { name: 'View map' }).click();
  await expect(page.locator('[data-exhibition-map-open]')).toHaveCount(0);
  await expect(page.locator('#synthetic-map')).toHaveCount(0);
  await expect(page.getByText('Exhibition editorial description remains visible')).toBeVisible();
  await expect(page.getByRole('link', { name: 'OpenStreetMap' })).toBeVisible();
  expect(await page.evaluate(() => window.__mapRemoved)).toBe(true);
  expect(applicationErrors).toEqual([]);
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
