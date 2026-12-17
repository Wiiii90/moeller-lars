import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const source = path => readFileSync(new URL('../../../../resources/'+path, import.meta.url), 'utf8');
const css = ['primitives', 'data-workspace', 'stage', 'general', 'responsive']
    .map(name => source('css/admin/'+name+'.css').replace(/^@import .*;$/gm, '')).join('\n');
const metrics = [...source('views/filament/schemas/components/general-status-metrics.blade.php')
    .matchAll(/<x-admin\.metric class="([^"]*)" label="([^"]*)"[^\n]* description="([^"]*)"/g)]
    .map(([, classes, label, detail]) => `<div class="admin-metric ${classes}"><span class="admin-metric__label">${label}</span><strong class="admin-metric__value">4</strong><div class="admin-metric__detail">${detail}</div></div>`)
    .join('');

for (const { viewport, workspace, count } of [
    { viewport: 1840, workspace: 1680, count: 6 },
    { viewport: 1440, workspace: 1200, count: 6 },
    { viewport: 1440, workspace: 595, count: 3 },
    { viewport: 800, workspace: 700, count: 3 },
    { viewport: 390, workspace: 360, count: 2 },
]) {
    test(`General aligns ${count} real metric types around its Stage in a ${workspace}px workspace`, async ({ page }) => {
        await page.setViewportSize({ width: viewport, height: 900 });
        await page.setContent(`<!doctype html><style>${css} .fi-sc { line-height: 1.428571; }</style>
            <div class="admin-workspace admin-general" style="width:${workspace}px">
                <div class="admin-metrics admin-metrics--six-state" id="reference-metrics">
                    <div class="admin-metric"><span class="admin-metric__label">Published</span><strong class="admin-metric__value">4</strong><div class="admin-metric__detail">Public now</div></div>
                </div>
                <div class="admin-workspace__body">
                    <div class="admin-visual-stage-block">
                        <div class="fi-sc">
                            <div class="fi-grid-col">
                                <div class="admin-visual-stage-block">
                                    <div class="fi-sc">
                                        <div class="fi-grid-col">
                                            <div class="admin-metrics admin-metrics--six-state general-status-metrics">${metrics}</div>
                                        </div>
                                        <div class="fi-grid-col">
                                            <div class="admin-visual-stage general-appearance-stage">Appearance</div>

                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="fi-grid-col">
                                <div class="admin-visual-stage-followup" aria-label="Constants">Constants</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>`);

        const strip = page.locator('.general-status-metrics');
        const visible = strip.locator('.general-metric:visible');
        const stage = page.locator('.general-appearance-stage');
        const followup = page.locator('.admin-visual-stage-followup');
        await expect(strip.locator('.general-metric')).toHaveCount(6);
        await expect(visible).toHaveCount(count);
        if (count < 6) {
            await expect(visible.locator('.admin-metric__label')).toHaveText(count === 3
                ? ['Total constants', 'Unfilled values', 'Complete editions']
                : ['Total constants', 'Unfilled values']);
        }
        await expect(visible.locator('.admin-metric__detail')).toHaveCount(count);
        const reference = await page.locator('#reference-metrics .admin-metric').boundingBox();
        const cells = await visible.evaluateAll(nodes => nodes.map(el => {
            const { x, y, width, height } = el.getBoundingClientRect();
            return { x, y, width, height };
        }));
        for (const cell of cells) {
            expect(cell.y).toBeCloseTo(cells[0].y, 0);
            expect(cell.height).toBeCloseTo(reference.height, 1);
            expect(cell.width).toBeCloseTo(workspace / count, 0);
        }
        await expect(strip).toHaveCSS('border-bottom-width', '1px');
        await expect(stage).toHaveCSS('border-top-width', '0px');
        await expect(stage).toHaveCSS('border-bottom-width', '0px');
        await expect(followup).toHaveCSS('border-top-width', '1px');
        const [stripBox, stageBox, followupBox] = await Promise.all([
            strip.boundingBox(), stage.boundingBox(), followup.boundingBox(),
        ]);
        expect(stageBox.y).toBeGreaterThan(stripBox.y + stripBox.height);
        expect(followupBox.y).toBeGreaterThan(stageBox.y + stageBox.height);
        expect(followupBox.x).toBeCloseTo(stripBox.x, 0);
        expect(followupBox.width).toBeCloseTo(stripBox.width, 0);
    });
}
