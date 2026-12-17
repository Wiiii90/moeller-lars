import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const source = readFileSync(new URL('../../../../resources/js/admin-stage-popover.js', import.meta.url), 'utf8');

async function loadStage(page) {
    await page.route('http://stage-popover.test/**', route => {
        if (route.request().url().endsWith('/stage.js')) {
            return route.fulfill({ contentType: 'application/javascript', body: source });
        }
        return route.fulfill({ contentType: 'text/html', body: `
            <!doctype html>
            <style>
                body { height: 900px; margin: 0 }
                .admin-visual-stage__field-scroll { height: 220px; width: 250px; margin-top: 40px;
                    overflow: auto; mask-image: linear-gradient(black 95%, transparent); }
                .spacer { height: 175px }
                .tail { height: 330px }
                #palette { position: fixed; inset: auto; margin: 0; box-sizing: border-box;
                    width: 200px; height: 190px; overflow: auto; }
            </style>
            <div class="admin-visual-stage__field-scroll">
                <div class="spacer"></div>
                <div class="admin-color-control">
                    <input id="hex" value="#606958" aria-expanded="false">
                    <div id="palette" popover="manual"><button type="button">Palette</button></div>
                </div>
                <div class="tail"></div>
            </div>
            <script type="module">
                import { installColorPanel } from '/stage.js';
                const field = document.querySelector('#hex');
                const palette = document.querySelector('#palette');
                installColorPanel(palette);
                field.onfocus = () => palette.open(field);
                field.setAttribute('data-ready', '');
            </script>` });
    });
    await page.goto('http://stage-popover.test/');
    const field = page.locator('#hex');
    await expect(field).toHaveAttribute('data-ready', '');
    return { field, palette: page.locator('#palette'), stage: page.locator('.admin-visual-stage__field-scroll') };
}

test('color palette paint and hit target escape the masked Stage without resizing it', async ({ page }) => {
    await page.setViewportSize({ width: 800, height: 600 });
    const { field, palette, stage } = await loadStage(page);
    const before = await stage.evaluate(el => [el.clientHeight, el.scrollHeight]);
    await field.focus();
    await expect(field).toHaveAttribute('aria-expanded', 'true');
    await expect(palette).toBeVisible();
    const [anchor, overlay, scrollport] = await Promise.all([field, palette, stage].map(el => el.boundingBox()));
    expect(overlay.y).toBeGreaterThanOrEqual(anchor.y + anchor.height + 8);
    expect(overlay.y + overlay.height).toBeGreaterThan(scrollport.y + scrollport.height);
    expect(await palette.evaluate((el, y) => el.contains(document.elementFromPoint(60, y)),
        scrollport.y + scrollport.height + 8)).toBe(true);
    expect(await stage.evaluate(el => [el.clientHeight, el.scrollHeight])).toEqual(before);
    await page.keyboard.press('Escape');
    await expect(palette).toBeHidden();
    await expect(field).toHaveAttribute('aria-expanded', 'false');
});

test('near the bottom of the viewport, the palette opens above the hex field', async ({ page }) => {
    await page.setViewportSize({ width: 800, height: 300 });
    const { field, palette } = await loadStage(page);
    await field.focus();
    const [anchor, overlay] = await Promise.all([field.boundingBox(), palette.boundingBox()]);
    expect(overlay.y + overlay.height).toBeLessThanOrEqual(anchor.y - 8);
    expect(overlay.y).toBeGreaterThanOrEqual(8);
});
