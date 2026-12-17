import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const style = readFileSync(new URL('../../../../resources/css/public-presentation.css', import.meta.url), 'utf8');

test('Artwork information prefers complete fields and wraps oversized fields without overflow', async ({ page }) => {
    await page.setViewportSize({ width: 844, height: 390 });
    await page.setContent(`<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
        <style>${style} * { box-sizing: border-box; } #lane { width: 640px; }</style>
        <div id="lane">
            <span class="artwork-caption">
                <span class="artwork-caption__row">
                    <span class="artwork-caption__group artwork-caption__group--right">
                        <span class="artwork-caption__field artwork-caption__field--title"><a class="artwork-caption__title-link" href="/artworks/genesis">Genesis (in cooperation with Krys Ubo)</a></span>
                        <span class="artwork-caption__field artwork-caption__field--date">2022</span>
                    </span>
                </span>
                <span class="artwork-caption__row">
                    <span class="artwork-caption__group artwork-caption__group--right">
                        <span class="artwork-caption__field artwork-caption__field--dimensions">15 × 20 cm</span>
                        <span class="artwork-caption__field artwork-caption__field--material">oil and acrylic on canvas</span>
                    </span>
                </span>
            </span>
        </div>`);
    const measure = () => page.locator('#lane').evaluate(lane => {
        const field = name => {
            const node = lane.querySelector('.artwork-caption__field--' + name);
            const rect = node.getBoundingClientRect();
            const parent = node.parentElement.getBoundingClientRect();
            return {
                top: rect.top, width: rect.width, height: rect.height,
                right: rect.right, groupRight: parent.right, groupWidth: parent.width,
                lineHeight: parseFloat(getComputedStyle(node).lineHeight),
                punctuation: getComputedStyle(node, '::after').content,
            };
        };
        return { title: field('title'), date: field('date'), dimensions: field('dimensions'), material: field('material') };
    });
    const resize = width => page.locator('#lane').evaluate((lane, value) => {
        lane.style.width = value + 'px';
    }, width);

    const wide = await measure();
    expect(Math.abs(wide.dimensions.top - wide.material.top)).toBeLessThan(1);
    expect(wide.dimensions.punctuation).toBe('","');

    // A field fits individually but both fields cannot fit on one line.
    await resize(Math.ceil(Math.max(wide.dimensions.width, wide.material.width)) + 4);
    const narrow = await measure();
    expect(narrow.material.top).toBeGreaterThan(narrow.dimensions.top);
    expect(narrow.material.height).toBeLessThanOrEqual(narrow.material.lineHeight + 1);
    expect(Math.abs(narrow.material.right - narrow.material.groupRight)).toBeLessThan(1);
    expect(narrow.title.height).toBeGreaterThan(narrow.title.lineHeight + 1);
    await expect(page.getByRole('link', { name: /Genesis/ })).toHaveAttribute('href', '/artworks/genesis');

    // When a single field cannot fit, permit internal wrapping.
    await resize(65);
    const tiny = await measure();
    expect(tiny.material.height).toBeGreaterThan(tiny.material.lineHeight + 1);
    for (const field of Object.values(tiny)) {
        expect(field.width).toBeLessThanOrEqual(field.groupWidth + 1);
        expect(field.right).toBeLessThanOrEqual(field.groupRight + 1);
    }

    await resize(640);
    const restored = await measure();
    expect(Math.abs(restored.dimensions.top - restored.material.top)).toBeLessThan(1);
});
