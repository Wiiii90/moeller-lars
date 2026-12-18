import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

// Chromium's default headless flag hides native scrollbars even when the page
// reserves their width. Exercise the actual browser chrome in this suite.
test.use({ launchOptions: { ignoreDefaultArgs: ['--hide-scrollbars'] } });

const source = path => readFileSync(new URL('../../../../resources/'+path, import.meta.url), 'utf8');
const css = ['surface-tokens', 'app', 'public-content', 'rich-text-spacing', 'rich-text-social-icons', 'public-presentation', 'custom-pages']
    .map(name => source('css/'+name+'.css')).join('\n');

const sendButton = submittable => source('views/components/contact.blade.php')
    .match(/<button class="contact-form__send" @if \(\$submittable\)[\s\S]*?<\/button>/)[0]
    .replace('@if ($submittable) type="submit" @else type="button" disabled @endif',
        submittable ? 'type="submit"' : 'type="button" disabled')
    .replace('<x-public-icon name="paper-plane" />', () =>
        `<svg class="public-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">${source('views/components/public-icon.blade.php').match(/@case\('paper-plane'\)\s*(<path [^>]+>)/)[1]}</svg>`)
    .replace("{{ $label('send') }}", 'Send message');

const contactTrigger = (expanded, label, icon) => source('views/components/public/site-footer.blade.php')
    .match(/<button class="site-footer__contact-action"[\s\S]*?<\/button>/)[0]
    .replace("{{ $formOpen ? 'true' : 'false' }}", String(expanded))
    .replace("{{ \\App\\Domain\\Content\\PublicSiteChrome::footerContactActionLabel($settings->footer_contact_action_text) }}", label ?? 'Write a message!')
    .replace(/@if \(\$settings->footer_contact_action_show_icon \?\? true\)[\s\S]*?@endif/, () => {
        if (icon === false) return '';
        const path = source('views/components/public-icon.blade.php')
            .match(/@case\('message-square'\)\s*(<path [^>]+>)/)[1];

        return `<svg class="public-icon site-footer__link-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">${path}</svg>`;
    });

async function loadFooter(page, width = 'content', pageSize = 'long', sheets = {}) {
    await page.route('http://footer.test/**', async route => {
        const path = new URL(route.request().url()).pathname;
        if (path === '/social-icons/instagram.svg') {
            return route.fulfill({ contentType: 'image/svg+xml', body: source('social-icons/instagram.svg') });
        }
        if (path === '/legal' || path === '/preview/legal') {
            return route.fulfill({ contentType: 'text/html', body: '<!doctype html><main><h1>Legal</h1><section id="legal-privacy"><h2>Privacy Policy</h2><p>Legal copy</p></section></main>' });
        }
        const edge = mode => '<div class="public-sheet-edge" data-sheet-edge="'+mode+'" aria-hidden="true"></div>';
        const pageWidth = sheets.page === 'full';
        const header = pageSize === 'empty' ? '' : '<header class="site-header site-header--name-below'+(sheets.header === 'full' ? ' site-header--navigation-full' : '')+'"><div class="site-navigation-surface"><nav class="site-navigation">Page navigation</nav></div><h1 class="site-name-heading">Artist</h1>'+edge(sheets.headerEdge ?? 'fine')+'</header>';
        const paper = header+'<div class="public-page-surface'+(pageWidth ? ' public-page-surface--full' : '')+'"><main id="content" class="site-content'+(pageWidth ? ' site-content--full-sheet' : '')+'"'+(pageSize === 'long' ? ' style="min-height:180vh"' : '')+'><div class="public-content-reveal">Page</div></main></div>';
        const hasForm = sheets.showContactForm !== false;
        const hasExternalLinks = sheets.showExternalLinks !== false;
        const hasCopyright = sheets.showCopyright !== false;
        const hasTitle = sheets.showSiteTitle === true;
        const popover = hasForm && sheets.contactMode === 'popover';
        const collapsible = popover || (hasForm && sheets.contactMode === 'collapsible');
        const destination = sheets.preview === false ? '/legal' : '/preview/legal';
        const body = `<div class="site-footer__inset"><div class="site-footer__colophon">
            ${hasTitle || hasCopyright ? `<div class="site-footer__note">
                ${hasTitle ? '<p class="site-footer__site-title">Artist</p>' : ''}
                ${hasCopyright ? '<p class="site-footer__copyright">© Artist</p>' : ''}
            </div>` : ''}
            ${hasExternalLinks || hasForm || !sheets.noLegal ? `<div class="site-footer__utility">
                ${hasExternalLinks || collapsible ? `<div class="site-footer__link-row" role="group" aria-label="Contact">
                    ${hasExternalLinks ? '<a href="mailto:artist@example.test">Email</a>' : ''}
                    ${hasExternalLinks && sheets.instagram ? '<a href="https://www.instagram.com/artist/"><span data-artist-social-icon="instagram" aria-hidden="true"></span><span class="site-footer__link-label">Instagram</span></a>' : ''}
                    ${Array.from({ length: hasExternalLinks ? sheets.extraLinks ?? 0 : 0 }, (_, index) => `<a href="#external-${index}"><span class="site-footer__link-label">External gallery number ${index + 1}</span></a>`).join('')}
                    ${collapsible ? contactTrigger(!sheets.closed, sheets.actionLabel, sheets.actionIcon) : ''}
                </div>` : ''}
                ${hasForm ? `<div id="footer-contact-form" class="site-footer__form" role="region" aria-label="Contact" ${popover ? 'data-footer-contact-popover' : ''} ${sheets.closed ? 'data-footer-contact-closed' : ''}>
                    <div class="site-footer__form-content">${popover ? '<div class="site-footer__popover-heading">Contact<button type="button" class="site-footer__popover-close" aria-label="Close contact form" data-footer-contact-close>×</button></div>' : ''}
                    <section class="contact-section">
                    ${sheets.preview === false ? '<form class="contact-form contact-form--composer" data-contact-composer method="post" action="/contact">' : '<div class="contact-form contact-form--composer" data-contact-composer role="group" aria-label="Contact form preview">'}<div class="contact-form__surface">
                        <div class="contact-form__field contact-form__field--name"><label for="footer-contact-name">Name</label><input id="footer-contact-name" name="name" placeholder="Name"></div>
                        <div class="contact-form__field contact-form__field--email"><label for="footer-contact-email">Email</label><input id="footer-contact-email" name="email" type="email" placeholder="Email" required></div>
                        <div class="contact-form__field contact-form__field--message"><label for="footer-contact-message">Message</label><textarea id="footer-contact-message" name="message" placeholder="Message" rows="3" required></textarea></div>
                        ${sendButton(sheets.preview === false)}</div>${sheets.preview === false ? '</form>' : '</div>'}
                    </section></div></div>` : ''}
                ${sheets.noLegal ? '' : `<nav class="site-footer__link-row" aria-label="Legal &amp; Privacy">
                    <a href="${destination}#legal-imprint">Imprint</a>
                    <a href="${destination}#legal-privacy">Privacy Policy</a>
                    ${sheets.fullLegal ? `<a href="${destination}#legal-copyright-ai">Copyright &amp; AI Use</a>` : ''}
                </nav>`}
            </div>` : ''}
        </div></div>`;
        const footerScript = [source('js/public-footer.js'), source('js/public-contact.js')]
            .map(code => code.replace('export function ', 'function ')).join('\n')
            + '\ninitializeFooterContact(document.body); initializeContactReadiness(document.body);';
        const surface = edge(sheets.footerEdge ?? 'separate')+'<div class="site-footer__surface"><div class="site-footer__rail">'+body+'</div></div>';
        const footer = sheets.noFooter ? '' : '<footer id="site-footer" class="site-footer site-footer--'+width+'">'+surface+'</footer>';
        const root = sheets.wide ? '<html style="--public-shell-max:1000px;--public-art-max:850px">' : '<html>';
        await route.fulfill({ contentType: 'text/html', body: '<!doctype html>'+root+'<meta name="viewport" content="width=device-width, initial-scale=1"><style>'+css+'</style><body class="public-site"><div class="public-paper-frame">'+paper+'</div>'+footer+'<script>'+footerScript+'</script></body></html>' });
    });
    await page.goto('http://footer.test/');
    return page.locator('#site-footer');
}

test('Standard starts below the initial viewport on short pages and remains in native scroll', async ({ page }) => {
    const footer = await loadFooter(page, 'content', 'short');
    const before = await footer.evaluate(node => ({
        top: node.getBoundingClientRect().top,
        viewport: window.innerHeight,
        scroll: window.scrollY,
        footerCenter: node.querySelector('.site-footer__rail').getBoundingClientRect().left
            + node.querySelector('.site-footer__rail').getBoundingClientRect().width / 2,
        paperCenter: document.querySelector('#content').getBoundingClientRect().left
            + document.querySelector('#content').getBoundingClientRect().width / 2,
    }));
    expect(before.scroll).toBe(0);
    expect(before.top).toBeGreaterThanOrEqual(before.viewport - 1);
    expect(before.footerCenter).toBeCloseTo(before.paperCenter, 0);
    await footer.scrollIntoViewIfNeeded();
    await expect(footer.getByRole('link', { name: 'Imprint' })).toBeInViewport();
    expect(await page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
});

test('full-width paint does not move the Header, Page or Footer reading rails', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    const footer = await loadFooter(page, 'content', 'short', { headerEdge: 'menu', footerEdge: 'menu' });
    const measure = selector => page.locator(selector).evaluate(node => {
        const { left, width, top, bottom } = node.getBoundingClientRect();
        return { left, width, top, bottom };
    });
    const rails = ['.site-navigation', '.site-name-heading', '#content', '.public-content-reveal', '.site-footer__rail'];
    const before = await Promise.all(rails.map(measure));
    const narrowFooter = await measure('.site-footer__surface');
    const narrowMenu = await measure('.site-navigation-surface');
    await page.evaluate(() => {
        document.querySelector('.site-header').classList.add('site-header--navigation-full');
        document.querySelector('.public-page-surface').classList.add('public-page-surface--full');
        document.querySelector('#content').classList.add('site-content--full-sheet');
        document.querySelector('.site-footer').classList.add('site-footer--full');
    });
    const after = await Promise.all(rails.map(measure));
    for (const [i, rail] of rails.entries()) {
        expect(after[i].left, rail).toBeCloseTo(before[i].left, 1);
        expect(after[i].width, rail).toBeCloseTo(before[i].width, 1);
    }
    expect((await measure('.site-navigation-surface')).width).toBeGreaterThan(narrowMenu.width);
    expect((await measure('.site-footer__surface')).width).toBeGreaterThan(narrowFooter.width);
    const headerEdge = page.locator('.site-header .public-sheet-edge');
    const footerEdge = footer.locator('.public-sheet-edge');
    for (const mode of ['fine', 'menu', 'full', 'separate', 'full_gap']) {
        for (const edge of [headerEdge, footerEdge]) {
            await edge.evaluate((node, value) => { node.dataset.sheetEdge = value; }, mode);
        }
        const gap = ['separate', 'full_gap'].includes(mode) ? 12 : 0;
        const line = ['menu', 'full', 'full_gap'].includes(mode) ? 1 : 0;
        await expect(page.locator('.public-paper-frame')).toHaveCSS('padding-bottom', gap + 'px');
        expect(await footerEdge.evaluate(node => node.offsetHeight), mode).toBe(line + (mode === 'full_gap' ? 12 : 0));
    }
    expect((await measure('.site-name-heading')).bottom).toBeLessThanOrEqual((await measure('.site-header .public-sheet-edge')).top);
    await expect(footer.getByRole('textbox', { name: 'Message' })).toHaveAttribute('placeholder', 'Message');
});

test('Header and Footer reserve a gap only for the separate full-width divider', async ({ page }) => {
    for (const width of [1280, 390]) {
        await page.setViewportSize({ width, height: 900 });
        for (const mode of ['full', 'full_gap']) {
            const footer = await loadFooter(page, 'full', 'short', {
                header: 'full', headerEdge: mode, footerEdge: mode, page: 'full',
            });
            const gap = mode === 'full_gap' ? 12 : 0;
            const headerEdge = page.locator('.site-header > .public-sheet-edge');
            const footerEdge = footer.locator(':scope > .public-sheet-edge');
            const title = page.locator('.site-header > .site-name-heading');
            const surface = page.locator('.public-page-surface');
            for (const edge of [headerEdge, footerEdge]) {
                expect(await edge.evaluate(node => parseFloat(getComputedStyle(node, '::after').height))).toBe(1);
                await expect(edge).toHaveCSS('padding-bottom', gap + 'px');
            }
            await expect(headerEdge).toHaveCSS('padding-top', gap + 'px');
            // At the Footer the upper gap belongs to the Page frame.
            await expect(footerEdge).toHaveCSS('padding-top', '0px');
            await expect(page.locator('.public-paper-frame')).toHaveCSS('padding-bottom', gap + 'px');
            const [headerJoin, heading, content] = await Promise.all(
                [headerEdge, title, surface].map(el => el.boundingBox()),
            );
            expect(headerJoin.y).toBeCloseTo(heading.y + heading.height, 1);
            expect(headerJoin.height).toBe(1 + 2 * gap);
            expect(content.y).toBeCloseTo(headerJoin.y + headerJoin.height, 1);
            await page.unrouteAll();
        }
    }
});

test('published contact fields accept typing under inline prompts without losing their accessible labels', async ({ page }) => {
    const footer = await loadFooter(page, 'content', 'short', { preview: false });
    const name = footer.getByRole('textbox', { name: 'Name' });
    const email = footer.getByRole('textbox', { name: 'Email' });
    const message = footer.getByRole('textbox', { name: 'Message' });
    await expect(name).toHaveAttribute('placeholder', 'Name');
    await expect(email).toHaveAttribute('placeholder', 'Email');
    await expect(message).toHaveAttribute('placeholder', 'Message');
    await name.fill('A visitor');
    await email.fill('visitor@example.com');
    await message.fill('A public contact message.');
    await expect(message).toHaveValue('A public contact message.');
    await expect(footer.getByRole('button', { name: 'Send message!' })).toBeEnabled();
});

test('preview mirrors Send readiness but never submits on Enter or click', async ({ page }) => {
    const footer = await loadFooter(page, 'content', 'short');
    const requests = [];
    page.on('request', request => { if (request.method() === 'POST') requests.push(request.url()); });
    const preview = footer.getByRole('group', { name: 'Contact form preview' });
    await expect(footer.locator('form')).toHaveCount(0);
    const email = preview.getByRole('textbox', { name: 'Email' });
    const message = preview.getByRole('textbox', { name: 'Message' });
    const send = preview.getByRole('button', { name: 'Send message!' });
    await expect(send).toBeDisabled();
    await expect(send).toHaveCSS('opacity', '0.48');
    await email.fill('visitor@example.com');
    await message.fill('   ');
    await expect(send).toBeDisabled();
    await message.fill('Can I visit the exhibition?');
    await expect(send).toBeEnabled();
    await expect(send).toHaveAttribute('type', 'button');
    await email.press('Enter');
    await send.click();
    expect(requests).toEqual([]);
});

test('public Send requires a valid email and a non-blank message, but not a name', async ({ page }) => {
    const footer = await loadFooter(page, 'content', 'short', { preview: false });
    const name = footer.getByRole('textbox', { name: 'Name' });
    const email = footer.getByRole('textbox', { name: 'Email' });
    const message = footer.getByRole('textbox', { name: 'Message' });
    const send = footer.getByRole('button', { name: 'Send message!' });
    expect(await name.getAttribute('required')).toBeNull();
    await expect(send).toBeDisabled();
    await message.fill('A message.');
    await email.fill('not-an-email');
    await expect(send).toBeDisabled();
    await email.fill('visitor@example.com');
    await expect(send).toBeEnabled();
    await expect(send).toHaveAttribute('type', 'submit');
    await message.fill('   ');
    await expect(send).toBeDisabled();
});

async function readScrollbarThumb(page) {
    return page.locator('html').evaluate(node => {
        if (CSS.supports('selector(::-webkit-scrollbar)')) {
            return getComputedStyle(node, '::-webkit-scrollbar-thumb').backgroundColor;
        }
        return getComputedStyle(node).scrollbarColor;
    });
}

const visibleThumb = /^rgb\((104, 104, 104|77, 77, 77)\)/;
const noTrackOrGutter = async page => {
    await expect(page.locator('html')).toHaveCSS('scrollbar-gutter', 'auto');
    expect(await page.locator('html').evaluate(node => node.clientWidth)).toBe(await page.evaluate(() => innerWidth));
};

test('a short Page without a Footer retains the lower gap inside the first viewport', async ({ page }) => {
    await loadFooter(page, 'full', 'short', { noFooter: true });
    await noTrackOrGutter(page);
    const dimensions = await page.locator('.public-page-surface').evaluate(node => ({
        bottom: node.getBoundingClientRect().bottom, height: document.documentElement.clientHeight,
        scrollHeight: document.scrollingElement.scrollHeight,
    }));
    expect(dimensions.scrollHeight).toBe(dimensions.height);
    expect(dimensions.bottom).toBeCloseTo(dimensions.height - 12, 0);
});

test('full-width surfaces fill the native scrollport without moving rails or hiding its scrollbar', async ({ page }) => {
    await page.setViewportSize({ width: 1240, height: 900 });
    const footer = await loadFooter(page, 'content', 'long');
    const root = page.locator('html');
    const readingCenter = () => page.locator('#content').evaluate(node => {
        const rect = node.getBoundingClientRect();
        return rect.left + rect.width / 2;
    });
    const center = await readingCenter();
    const availableWidth = await root.evaluate(node => node.clientWidth);
    const checkScrollbar = async () => {
        await expect(root).toHaveCSS('scrollbar-gutter', 'auto');
        await expect(root).toHaveCSS('overflow-y', 'auto');
        await expect(root).not.toHaveCSS('scrollbar-width', 'none');
        await expect(root).not.toHaveCSS('scrollbar-color', 'rgba(0, 0, 0, 0) rgba(0, 0, 0, 0)');
        if (await page.evaluate(() => CSS.supports('selector(::-webkit-scrollbar)'))) {
            expect(await root.evaluate(node => getComputedStyle(node, '::-webkit-scrollbar').display)).not.toBe('none');
        }
        expect(await readScrollbarThumb(page)).toMatch(visibleThumb);
        expect(await root.evaluate(node => node.clientWidth)).toBe(availableWidth);
        expect(await readingCenter()).toBeCloseTo(center, 0);
    };
    const checkEdges = async locator => {
        const edge = await locator.evaluate(node => {
            const rect = node.getBoundingClientRect();
            return { left: rect.left, right: rect.right };
        });
        expect(edge.left).toBeCloseTo(0, 0);
        expect(edge.right).toBeCloseTo(availableWidth, 0);
    };

    await checkScrollbar();
    const surfaces = [
        ['.site-header', 'site-header--navigation-full', '.site-navigation-surface'],
        ['.public-page-surface', 'public-page-surface--full', '.public-page-surface'],
        ['.site-footer', 'site-footer--full', '.site-footer__surface'],
    ];
    for (const [owner, fullClass, surface] of surfaces) {
        const el = page.locator(owner);
        await el.evaluate((node, value) => node.classList.add(value), fullClass);
        await checkScrollbar();
        await checkEdges(page.locator(surface));
        await el.evaluate((node, value) => node.classList.remove(value), fullClass);
    }
    for (const edge of [page.locator('.site-header .public-sheet-edge'), footer.locator('.public-sheet-edge')]) {
        const mode = await edge.getAttribute('data-sheet-edge');
        for (const fullMode of ['full', 'full_gap']) {
            await edge.evaluate((node, value) => { node.dataset.sheetEdge = value; }, fullMode);
            await checkScrollbar();
            await checkEdges(edge);
        }
        await edge.evaluate((node, value) => { node.dataset.sheetEdge = value; }, mode);
    }
    await footer.evaluate(node => node.remove());
    await checkScrollbar();
    await page.keyboard.press('PageDown');
    await expect.poll(() => page.evaluate(() => scrollY)).toBeGreaterThan(0);
});

test('a short page reserves no scrollbar strip and a long page has a draggable native thumb', async ({ page, isMobile, browserName }) => {
    await page.setViewportSize({ width: 1240, height: 900 });
    const footer = await loadFooter(page, 'full', 'short', { header: 'full', page: 'full' });
    await footer.evaluate(node => node.remove());
    const measure = () => page.evaluate(() => ({
        viewport: innerWidth,
        scrollport: document.documentElement.clientWidth,
        edge: document.querySelector('.public-page-surface').getBoundingClientRect().right,
        range: document.scrollingElement.scrollHeight - document.scrollingElement.clientHeight,
    }));
    expect(await measure()).toEqual({ viewport: 1240, scrollport: 1240, edge: 1240, range: 0 });

    await page.locator('#content').evaluate(node => { node.style.minHeight = '180vh'; });
    const longPage = await measure();
    expect(longPage.range).toBeGreaterThan(0);
    expect(longPage.edge).toBe(longPage.scrollport);
    expect(await readScrollbarThumb(page)).toMatch(visibleThumb);
    if (!isMobile && browserName === 'chromium') {
        expect(longPage.viewport - longPage.scrollport).toBe(8);
        const x = longPage.scrollport + 4;
        await page.mouse.move(x, 100);
        await page.mouse.down();
        await page.mouse.move(x, 250, { steps: 4 });
        await page.mouse.up();
        await expect.poll(() => page.evaluate(() => scrollY)).toBeGreaterThan(0);
    }
});

test('native scroll lock leaves no blank strip and restores scroll on close', async ({ page }) => {
    await loadFooter(page, 'full', 'long');
    const root = page.locator('html');
    const measure = () => root.evaluate(node => [document.body.getBoundingClientRect().width, scrollY]);
    await page.evaluate(() => scrollTo(0, 250));
    await expect.poll(() => page.evaluate(() => scrollY)).toBe(250);
    const before = await measure();
    await page.evaluate(() => {
        const dialog = document.createElement('dialog');
        dialog.className = 'exhibition-map-dialog';
        dialog.textContent = 'Map';
        document.body.append(dialog);
        dialog.showModal();
    });
    await expect(root).toHaveCSS('overflow-y', 'hidden');
    expect(await measure()).toEqual([await page.evaluate(() => innerWidth), before[1]]);
    await page.mouse.wheel(0, 150);
    await page.keyboard.press('PageDown');
    expect(await page.evaluate(() => scrollY)).toBe(before[1]);
    await page.keyboard.press('Escape');
    await expect(root).toHaveCSS('overflow-y', 'auto');
    expect(await measure()).toEqual(before);
});

test('the embedded Send is a centered pill with a compact, touch-sized target', async ({ page }) => {
    const footer = await loadFooter(page, 'content', 'short', { preview: false, wide: true });
    const button = footer.getByRole('button', { name: 'Send message!' });
    const formSurface = footer.locator('.contact-form__surface');
    const email = footer.locator('.contact-form__field--email input');
    const message = footer.locator('.contact-form__field--message');
    for (const width of [1440, 390, 320]) {
        await page.setViewportSize({ width, height: 900 });
        const [send, body, surface] = await Promise.all([button, message, formSurface].map(el => el.boundingBox()));
        expect(send.x + send.width / 2).toBeCloseTo(surface.x + surface.width / 2, 0);
        expect(send.y).toBeGreaterThan(body.y + body.height);
        expect(send.width).toBeLessThan(surface.width);
        expect(send.height).toBeGreaterThanOrEqual(30);
        expect(send.height).toBeLessThan(40);
        const [label, icon] = await Promise.all([button.locator('span'), button.locator('svg')].map(el => el.boundingBox()));
        expect(icon.y + icon.height / 2).toBeCloseTo(label.y + label.height / 2, 0);
    }
    await expect(button).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(button).toHaveCSS('font-family', await email.evaluate(el => getComputedStyle(el).fontFamily));
    await expect(button).toHaveCSS('border-width', '1px');
    expect(await button.evaluate(el => parseFloat(getComputedStyle(el).borderTopLeftRadius))).toBeGreaterThan(22);
    await email.fill('visitor@example.com');
    await message.locator('textarea').fill('Test message.');
    await button.hover();
    await expect(button).toHaveCSS('background-color', 'rgb(242, 242, 242)');
    await expect(button).toHaveCSS('box-shadow', 'none');
    await expect(button).toHaveCSS('text-decoration-line', 'none');
});

test('the embedded Message shows exactly three lines and scrolls to the fourth', async ({ page }) => {
    const footer = await loadFooter(page, 'content', 'short', { preview: false, wide: true });
    const text = footer.getByRole('textbox', { name: 'Message' });
    const measurements = await text.evaluate(el => {
        const style = getComputedStyle(el);
        return (el.getBoundingClientRect().height - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom)) / parseFloat(style.lineHeight);
    });
    expect(measurements).toBeCloseTo(3, 1);
    await text.pressSequentially('a');
    await text.press('Enter');
    await text.pressSequentially('b');
    await text.press('Enter');
    await text.pressSequentially('c');
    expect(await text.evaluate(el => el.scrollTop)).toBe(0);
    await text.press('Enter');
    await text.pressSequentially('d');
    await expect(text).toHaveValue('a\nb\nc\nd');
    const [scroll, line] = await text.evaluate(el => [el.scrollTop, parseFloat(getComputedStyle(el).lineHeight)]);
    expect(scroll).toBeGreaterThan(line * .75);
    expect(scroll).toBeLessThanOrEqual(Math.ceil(line));
});

for (const preview of [true, false]) {
    const surface = preview ? 'Preview' : 'LIVE';
    test(surface + ' Send remains stationary while typing and hover does not move it', async ({ page }) => {
        const footer = await loadFooter(page, 'content', 'short', { preview });
        const message = footer.getByRole('textbox', { name: 'Message' });
        const button = footer.getByRole('button', { name: 'Send message!' });
        await expect(button).not.toHaveAttribute('title', /.+/);
        await expect(button.locator('svg[aria-hidden=true]')).toHaveCount(1);
        await button.scrollIntoViewIfNeeded();
        await page.mouse.move(0, 0);
        const idle = await button.screenshot();
        await message.fill('A draft for the artist.');
        expect(await button.screenshot()).toEqual(idle);
        await footer.getByRole('textbox', { name: 'Email' }).fill('visitor@example.com');
        await expect(button).toBeEnabled();
        expect(await button.evaluate(el => el.getAnimations({ subtree: true }).length)).toBe(0);
        if (await page.evaluate(() => matchMedia('(hover: hover)').matches)) {
            const bounds = await button.boundingBox();
            await expect(button).toHaveCSS('text-decoration-line', 'none');
            await button.hover();
            await expect(button).toHaveCSS('text-decoration-line', 'none');
            await expect(button).toHaveCSS('background-color', 'rgb(242, 242, 242)');
            await expect(button).toHaveCSS('color', await footer.locator('.site-footer__colophon').evaluate(el => getComputedStyle(el).color));
            expect(await button.boundingBox()).toEqual(bounds);
        }
        if (preview) {
            await expect(footer.locator('form')).toHaveCount(0);
            await expect(button).toHaveAttribute('type', 'button');
        } else {
            await expect(button).toBeEnabled();
            await expect(button).toHaveAttribute('type', 'submit');
        }
    });
}

test('native autofill keeps the composer paper while forced colors retain control', async ({ page, browserName }) => {
    test.skip(browserName !== 'chromium', 'Uses Chromium to trigger the native autofill style.');
    const footer = await loadFooter(page, 'content', 'short', { preview: false });
    const devtools = await page.context().newCDPSession(page);
    await devtools.send('DOM.enable');
    await devtools.send('CSS.enable');
    const { root } = await devtools.send('DOM.getDocument');
    for (const [field, value] of [['name', 'Artist'], ['email', 'artist@example.invalid']]) {
        const selector = '#footer-contact-' + field;
        const input = footer.locator(selector);
        await input.fill(value);
        const { nodeId } = await devtools.send('DOM.querySelector', { nodeId: root.nodeId, selector });
        await devtools.send('CSS.forcePseudoState', { nodeId, forcedPseudoClasses: ['autofill'] });
        await expect(input).toHaveCSS('box-shadow', 'rgb(255, 255, 255) 0px 0px 0px 24px inset');
        await expect(input).toHaveCSS('-webkit-text-fill-color', 'rgb(56, 54, 51)');
        await expect(input).toHaveValue(value);
    }
    await page.emulateMedia({ forcedColors: 'active' });
    await expect(footer.locator('#footer-contact-name')).toHaveCSS('box-shadow', 'none');
});

test('embedded Contact and Legal share presentation without adopting the Footer layout', async ({ page }) => {
    const footer = await loadFooter(page, 'content', 'short', { preview: false });
    await page.evaluate(() => {
        const scope = document.querySelector('#content');
        const contact = document.querySelector('#site-footer .contact-section').cloneNode(true);
        const contactHeading = document.createElement('h2');
        contactHeading.textContent = 'Contact';
        contactHeading.className = 'category-heading';
        contact.prepend(contactHeading);
        const embeddedContact = document.createElement('div');
        embeddedContact.className = 'custom-page__component custom-page__contact';
        embeddedContact.dataset.componentHeadingAlignment = 'right';
        embeddedContact.append(contact);

        const embeddedLegal = document.createElement('section');
        embeddedLegal.className = 'custom-page__component custom-page__legal legal-disclaimer';
        const heading = document.createElement('h2');
        heading.textContent = 'Legal Disclaimer';
        embeddedLegal.append(heading);
        embeddedLegal.insertAdjacentHTML('beforeend', `<div class="custom-page__legal-sections"><details id="legal-privacy" class="custom-page__legal-section"><summary><span>Privacy Policy</span></summary><div class="custom-page__legal-text rich-text"><p>Authored privacy text.</p></div></details></div>`);

        for (const control of contact.querySelectorAll('[id], label[for]')) {
            if (control.id) control.id = control.id.replace('footer-', 'embedded-');
            if (control.htmlFor) control.htmlFor = control.htmlFor.replace('footer-', 'embedded-');
        }
        scope.append(embeddedContact, embeddedLegal);
        initializeContactReadiness(embeddedContact);
    });

    const content = page.locator('#content');
    const embed = content.locator('.contact-form--composer');
    await expect(embed).toHaveAttribute('action', '/contact');
    const typeface = await footer.locator('.site-footer__copyright').evaluate(el => getComputedStyle(el).fontFamily);
    await expect(content.getByRole('heading', { name: 'Contact', exact: true })).toHaveCSS('font-family', typeface);
    await expect(content.getByRole('heading', { name: 'Contact', exact: true })).toHaveCSS('text-align', 'right');
    await expect(content.getByRole('heading', { name: 'Legal Disclaimer' })).toHaveCSS('font-family', typeface);
    await embed.getByRole('textbox', { name: 'Message' }).fill('Independent draft');
    await expect(embed.getByRole('textbox', { name: 'Message' })).toHaveValue('Independent draft');
    await expect(footer.getByRole('textbox', { name: 'Message' })).toHaveValue('');
    const embeddedSend = embed.getByRole('button', { name: 'Send message!', exact: true });
    const footerSend = footer.getByRole('button', { name: 'Send message!', exact: true });
    await expect(embeddedSend).toBeDisabled();
    await expect(embeddedSend.locator('.public-icon')).toBeVisible();

    const sendStyle = button => button.evaluate(el => {
        const { borderRadius, backgroundColor, color, fontSize, fontFamily, padding, justifySelf } = getComputedStyle(el);

        return { borderRadius, backgroundColor, color, fontSize, fontFamily, padding, justifySelf };
    });
    expect(await sendStyle(embeddedSend)).toEqual(await sendStyle(footerSend));

    await embed.getByRole('textbox', { name: 'Email' }).fill('artist@example.test');
    await expect(embeddedSend).toBeEnabled();
    await embeddedSend.hover();
    await expect(embeddedSend).toHaveCSS('background-color', 'rgb(242, 242, 242)');

    const legal = content.locator('.custom-page__legal');
    const privacy = legal.locator('#legal-privacy');
    const summary = privacy.locator('summary');
    await expect(summary).toHaveCSS('align-items', 'center');
    expect(await summary.evaluate(el => getComputedStyle(el, '::after').clipPath)).toMatch(/^polygon/);
    await summary.focus();
    await summary.press('Enter');
    await expect(privacy).toHaveAttribute('open', '');
    await expect(legal).toHaveCSS('overflow-y', 'visible');
    await expect(legal.locator('.custom-page__legal-sections')).toHaveCSS('max-height', 'none');
    expect(await legal.evaluate(el => el.scrollHeight - el.clientHeight)).toBeLessThan(2);
});


test('the compact footer links to a standalone Legal section without a gesture or inline copy', async ({ page }) => {
    const footer = await loadFooter(page, 'full', 'long', { preview: false, showContactForm: false });
    await expect(footer).toBeVisible();
    await expect(footer).not.toHaveAttribute('data-site-footer-mode', /.+/);
    await expect(footer.locator('details, summary, .custom-page__legal-text')).toHaveCount(0);
    await expect(footer.locator('form')).toHaveCount(0);
    const legal = footer.getByRole('navigation', { name: 'Legal & Privacy' });
    await expect(legal.getByRole('link')).toHaveCount(2);
    await page.evaluate(() => scrollTo(0, document.scrollingElement.scrollHeight));
    const privacy = legal.getByRole('link', { name: 'Privacy Policy' });
    await expect(privacy).toBeInViewport();
    await privacy.click();
    await expect(page).toHaveURL(/\/legal#legal-privacy$/);
    await expect(page.locator('#legal-privacy')).toContainText('Legal copy');
});

test('preview links stay inside preview and omit navigation when no draft target exists', async ({ page }) => {
    const footer = await loadFooter(page, 'content', 'short');
    await expect(footer.getByRole('link', { name: 'Imprint' })).toHaveAttribute('href', '/preview/legal#legal-imprint');
    await page.unrouteAll();
    const noLegal = await loadFooter(page, 'content', 'short', { noLegal: true });
    await expect(noLegal.getByRole('navigation', { name: 'Legal & Privacy' })).toHaveCount(0);
    await expect(noLegal.getByRole('group', { name: 'Contact form preview' })).toBeVisible();
});

test('compact links and optional contact form reflow with the rail without losing a draft', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const footer = await loadFooter(page, 'content', 'short');
    const message = footer.getByRole('textbox', { name: 'Message' });
    await message.fill('Keep this draft when the rail reflows.');
    await page.setViewportSize({ width: 375, height: 800 });
    const measured = await footer.locator('.site-footer__colophon').evaluate(node => ({
        width: node.clientWidth,
        scrollWidth: node.scrollWidth,
        formWidth: node.querySelector('.contact-form').getBoundingClientRect().width,
    }));
    expect(measured.scrollWidth).toBe(measured.width);
    expect(measured.formWidth).toBeCloseTo(measured.width, 0);
    await expect(message).toHaveValue('Keep this draft when the rail reflows.');
});


test('wide Footer adds the disclosure last and keeps Legal below the open form', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const footer = await loadFooter(page, 'content', 'short', {
        wide: true, instagram: true, extraLinks: 9, contactMode: 'collapsible', closed: true,
    });
    const copyright = footer.locator('.site-footer__copyright');
    const imprint = footer.getByRole('link', { name: 'Imprint' });
    const email = footer.getByRole('link', { name: 'Email' });
    const instagram = footer.getByRole('link', { name: 'Instagram' });
    const tailLink = footer.getByRole('link', { name: 'External gallery number 9' });
    const trigger = footer.getByRole('button', { name: 'Write a message!' });
    const form = footer.locator('.contact-form');
    const message = footer.getByRole('textbox', { name: 'Message' });
    const name = footer.getByRole('textbox', { name: 'Name' });
    const address = footer.getByRole('textbox', { name: 'Email' });
    const send = footer.getByRole('button', { name: 'Send message!' });
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await expect(message).toBeHidden();
    const [left, legal, mail, instagramBox, tail, action] = await Promise.all(
        [copyright, imprint, email, instagram, tailLink, trigger].map(el => el.boundingBox()),
    );
    expect(mail.x).toBeGreaterThan(left.x + left.width);
    expect(legal.x).toBeGreaterThan(left.x + left.width);
    expect(mail.y).toBeCloseTo(instagramBox.y, 0);
    expect(tail.y).toBeGreaterThan(mail.y);
    expect(action.x).toBeGreaterThan(left.x + left.width);
    expect(action.y).toBeGreaterThanOrEqual(tail.y);
    if (action.y === tail.y) expect(action.x).toBeGreaterThan(tail.x + tail.width);
    expect(legal.y).toBeGreaterThanOrEqual(action.y + action.height);
    const [glyph, glyphLabel] = await Promise.all([
        instagram.locator('[data-artist-social-icon]').boundingBox(),
        instagram.locator('.site-footer__link-label').boundingBox(),
    ]);
    expect(glyph.y + glyph.height / 2).toBeCloseTo(glyphLabel.y + glyphLabel.height / 2, 0);
    expect(glyph.x + glyph.width).toBeLessThan(glyphLabel.x);
    const messageIcon = trigger.locator('svg[aria-hidden="true"]');
    await expect(messageIcon).toHaveCount(1);
    const [iconBox, triggerText] = await Promise.all([
        messageIcon.boundingBox(), trigger.locator('.site-footer__link-label').boundingBox(),
    ]);
    expect(iconBox.x + iconBox.width).toBeLessThan(triggerText.x);
    expect(iconBox.y + iconBox.height / 2).toBeCloseTo(triggerText.y + triggerText.height / 2, 0);
    await expect(trigger).toHaveCSS('border-top-width', '0px');
    await expect(trigger).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect(trigger).toHaveCSS('cursor', 'pointer');
    await expect(trigger).toHaveCSS('text-decoration-line', 'none');
    await trigger.hover();
    await expect(trigger).toHaveCSS('text-decoration-line', 'underline');
    await expect(trigger).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect(trigger).toHaveCSS('box-shadow', 'none');
    await trigger.evaluate(el => el.focus({ preventScroll: true }));
    await trigger.evaluate(el => el.scrollIntoView({ block: 'end' }));
    const beforeOpening = await page.evaluate(() => window.scrollY);
    await trigger.press('Enter');
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await expect(trigger).toBeFocused();
    await expect(message).toBeInViewport({ ratio: 1 });
    expect(await page.evaluate(() => window.scrollY)).toBeGreaterThan(beforeOpening);
    await expect(name).toHaveAttribute('placeholder', 'Name');
    await trigger.press('Tab');
    await expect(name).toBeFocused();
    expect((await imprint.boundingBox()).x).toBeCloseTo(legal.x, 0);
    expect((await trigger.boundingBox()).x).toBeCloseTo(action.x, 0);
    const [formBox, nameBox, addressBox, messageBox, sendBox] = await Promise.all(
        [form, name, address, message, send].map(el => el.boundingBox()),
    );
    const openedAction = await trigger.boundingBox();
    const contactRow = await footer.locator('.site-footer__link-row[role="group"]').boundingBox();
    expect(formBox.x).toBeGreaterThan(contactRow.x);
    expect(formBox.x + formBox.width).toBeCloseTo(contactRow.x + contactRow.width, 0);
    expect(formBox.y).toBeGreaterThan(openedAction.y + openedAction.height);
    expect((await imprint.boundingBox()).y).toBeGreaterThan(formBox.y + formBox.height);
    expect(addressBox.y).toBeCloseTo(nameBox.y, 0);
    expect(addressBox.x).toBeGreaterThan(nameBox.x + nameBox.width);
    expect(messageBox.x).toBeCloseTo(nameBox.x, 0);
    expect(messageBox.y).toBeGreaterThan(nameBox.y + nameBox.height);
    expect(sendBox.y).toBeGreaterThan(messageBox.y + messageBox.height);
    expect(sendBox.x + sendBox.width / 2).toBeCloseTo(formBox.x + formBox.width / 2, 0);
    expect(sendBox.width).toBeLessThan(formBox.width);
    expect(formBox.width).toBeLessThan(contactRow.width);
    await message.fill('Preserve the draft.');
    await trigger.click();
    await expect(message).toBeHidden();
    await trigger.click();
    await expect(message).toHaveValue('Preserve the draft.');

    for (const width of [620, 390, 320]) {
        await page.setViewportSize({ width, height: 844 });
        const [stackedCopyright, stackedLegal, stackedAction, stackedForm, stackedName, stackedEmail, stackedSend] = await Promise.all(
            [copyright, imprint, trigger, form, name, address, send].map(el => el.boundingBox()),
        );
        expect(stackedAction.x).toBeGreaterThanOrEqual(stackedCopyright.x);
        expect(stackedForm.y).toBeGreaterThan(stackedAction.y + stackedAction.height);
        expect(stackedLegal.y).toBeGreaterThan(stackedForm.y + stackedForm.height);
        expect(stackedForm.x).toBeCloseTo(stackedCopyright.x, 0);
        expect(stackedName.y).toBeCloseTo(stackedEmail.y, 0);
        expect(stackedSend.x + stackedSend.width / 2).toBeCloseTo(stackedForm.x + stackedForm.width / 2, 0);
        expect(stackedSend.width).toBeLessThan(stackedForm.width);
        await expect(message).toHaveValue('Preserve the draft.');
    }
});

for (const contactsWider of [false, true]) {
    test(`wide Footer matches the ${contactsWider ? 'contact' : 'Legal'} link row and keeps the configured disclosure text`, async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        const footer = await loadFooter(page, 'content', 'short', {
            wide: true, instagram: contactsWider, extraLinks: contactsWider ? 2 : 0, fullLegal: true,
            contactMode: 'collapsible', closed: true,
            actionLabel: contactsWider ? 'Write to the artist' : 'Get in touch', actionIcon: false,
        });
        const trigger = footer.getByRole('button', { name: contactsWider ? 'Write to the artist' : 'Get in touch' });
        await expect(trigger.locator('svg')).toHaveCount(0);
        const firstLink = footer.getByRole('link', { name: contactsWider ? 'Email' : 'Imprint' });
        const oldLinkX = (await firstLink.boundingBox()).x;
        await trigger.click();
        await expect(trigger).toBeFocused();
        await expect(footer.locator('#footer-contact-name')).not.toBeFocused();
        const form = footer.locator('.contact-form');
        const width = await form.evaluate(node => node.getBoundingClientRect().width);
        expect(width).toBeLessThanOrEqual(await footer.locator('.site-footer__utility').evaluate(el => el.clientWidth + 1));
        expect((await form.boundingBox()).x).toBeGreaterThanOrEqual(oldLinkX - 1);
        expect((await firstLink.boundingBox()).x).toBeCloseTo(oldLinkX, 1);

        await page.setViewportSize({ width: 320, height: 800 });
        const fit = await form.evaluate(node => {
            const rail = node.closest('.site-footer__utility');
            return { width: node.clientWidth, available: rail.clientWidth, scroll: rail.scrollWidth };
        });
        expect(fit.width).toBe(fit.available);
        expect(fit.scroll).toBe(fit.available);
    });
}

test('the always-open contact form uses the same full row without a disclosure', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const footer = await loadFooter(page, 'content', 'short', { wide: true });
    const contact = footer.getByRole('region', { name: 'Contact' });
    await expect(footer.getByRole('button', { name: 'Write a message!' })).toHaveCount(0);
    await expect(contact.getByRole('textbox', { name: 'Message' })).toBeVisible();
    const [note, link, form] = await Promise.all([
        footer.locator('.site-footer__copyright').boundingBox(),
        footer.getByRole('link', { name: 'Email' }).boundingBox(),
        contact.locator('.contact-form').boundingBox(),
    ]);
    expect(form.x).toBeGreaterThan(note.x + note.width);
    expect(form.x + form.width).toBeCloseTo(link.x + link.width, 0);
    expect(form.y).toBeGreaterThan(link.y + link.height);
    expect((await footer.getByRole('link', { name: 'Imprint' }).boundingBox()).y).toBeGreaterThan(form.y + form.height);
});

test('a title-only Footer uses the same rail without reserving utility rows', async ({ page }) => {
    const footer = await loadFooter(page, 'full', 'short', {
        showSiteTitle: true, showCopyright: false, showExternalLinks: false, showContactForm: false, noLegal: true,
    });
    await footer.scrollIntoViewIfNeeded();
    await expect(footer.locator('.site-footer__site-title')).toBeInViewport();
    await expect(footer.locator('.site-footer__copyright, .site-footer__utility, .site-footer__form')).toHaveCount(0);
    const alignment = await footer.evaluate(node => {
        const title = node.querySelector('.site-footer__site-title').getBoundingClientRect();
        const rail = node.querySelector('.site-footer__colophon').getBoundingClientRect();

        return Math.abs(title.left - rail.left);
    });
    expect(alignment).toBeLessThan(1);
});

test('the text disclosure stays available when external links are hidden', async ({ page }) => {
    const footer = await loadFooter(page, 'content', 'short', {
        showExternalLinks: false, contactMode: 'collapsible', closed: true,
    });
    const trigger = footer.getByRole('button', { name: 'Write a message!' });
    await expect(trigger).toBeVisible();
    await expect(footer.getByRole('link', { name: 'Email' })).toHaveCount(0);
    await expect(footer.getByRole('link', { name: 'Imprint' })).toBeVisible();
    await trigger.click();
    await expect(footer.getByRole('textbox', { name: 'Name' })).toBeVisible();
});


test('the Footer popup uses a centered pill button and a full six-line Message field', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const footer = await loadFooter(page, 'content', 'long', { contactMode: 'popover', closed: true, preview: false });
    await footer.getByRole('button', { name: 'Write a message!' }).click();
    const panel = footer.getByRole('dialog');
    const text = panel.getByRole('textbox', { name: 'Message' });
    const action = panel.getByRole('button', { name: 'Send message!' });
    const email = panel.getByRole('textbox', { name: 'Email' });
    const icon = action.locator('svg');
    const lines = await text.evaluate(el => {
        const css = getComputedStyle(el);
        return (el.getBoundingClientRect().height - parseFloat(css.paddingTop) - parseFloat(css.paddingBottom)) / parseFloat(css.lineHeight);
    });
    expect(lines).toBeCloseTo(6, 1);
    const [surface, field, send] = await Promise.all([
        panel.locator('.contact-form__surface'), panel.locator('.contact-form__field--message'),
        action,
    ].map(el => el.boundingBox()));
    expect(field.x).toBeCloseTo(surface.x, 0);
    expect(field.width).toBeCloseTo(surface.width, 0);
    expect(send.y).toBeGreaterThanOrEqual(field.y + field.height);
    expect(send.x + send.width / 2).toBeCloseTo(field.x + field.width / 2, 0);
    expect(send.width).toBeLessThan(field.width / 2);
    await expect(icon).toBeVisible();
    await expect(action).toHaveCSS('border-width', '1px');
    const close = panel.getByRole('button', { name: 'Close contact form' });
    await expect(close).toHaveCSS('border-radius', '50%');
    await expect(close).toHaveCSS('border-width', '1px');
    const closeBox = await close.boundingBox();
    expect(closeBox.width).toBe(closeBox.height);
    expect(closeBox.width).toBeGreaterThanOrEqual(24);
    expect(closeBox.width).toBeLessThan(34);
    await expect(action).toHaveCSS('font-family', await email.evaluate(el => getComputedStyle(el).fontFamily));
    await expect(action).toHaveCSS('color', await footer.locator('.site-footer__colophon').evaluate(el => getComputedStyle(el).color));
    await email.fill('visitor@example.com');
    await text.fill('Test message.');
    await action.hover();
    await expect(action).toHaveCSS('background-color', 'rgb(242, 242, 242)');
    await expect(action).toHaveCSS('text-decoration-line', 'none');
});

test('the popover aligns to the contact action without shifting the footer, and retains drafts', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const footer = await loadFooter(page, 'content', 'short', {
        instagram: true, extraLinks: 5, contactMode: 'popover', closed: true,
    });
    const trigger = footer.getByRole('button', { name: 'Write a message!' });
    const dialog = footer.getByRole('dialog', { name: 'Contact' });
    const imprint = footer.getByRole('link', { name: 'Imprint' });
    await footer.scrollIntoViewIfNeeded();
    const previousLegal = await imprint.boundingBox();
    await trigger.focus();
    await trigger.press('Enter');
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await expect(trigger).toBeFocused();
    await expect(dialog.getByRole('textbox', { name: 'Name' })).not.toBeFocused();
    await expect(dialog).toBeInViewport({ ratio: 1 });
    const [opened, anchor] = await Promise.all([dialog.boundingBox(), trigger.boundingBox()]);
    const tip = await dialog.evaluate(el => {
        const pointer = getComputedStyle(el, '::after');
        return { center: el.getBoundingClientRect().left + el.clientLeft + parseFloat(pointer.left), content: pointer.content };
    });
    expect(tip.content).not.toBe('none');
    expect(Math.abs(tip.center - (anchor.x + anchor.width / 2))).toBeLessThan(2);
    expect(opened.y + opened.height).toBeLessThan(anchor.y);
    expect(await imprint.boundingBox()).toEqual(previousLegal);

    await trigger.press('Tab');
    await expect(dialog.getByRole('button', { name: 'Close contact form' })).toBeFocused();
    const message = dialog.getByRole('textbox', { name: 'Message' });
    await message.fill('Save this draft while the panel is closed.');
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await expect(dialog).toBeHidden();

    await trigger.click();
    await expect(message).toHaveValue('Save this draft while the panel is closed.');
    await page.mouse.click(10, 10);
    await expect(dialog).toBeHidden();
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await trigger.click();
    await dialog.getByRole('button', { name: 'Close contact form' }).click();
    await expect(trigger).toBeFocused();
    await expect(dialog).toBeHidden();
});

test('the compact popup follows the inset content edge regardless of link wrapping', async ({ page }) => {
    for (const width of [1440, 860, 620]) {
        await page.setViewportSize({ width, height: 900 });
        const widths = [];
        for (const extraLinks of [0, 10]) {
            const footer = await loadFooter(page, 'full', 'short', {
                wide: true, instagram: true, extraLinks, contactMode: 'popover', closed: true,
            });
            await footer.getByRole('button', { name: 'Write a message!' }).click();
            const [box, rail, inset] = await Promise.all([
                footer.getByRole('dialog', { name: 'Contact' }).boundingBox(),
                footer.locator('.site-footer__rail').boundingBox(),
                footer.locator('.site-footer__colophon').boundingBox(),
            ]);
            expect(box.x).toBeGreaterThanOrEqual(inset.x - 1);
            expect(box.x + box.width).toBeCloseTo(inset.x + inset.width, 0);
            expect(rail.x + rail.width - box.x - box.width).toBeGreaterThanOrEqual(10);
            expect(box.width).toBeLessThanOrEqual(416);
            widths.push(box.width);
            await page.unrouteAll();
        }
        expect(widths[0]).toBeCloseTo(widths[1], 0);
    }
});

test('the popup stays attached to the trigger while scrolling on desktop and phone', async ({ page }) => {
    for (const [width, height] of [[1440, 900], [390, 700], [320, 340]]) {
        await page.setViewportSize({ width, height });
        const footer = await loadFooter(page, 'full', 'long', {
            instagram: true, extraLinks: 2, contactMode: 'popover', closed: true,
        });
        const trigger = footer.getByRole('button', { name: 'Write a message!' });
        const dialog = footer.getByRole('dialog', { name: 'Contact' });
        await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
        await trigger.click();
        await expect(dialog).toBeInViewport({ ratio: 1 });
        const [box, anchor, rail] = await Promise.all([
            dialog.boundingBox(), trigger.boundingBox(), footer.locator('.site-footer__colophon').boundingBox(),
        ]);
        expect(box.x).toBeGreaterThanOrEqual(rail.x - 1);
        expect(box.x + box.width).toBeCloseTo(rail.x + rail.width, 0);
        await page.evaluate(() => window.scrollBy(0, -180));
        const [scrolled, scrolledAnchor] = await Promise.all([dialog.boundingBox(), trigger.boundingBox()]);
        expect(scrolled.y - box.y).toBeCloseTo(180, 0);
        expect(scrolledAnchor.y - scrolled.y - scrolled.height).toBeCloseTo(anchor.y - box.y - box.height, 0);
        await page.evaluate(() => window.scrollTo(0, 0));
        await expect(dialog).not.toBeInViewport();
        await expect(dialog.getByRole('textbox', { name: 'Name' })).not.toBeFocused();
        await expect(dialog.getByRole('button', { name: 'Send message!' })).toBeDisabled();
        await page.unrouteAll();
    }
});

test('the popover option falls back to the embedded disclosure without native popovers', async ({ page }) => {
    await page.addInitScript(() => { delete HTMLElement.prototype.showPopover; });
    const footer = await loadFooter(page, 'content', 'short', { contactMode: 'popover', closed: true });
    const trigger = footer.getByRole('button', { name: 'Write a message!' });
    await trigger.click();
    await expect(footer.getByRole('region', { name: 'Contact' })).toBeVisible();
    await expect(footer.getByRole('textbox', { name: 'Name' })).toBeInViewport({ ratio: 1 });
    await expect(footer.getByRole('button', { name: 'Close contact form' })).toBeHidden();
});
