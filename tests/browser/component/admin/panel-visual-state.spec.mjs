import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

const controls = readFileSync(new URL('../../../../resources/css/admin/controls.css', import.meta.url), 'utf8');

test('only the inactive nested panel body is dimmed', async ({ page }) => {
    await page.setContent(`<style>${controls}</style>
      <section class="admin-option-panel">
        <div class="admin-option-panel__switch"><button class="fi-toggle" aria-checked="true">Title</button></div>
        <div id="title-body" class="admin-option-panel__body" data-admin-panel-disabled="false">
          <label>Text <input value="Artist"></label>
          <section class="admin-option-panel">
            <div class="admin-option-panel__switch"><button class="fi-toggle" aria-checked="false">Title color</button></div>
            <div id="color-body" class="admin-option-panel__body" data-admin-panel-disabled="true">
              <label>Color <input disabled value="#112233"></label>
            </div>
          </section>
        </div>
      </section>`);
    await expect(page.locator('#title-body')).toHaveCSS('opacity', '1');
    await expect(page.locator('#color-body')).toHaveCSS('opacity', '0.5');
    await page.getByLabel('Text').fill('Updated title');
    await expect(page.getByLabel('Text')).toHaveValue('Updated title');
    await expect(page.getByLabel('Color')).toBeDisabled();
});

const titles = readFileSync(new URL('../../../../resources/js/admin-action-titles.js', import.meta.url), 'utf8');

test('compact sections give equal space to field groups and preserve long select labels', async ({ page }) => {
    const field = (name, label, content) => '<div class="fi-fo-field admin-panel-inline-field" id="' + name + '">' +
        '<div class="fi-fo-field-label-col"><span class="fi-fo-field-label-content">' + label + '</span></div>' +
        '<div class="fi-fo-field-content-col"><div class="fi-input-wrp">' + content + '</div></div></div>';
    const native = label => '<select class="fi-select-input" style="width:100%;min-width:0"><option>' + label + '</option></select>';
    const fullZone = 'Africa/Ceuta (CET / CEST) — long selected location';
    const searchable = '<div class="fi-select-input-ctn" style="width:100%;min-width:0"><button class="fi-select-input-btn" style="display:flex;width:100%">' +
        '<span class="fi-select-input-value-ctn" style="display:flex;width:100%"><span class="fi-select-input-value-label" style="flex:1">' + fullZone + '</span></span></button></div>';
    await page.setContent('<style>:root{--admin-control-height:40px}.fi-sc{display:grid}.fi-fo-field{box-sizing:border-box}' + controls + '</style>' +
        '<section id="formats" class="admin-option-panel admin-option-panel--section admin-option-panel--compact-rows" style="width:570px">' +
        '<div class="admin-option-panel__body"><div class="fi-sc"><div class="admin-option-panel__inline-fields"><div class="fi-sc">' +
        field('dates', 'Dates', native('Deutschland (20.10.2026)')) + field('numbers', 'Numbers', native('1.234,56')) +
        '</div></div><div class="admin-option-panel__inline-fields"><div class="fi-sc">' +
        field('time', 'Time', native('24-hour (23:45)')) + field('zone', 'Time zone', searchable) + '</div></div></div></div></section>');
    await page.addScriptTag({ content: titles });
    const dates = page.locator('#dates');
    const numbers = page.locator('#numbers');
    const zone = page.locator('#zone .fi-select-input-btn');
    const selected = zone.locator('.fi-select-input-value-label');
    const [left, right] = await Promise.all([dates.boundingBox(), numbers.boundingBox()]);
    expect(Math.abs(left.width - right.width)).toBeLessThan(1);
    expect(right.x - left.x - left.width).toBeGreaterThan(10);
    await expect(dates.locator('.fi-fo-field-label-col')).toHaveCSS('min-width', '0px');
    await expect(selected).toHaveCSS('white-space', 'nowrap');
    await expect(selected).toHaveCSS('text-overflow', 'ellipsis');
    await zone.hover();
    await expect(zone).toHaveAttribute('title', fullZone);
    await dates.locator('select').hover();
    await expect(dates.locator('select')).toHaveAttribute('title', 'Deutschland (20.10.2026)');
    await page.locator('#formats').evaluate(node => { node.style.width = '370px'; });
    const [stackedLeft, stackedRight] = await Promise.all([dates.boundingBox(), numbers.boundingBox()]);
    expect(Math.abs(stackedLeft.x - stackedRight.x)).toBeLessThan(1);
    expect(stackedRight.y).toBeGreaterThan(stackedLeft.y);
});

test('all panels have the same compact checkbox and header geometry and reveal truncated labels', async ({ page }) => {
    const checkbox = label => '<div class="fi-fo-field admin-control-field"><div class="fi-fo-field-label-col"><div class="fi-fo-field-label-ctn"><label class="fi-fo-field-label"><input type="checkbox" class="fi-checkbox-input"><span class="fi-fo-field-label-content">' + label + '</span></label></div></div></div>';
    const heading = label => '<div class="admin-option-panel__settings-header"><span class="admin-option-panel__heading">' + label + '</span><button class="admin-option-panel__disclosure">⌄</button></div>';
    const toggle = '<div class="admin-option-panel__header"><div class="fi-sc"><div class="fi-grid-col"><div class="admin-option-panel__switch admin-control-field"><div class="fi-fo-field-label-ctn"><label class="fi-fo-field-label"><button class="fi-toggle admin-split-toggle" type="button"><span></span></button><span class="fi-fo-field-label-content">Activate Artwork Pages</span></label></div></div></div><div class="fi-grid-col"><button class="admin-option-panel__disclosure">⌄</button></div></div></div>';
    const body = label => '<div class="admin-option-panel__body"><div class="fi-sc" style="grid-template-columns:repeat(2,minmax(0,1fr))">' + checkbox(label) + checkbox('Copyright') + '</div></div>';
    await page.setContent('<style>:root{--admin-control-height:40px}body{font-family:Arial,sans-serif}.fi-sc,.fi-fo-field,.fi-fo-field-label-col{display:grid}.fi-fo-field-label-ctn{display:flex}.fi-fo-field-label{display:flex;gap:.75rem}.fi-toggle{position:relative}.admin-option-panel{box-sizing:border-box}.admin-option-panel{margin-bottom:10px}' + controls + '</style>' +
        '<section id="stage" class="admin-option-panel" style="width:236px">' + toggle + body('Media credits') + '</section>' +
        '<section id="dialog" class="admin-option-panel" style="width:390px">' + toggle + body('Media credits') + '</section>' +
        '<section id="settings" class="admin-option-panel" style="width:236px">' + heading('Video') + body('An exceptionally long checkbox label') + '</section>');
    await page.addScriptTag({ content: titles });
    const dimensions = await page.locator('.admin-option-panel').evaluateAll(panels => panels.map(panel => {
        const input = panel.querySelector('.fi-checkbox-input');
        const row = input.closest('label');
        const header = panel.querySelector('.admin-option-panel__header, .admin-option-panel__settings-header');
        return [input.getBoundingClientRect().width, input.getBoundingClientRect().height,
            row.getBoundingClientRect().height, header.getBoundingClientRect().height];
    }));
    expect(dimensions[0]).toEqual(dimensions[1]);
    expect(dimensions[1]).toEqual(dimensions[2]);
    expect(dimensions[0][3]).toBeGreaterThanOrEqual(dimensions[0][2]);
    const pages = page.locator('#stage .admin-option-panel__switch .fi-fo-field-label-content');
    const credits = page.locator('#stage .admin-option-panel__body .fi-fo-field-label-content').first();
    for (const label of [pages, credits]) {
        await expect(label).toHaveCSS('white-space', 'nowrap');
        expect(await label.evaluate(node => node.scrollWidth - node.clientWidth)).toBeLessThanOrEqual(1);
    }
    const long = page.locator('#settings .admin-option-panel__body .fi-fo-field-label-content').first();
    await expect(long).toHaveCSS('white-space', 'nowrap');
    await expect(long).toHaveCSS('text-overflow', 'ellipsis');
    expect(await long.evaluate(node => node.scrollWidth - node.clientWidth)).toBeGreaterThan(0);
    await long.hover();
    await expect(long).toHaveAttribute('title', 'An exceptionally long checkbox label');
});
