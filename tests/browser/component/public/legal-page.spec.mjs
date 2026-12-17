import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const source = path => readFileSync(new URL('../../../../resources/'+path, import.meta.url), 'utf8');
const css = ['app', 'public-content', 'public-presentation', 'custom-pages', 'rich-text-spacing']
    .map(name => source('css/'+name+'.css')).join('\n');

async function loadLegalPage(page, width, railWidth = 1280) {
    await page.setViewportSize({ width, height: 800 });
    await page.route('http://legal.test/**', route => {
        if (new URL(route.request().url()).pathname === '/header.js') {
            return route.fulfill({ contentType: 'application/javascript', body:
                source('js/public-header.js') + '\ninitializePublicHeader();' });
        }
        if (new URL(route.request().url()).pathname === '/legal.js') {
            return route.fulfill({ contentType: 'application/javascript', body:
                source('js/public-legal.js') + '\nsyncLegalLanguageFragments(); window.addEventListener("hashchange", () => syncLegalLanguageFragments());' });
        }
        return route.fulfill({ contentType: 'text/html', body: `
            <!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
            <style>${css}
                .site-header { block-size: ${width < 400 ? '92' : '48'}px; background: white; }
                main { inline-size: min(calc(100% - 2rem), ${railWidth}px); margin-inline: auto; }
                section { min-block-size: 110vh; }
            </style>
            <body class="public-site">
                <div class="public-paper-frame">
                    <header class="site-header">Navigation</header>
                    <main><article class="custom-page legal-disclaimer public-legal-page">
                        <div class="public-legal-page__layout">
                            <nav class="public-legal-languages" data-legal-languages aria-label="Legal text language">
                                <span aria-current="true">EN</span><a data-legal-language-link href="?lang=de" lang="de">DE</a>
                                <a data-legal-language-link href="?lang=fr" lang="fr">FR</a><a data-legal-language-link href="?lang=es" lang="es">ES</a>
                            </nav>
                            <div class="public-legal-page__copy">
                                <section id="legal-imprint" data-legal-section><h2>Imprint</h2></section>
                                <section id="legal-privacy" data-legal-section><h2>Privacy</h2><div class="custom-page__legal-text rich-text"><p>Unmarked authored privacy text.<br>Its second line retains default leading.</p></div></section>
                                <section id="legal-copyright-ai" data-legal-section><h2>Copyright</h2><div class="custom-page__legal-text rich-text"><p data-artist-line-spacing="2.0">An authored rights paragraph with extra space.</p></div></section>
                                <section id="legal-external-links" data-legal-section><h2>External Links Notice</h2><div class="custom-page__legal-text rich-text">
                                    <p data-artist-line-spacing="1.15">A compact paragraph pasted into a new editor block.<br>Its spacing is explicitly stored.</p>
                                    <p>A legacy line rendered with a break.<br>Its newline is not a spacing setting.</p>
                                    <p data-artist-line-spacing="1.0">An explicitly tight paragraph.</p>
                                </div></section>
                            </div>
                        </div>
                    </article></main>
                </div>
                <script type="module" src="/header.js"></script>
                <script type="module" src="/legal.js"></script>
            </body>` });
    });
    await page.goto('http://legal.test/#legal-privacy');
}

for (const { width, rail, right } of [
    { width: 390, rail: 1280, right: false },
    { width: 1545, rail: 560, right: false },
    { width: 1545, rail: 640, right: true },
    { width: 1545, rail: 1280, right: true },
    { width: 1900, rail: 1720, right: true },
]) {
    test(`legal fragments clear the sticky menu at ${width}px, rail up to ${rail}px`, async ({ page }) => {
        await loadLegalPage(page, width, rail);
        const header = page.locator('.site-header');
        const switcher = page.getByRole('navigation', { name: 'Legal text language' });
        const language = switcher.getByRole('link', {name:'DE'});
        await expect(language).toHaveAttribute('href', 'http://legal.test/?lang=de#legal-privacy');
        const geometry = () => page.evaluate(() => ({
            header: document.querySelector('.site-header').getBoundingClientRect().bottom,
            switcher: document.querySelector('[data-legal-languages]').getBoundingClientRect().bottom,
            anchor: document.querySelector(location.hash).getBoundingClientRect().top,
        }));
        const clearance = measurements => measurements.anchor - (right ? measurements.header : measurements.switcher);
        await expect(header).toHaveCSS('position', 'sticky');
        await expect(switcher).toHaveCSS('border-bottom-width', '0px');
        await expect(switcher).toHaveCSS('justify-content', 'flex-end');
        await expect.poll(async () => clearance(await geometry())).toBeGreaterThanOrEqual(10);
        await expect.poll(async () => clearance(await geometry())).toBeLessThan(35);

        const widths = await page.locator('.public-legal-page__layout').evaluate(el => {
            const layout = el.getBoundingClientRect();
            const copy = el.querySelector('.public-legal-page__copy').getBoundingClientRect();
            const nav = el.querySelector('[data-legal-languages]').getBoundingClientRect();
            return { layout: layout.width, copy: copy.width, start: copy.left, end: copy.right, switcher: nav.left };
        });
        if (right) {
            expect(widths.copy / widths.layout).toBeGreaterThan(.5);
            expect(widths.copy / widths.layout).toBeLessThanOrEqual(.75);
            if (rail >= 1280) expect(widths.copy / widths.layout).toBeCloseTo(.62, 2);
            expect(widths.switcher - widths.end).toBeGreaterThan(30);
        } else {
            expect(widths.copy).toBeCloseTo(widths.layout, 1);
            expect(widths.switcher).toBeCloseTo(widths.start, 1);
        }

        await header.evaluate(el => { el.style.blockSize = '112px'; });
        await expect.poll(() => page.locator('html').evaluate(el =>
            el.style.getPropertyValue('--public-sticky-header-size'))).toBe('112px');
        await page.evaluate(() => { location.hash = 'legal-copyright-ai'; });
        await expect.poll(async () => clearance(await geometry())).toBeGreaterThanOrEqual(10);
        await expect(language).toHaveAttribute('href', 'http://legal.test/?lang=de#legal-copyright-ai');
        await expect.poll(() => header.evaluate(el => el.getBoundingClientRect().top)).toBe(0);
        await expect.poll(() => switcher.evaluate(el => el.getBoundingClientRect().top)).toBe(right ? 124 : 112);
    });
}

test('a wide Legal page uses the same proportional rail without translations', async ({ page }) => {
    await loadLegalPage(page, 1900, 1720);
    await page.locator('[data-legal-languages]').evaluate(el => el.remove());
    const layout = await page.locator('.public-legal-page__layout').boundingBox();
    const copy = await page.locator('.public-legal-page__copy').boundingBox();
    expect(copy.width / layout.width).toBeCloseTo(.62, 2);
});

test('Legal, Blog and Custom Pages match the editor for the same saved paragraph spacing', async ({ page }) => {
    await loadLegalPage(page, 1545);
    const canonical = 'This website contains links to websites operated by third parties. We do not control their content or how they handle personal data. For information about a linked website’s data practices, see its privacy notice.';
    const styles = [null, '1.0', '1.15', '2.0'];
    const values = await page.evaluate(({ canonical, styles }) => {
        function container(className, parent = document.body) {
            const node = document.createElement('div');
            node.className = className;
            parent.append(node);
            return node;
        }
        const variants = [
            container('tiptap', container('admin-rich-text--visual')),
            document.querySelector('#legal-privacy .rich-text'),
            document.querySelector('#legal-external-links .rich-text'),
            container('rich-text journal-entry-content blog-post__body'),
            container('rich-text', container('custom-page__copy', container('custom-page__component'))),
        ];
        return variants.map(node => {
            node.replaceChildren();
            return styles.map(value => {
                const p = document.createElement('p');
                if (value) p.dataset.artistLineSpacing = value;
                p.textContent = canonical;
                node.append(p);
                const { lineHeight, fontSize } = getComputedStyle(p);
                return parseFloat(lineHeight) / parseFloat(fontSize);
            });
        });
    }, { canonical, styles });
    for (const variant of values) {
        expect(variant[0]).toBeCloseTo(1.5, 2);
        expect(variant[1]).toBeCloseTo(1.0, 2);
        expect(variant[2]).toBeCloseTo(1.15, 2);
        expect(variant[3]).toBeCloseTo(2.0, 2);
    }
});
