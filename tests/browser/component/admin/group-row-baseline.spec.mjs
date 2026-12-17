import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const source = path => readFileSync(new URL('../../../../resources/'+path, import.meta.url), 'utf8');
const css = ['dashboard-feed', 'activity'].map(name => source('css/admin/'+name+'.css')).join('\n');

test('Dashboard, Activity and Constants group names share a baseline with their smaller counts', async ({ page }) => {
    await page.setContent(`<!doctype html>
        <style>
            :root { --admin-font-size-table-meta: .69rem; }
            .fixture { container: admin-table / inline-size; width: 700px; font: 14px/1.45 Arial }
            ${css}
        </style>
        <div class="fixture">
            <div class="admin-dashboard__feed-table">
                <button class="admin-dashboard__group-toggle" type="button" aria-expanded="false">
                    <svg class="admin-dashboard__group-chevron"></svg>
                    <span class="admin-dashboard__feed-title">Publication changes</span>
                    <span class="admin-dashboard__group-count">4 notifications</span>
                </button>
            </div>
            <div class="activity-group-row"><div class="activity-change-cell">
                <button class="admin-dashboard__group-toggle" type="button" aria-expanded="false">
                    <svg class="admin-dashboard__group-chevron"></svg>
                    <strong>General settings</strong><span class="admin-dashboard__group-count">4</span>
                </button>
            </div></div>
            <div class="admin-constants-table">
                <button class="admin-dashboard__group-toggle" type="button" aria-expanded="false">
                    <svg class="admin-dashboard__group-chevron"></svg>
                    <strong>Legal</strong><span class="admin-dashboard__group-count">4</span>
                </button>
            </div>
        </div>`);

    const groups = page.locator('.admin-dashboard__group-toggle');
    const baselines = await groups.evaluateAll(nodes => nodes.map(group => {
        const measure = element => {
            const probe = document.createElement('span');
            probe.style.cssText = 'display:inline-block;width:0;height:0;vertical-align:baseline';
            element.append(probe);
            const y = probe.getBoundingClientRect().top;
            probe.remove();
            return y;
        };
        return Math.abs(measure(group.querySelector('strong,.admin-dashboard__feed-title'))
            - measure(group.querySelector('.admin-dashboard__group-count')));
    }));
    expect(baselines).toEqual([0, 0, 0]);

    await page.locator('.fixture').evaluate(node => { node.style.width = '340px'; });
    const [title, count] = await Promise.all([
        groups.first().locator('.admin-dashboard__feed-title').boundingBox(),
        groups.first().locator('.admin-dashboard__group-count').boundingBox(),
    ]);
    expect(count.y).toBeGreaterThan(title.y);
    expect(count.x).toBeCloseTo(title.x, 0);
});

test('Constants indent the entire member identity, including its leading icon', async ({ page }) => {
    const tableStyles = ['table-contract', 'data-workspace'].map(name => source('css/admin/'+name+'.css')).join('\n');
    await page.setContent(`<!doctype html>
        <style>
            :root { --admin-control-height: 2rem; }
            .fixture { container: admin-table / inline-size; font: 14px/1.45 Arial }
            ${css}
            ${tableStyles}
            ${source('css/rich-text-social-icons.css')}
        </style>
        <div class="fixture admin-table admin-table--data admin-table--compact-rows">
            <table class="admin-table--six-grid admin-constants-table">
                <colgroup><col class="admin-constants-table__name-column"><col></colgroup>
                <tbody>
                    <tr class="admin-constants-table__row">
                        <td><button class="admin-dashboard__group-toggle" aria-expanded="true">
                            <svg class="admin-dashboard__group-chevron"></svg><strong>Media</strong>
                            <span class="admin-dashboard__group-count">3</span>
                        </button></td><td></td>
                    </tr>
                    <tr class="admin-constants-table__row">
                        <td><div class="admin-table__identity admin-constants-table__member-identity">
                            <strong>Favicon</strong>
                        </div></td><td></td>
                    </tr>
                    <tr class="admin-constants-table__row">
                        <td><div class="admin-table__identity admin-constants-table__member-identity">
                            <button class="admin-table__inline-edit-trigger"><strong>Library</strong></button>
                            <small>Image</small>
                        </div></td><td></td>
                    </tr>
                    <tr class="admin-constants-table__row">
                        <td><div class="admin-table__identity admin-constants-table__member-identity">
                            <button class="admin-table__inline-edit-trigger">
                                <svg class="admin-table__inline-link-icon"></svg><strong>External link</strong>
                            </button>
                            <small>Link</small>
                        </div></td><td></td>
                    </tr>
                    <tr class="admin-constants-table__row">
                        <td><div class="admin-table__identity admin-constants-table__member-identity">
                            <button class="admin-table__inline-edit-trigger">
                                <span data-artist-social-icon="instagram"></span><strong>Instagram</strong>
                            </button>
                            <small>Social media profile</small>
                        </div></td><td></td>
                    </tr>
                </tbody>
            </table>
        </div>`);

    for (const width of [1200, 390, 320]) {
        await page.setViewportSize({ width, height: 500 });
        const geometry = await page.locator('.admin-constants-table').evaluate(table => {
            const group = table.querySelector('.admin-dashboard__group-toggle strong').getBoundingClientRect();
            const members = Array.from(table.querySelectorAll('.admin-constants-table__member-identity'));
            const bounds = node => node.getBoundingClientRect();
            const nameEdge = bounds(table.querySelector('col')).right;
            return members.map(member => {
                const icon = member.querySelector('.admin-table__inline-link-icon, [data-artist-social-icon]');
                const label = bounds(member.querySelector('strong'));
                const lead = icon ? bounds(icon) : label;
                const meta = member.querySelector('small');
                return {
                    leadOffset: lead.left - group.left,
                    metaOffset: meta ? bounds(meta).left - group.left : 0,
                    iconGap: icon ? label.left - lead.right : null,
                    iconCenterOffset: icon ? lead.top + lead.height / 2 - label.top - label.height / 2 : 0,
                    nameFits: label.right < nameEdge,
                };
            });
        });
        expect(geometry).toHaveLength(4);
        expect(geometry.filter(row => row.iconGap !== null)).toHaveLength(2);
        for (const row of geometry) {
            expect(Math.abs(row.leadOffset)).toBeLessThan(0.1);
            expect(Math.abs(row.metaOffset)).toBeLessThan(0.1);
            if (row.iconGap !== null) expect(row.iconGap).toBeGreaterThan(0);
            expect(Math.abs(row.iconCenterOffset)).toBeLessThan(0.5);
            expect(row.nameFits).toBe(true);
        }
    }
});
