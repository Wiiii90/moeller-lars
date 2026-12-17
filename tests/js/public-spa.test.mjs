import test from 'node:test';
import assert from 'node:assert/strict';
import {
    applyPublicLayoutFromMeta,
    isPublicSpaDestination,
    isProtectedPreviewDestination,
    initializePublicSpaLinks,
} from '../../resources/js/public-spa.js';

const currentPage = 'https://artist.example/about?language=en';

test('SPA navigation includes internal pages and changed queries but preserves same-document anchors', () => {
    for (const href of ['/', '/gallery', 'biography', '/about?language=de#details', '/preview/about', '/administration']) {
        assert.equal(isPublicSpaDestination(href, currentPage), true, href);
    }

    for (const href of ['#details', '/about?language=en#details']) {
        assert.equal(isPublicSpaDestination(href, currentPage), false, href);
    }
});

test('SPA navigation does not intercept external, private, download or new-window destinations', () => {
    for (const href of [
        'https://external.example/page',
        'mailto:studio@example.org',
        'javascript:alert(1)',
        '//external.example/page',
        '/admin', '/admin/pages', '/api', '/api/status', '/pulse',
        '/livewire/update', '/logout', '/media/file.jpg', '/storage/file.jpg', '/vendor/file.js',
        '/preview/media/variant/1', '/site-assets/livewire-csp.js', '/file.pdf',
    ]) {
        assert.equal(isPublicSpaDestination(href, currentPage), false, href);
    }

    assert.equal(isPublicSpaDestination('/gallery', currentPage, '_blank'), false);
    assert.equal(isPublicSpaDestination('/gallery', currentPage, 'viewer'), false);
    assert.equal(isPublicSpaDestination('/gallery', currentPage, '_self'), true);
    assert.equal(isPublicSpaDestination('/gallery', currentPage, '', true), false);
    assert.equal(isPublicSpaDestination('/gallery', 'not a URL'), false);
});

test('delegated Livewire navigation preserves browser-native link behavior', () => {
    const oldWindow = globalThis.window;
    const oldAnchor = globalThis.HTMLAnchorElement;
    const visited = [];
    let onClick;
    class Anchor {
        constructor(href, opts = {}) {
            this.href = new URL(href, currentPage).href;
            this.target = opts.target || '';
            this.attributes = new Map([['href', href]]);
            for (const [name, flag] of [
                ['download', opts.download], ['data-public-full-load', opts.fullLoad],
                ['data-navigation-parent-link', opts.parent], ['wire:navigate', opts.navigate],
            ]) if (flag) this.attributes.set(name, '');
            this.relList = { contains: (name) => name === 'external' && opts.external === true };
        }
        hasAttribute(name) { return this.attributes.has(name); }
        getAttribute(name) { return this.attributes.get(name) ?? null; }
    }
    try {
        globalThis.HTMLAnchorElement = Anchor;
        globalThis.window = {
            location: { href: currentPage },
            Livewire: { navigate: (url) => visited.push(url) },
        };
        initializePublicSpaLinks({ addEventListener: (type, listener) => {
            assert.equal(type, 'click');
            onClick = listener;
        } });
        assert.equal(typeof onClick, 'function');
        const click = (anchor, overrides = {}) => {
            let prevented = false;
            onClick({
                defaultPrevented: false, button: 0,
                ctrlKey: false, metaKey: false, altKey: false, shiftKey: false,
                target: { closest: (selector) => {
                    assert.equal(selector, 'a[href]');
                    return anchor;
                } },
                preventDefault: () => { prevented = true; },
                ...overrides,
            });
            return prevented;
        };
        assert.equal(click(new Anchor('/gallery')), true);
        assert.equal(click(new Anchor('/contact')), true);
        assert.deepEqual(visited, [
            'https://artist.example/gallery',
            'https://artist.example/contact',
        ]);
        for (const anchor of [
            new Anchor('#details'), new Anchor('/admin/pages'),
            new Anchor('/preview/media/variant/1'),
            new Anchor('/gallery', { target: '_blank' }),
            new Anchor('/gallery', { download: true }),
            new Anchor('/gallery', { fullLoad: true }),
            new Anchor('/gallery', { navigate: true }),
            new Anchor('/gallery', { external: true }),
        ]) assert.equal(click(anchor), false);
        // Routable parent links are server-rendered with wire:navigate. A
        // parent marker alone does not turn a real destination into a toggle.
        assert.equal(click(new Anchor('/gallery', { parent: true })), true);
        assert.equal(click(new Anchor('/gallery'), { ctrlKey: true }), false);
        assert.equal(click(new Anchor('/gallery'), { defaultPrevented: true }), false);
        assert.equal(click(new Anchor('/gallery'), { button: 1 }), false);
        globalThis.window.Livewire = null;
        assert.equal(click(new Anchor('/gallery')), false);
        assert.equal(visited.length, 3);
    } finally {
        if (oldWindow === undefined) delete globalThis.window;
        else globalThis.window = oldWindow;
        if (oldAnchor === undefined) delete globalThis.HTMLAnchorElement;
        else globalThis.HTMLAnchorElement = oldAnchor;
    }
});

test('embedded preview accepts only same-origin protected document destinations', () => {
    const preview = 'https://artist.example/preview/journal?language=en';
    for (const href of ['/preview', '/preview/gallery', '/preview/journal/12',
        '/preview/journal-stage/42/AbC123', '#content', '?language=de#content']) {
        assert.equal(isProtectedPreviewDestination(href, preview), true, href);
    }
    for (const href of ['/', '/gallery', '/admin/general', '/previewed',
        '/preview/../gallery', '/preview/media/original/12', '/preview/file.pdf',
        'https://external.example/preview', '//external.example/preview',
        'mailto:artist@example.org', 'tel:+1234', 'javascript:alert(1)']) {
        assert.equal(isProtectedPreviewDestination(href, preview), false, href);
    }
    for (const target of ['_blank', '_top', '_parent', 'other']) {
        assert.equal(isProtectedPreviewDestination('/preview', preview, target), false);
    }
    assert.equal(isProtectedPreviewDestination('/preview', preview, '', true), false);
});

test('embedded preview blocks native and Livewire escapes without consuming Viewer clicks', () => {
    const oldWindow = globalThis.window;
    const oldAnchor = globalThis.HTMLAnchorElement;
    const listeners = new Map();
    const navigated = [];
    const current = 'https://artist.example/preview/journal';
    class Anchor {
        constructor(href, { target = '', viewer = false, download = false, wire = false } = {}) {
            this.href = new URL(href, current).href;
            this.target = target;
            this.viewer = viewer;
            this.attributes = new Map([['href', href], ['target', target]]);
            if (download) this.attributes.set('download', '');
            if (wire) this.attributes.set('wire:navigate', '');
            this.relList = { contains: () => false };
        }
        getAttribute(name) { return this.attributes.get(name) ?? null; }
        hasAttribute(name) { return this.attributes.has(name); }
        matches(selector) { return selector === '[data-artwork-viewer-trigger]' && this.viewer; }
    }
    try {
        globalThis.HTMLAnchorElement = Anchor;
        globalThis.window = { parent: {}, location: { href: current },
            Livewire: { navigate: url => navigated.push(url) } };
        initializePublicSpaLinks({ addEventListener(type, handler, capture = false) {
            listeners.set(type + ':' + capture, handler);
        } });
        const activate = (anchor, options = {}, viewerConsumes = false) => {
            const event = {
                type: 'click', button: 0, ctrlKey: false, metaKey: false,
                altKey: false, shiftKey: false, defaultPrevented: false,
                target: { closest: () => anchor },
                preventDefault() { this.defaultPrevented = true; },
                stopImmediatePropagation() { this.stopped = true; },
                ...options,
            };
            listeners.get(event.type + ':true')(event);
            if (viewerConsumes && !event.stopped) event.preventDefault();
            if (!event.stopped && event.type === 'click') listeners.get('click:false')(event);
            return event;
        };
        assert.equal(activate(new Anchor('https://external.example')).stopped, true);
        assert.equal(activate(new Anchor('/gallery', { wire: true })).stopped, true);
        assert.equal(activate(new Anchor('/preview', { target: '_blank' })).stopped, true);
        assert.equal(activate(new Anchor('/preview'), { ctrlKey: true }).stopped, true);
        assert.equal(activate(new Anchor('/preview'), { type: 'auxclick', button: 1 }).stopped, true);
        assert.equal(activate(new Anchor('mailto:artist@example.org')).stopped, true);
        assert.equal(activate(new Anchor('#content')).defaultPrevented, false);
        assert.equal(activate(new Anchor('/preview/gallery')).defaultPrevented, true);
        assert.deepEqual(navigated, ['https://artist.example/preview/gallery']);
        const viewer = new Anchor('/preview/media/original/12', { viewer: true });
        assert.equal(activate(viewer, {}, true).stopped, undefined);
        assert.equal(activate(viewer).defaultPrevented, true);
        assert.equal(activate(viewer, { metaKey: true }).stopped, true);
        const navigate = href => {
            const event = { detail: { url: new URL(href, current) },
                preventDefault() { this.blocked = true; } };
            listeners.get('livewire:navigate:true')(event);
            return Boolean(event.blocked);
        };
        assert.equal(navigate('/gallery'), true);
        assert.equal(navigate('/preview/gallery'), false);
    } finally {
        if (oldWindow === undefined) delete globalThis.window;
        else globalThis.window = oldWindow;
        if (oldAnchor === undefined) delete globalThis.HTMLAnchorElement;
        else globalThis.HTMLAnchorElement = oldAnchor;
    }
});

test('public layout follows the destination metadata through CSSOM without inserting styles', () => {
    const values = new Map();
    const previousDocument = globalThis.document;
    const frameClasses = new Set();
    const meta = { dataset: {
        publicLayoutBackground: 'linear-gradient(45deg, #112233, #445566)',
        publicLayoutDividerMode: 'menu',
        publicLayoutScrollbarWidth: 'auto',
        publicLayoutScrollbarColor: '#112233 rgba(0, 0, 0, 0)',
        publicLayoutScrollbarVariant: 'wide',
        publicLayoutScrollbarArrows: '1',
        publicLayoutScrollbarThumb: '#112233',
        publicLayoutScrollbarTrack: 'rgba(0, 0, 0, 0)',
        publicLayoutShell: '1120px',
        publicLayoutArt: '960px',
        publicLayoutPadding: '48px',
    } };
    const headerClasses = new Set(['site-header--name-above']);
    const edge = { dataset: { sheetEdge: 'full' } };
    const header = { querySelector: selector => selector === '.public-sheet-edge' ? edge : null, classList: { toggle: (name, enabled) => {
        if (enabled) headerClasses.add(name);
        else headerClasses.delete(name);
    } } };
    globalThis.document = {
        body: { classList: { toggle: (name, enabled) => {
            if (enabled) frameClasses.add(name);
            else frameClasses.delete(name);
        } } },
        querySelector: (selector) => {
            if (selector === 'meta[data-public-layout]') return meta;
            if (selector === '.site-header') return header;
            assert.fail('Unexpected selector ' + selector);
        },
        querySelectorAll: (selector) => {
            assert.equal(selector, 'style[data-public-layout-style]');
            return [{ sheet: { cssRules: [{ selectorText: ':root', style: {
                setProperty: (name, value) => values.set(name, value),
                removeProperty: (name) => values.delete(name),
            } }] } }];
        },
        documentElement: { style: { setProperty: () => assert.fail('Layout must not create snapshot style attributes') } },
    };
    try {
        applyPublicLayoutFromMeta();
        assert.equal(edge.dataset.sheetEdge, 'menu');
        assert.equal(headerClasses.has('site-header--name-above'), true);
        assert.equal(frameClasses.has('public-site--frame-plain'), true);
        assert.equal(frameClasses.has('public-site--scrollbar-wide'), true);
        assert.equal(frameClasses.has('public-site--scrollbar-arrows'), true);
        assert.equal(frameClasses.has('public-site--scrollbar-native'), false);
        assert.deepEqual(Object.fromEntries(values), {
            '--public-page': 'linear-gradient(45deg, #112233, #445566)',
            '--public-scrollbar-width': 'auto',
            '--public-scrollbar-color': '#112233 rgba(0, 0, 0, 0)',
            '--public-scrollbar-thumb': '#112233',
            '--public-scrollbar-track': 'rgba(0, 0, 0, 0)',
            '--public-shell-max': '1120px',
            '--public-art-max': '960px',
            '--public-content-padding': '48px',
        });

        values.clear();
        meta.dataset.publicLayoutBackground = '';
        meta.dataset.publicLayoutArt = '';
        meta.dataset.publicLayoutScrollbarWidth = 'thin';
        meta.dataset.publicLayoutScrollbarColor = 'auto';
        meta.dataset.publicLayoutScrollbarVariant = 'extra-thin';
        meta.dataset.publicLayoutScrollbarArrows = '0';
        meta.dataset.publicLayoutScrollbarThumb = 'GrayText';
        meta.dataset.publicLayoutScrollbarTrack = 'Canvas';
        meta.dataset.publicLayoutDividerMode = 'fine';
        applyPublicLayoutFromMeta();
        assert.equal(edge.dataset.sheetEdge, 'fine');
        assert.equal(values.get('--public-page'), '#777');
        assert.equal(values.has('--public-art-max'), false);
        assert.equal(values.get('--public-scrollbar-width'), 'thin');
        assert.equal(values.get('--public-scrollbar-color'), 'auto');
        assert.equal(values.get('--public-scrollbar-thumb'), 'GrayText');
        assert.equal(values.get('--public-scrollbar-track'), 'Canvas');
        assert.equal(frameClasses.has('public-site--scrollbar-wide'), false);
        assert.equal(frameClasses.has('public-site--scrollbar-extra-thin'), true);
        assert.equal(frameClasses.has('public-site--scrollbar-arrows'), false);

        meta.dataset.publicLayoutScrollbarWidth = 'none';
        meta.dataset.publicLayoutScrollbarVariant = 'native';
        applyPublicLayoutFromMeta();
        assert.equal(frameClasses.has('public-site--scrollbar-extra-thin'), false);
        assert.equal(frameClasses.has('public-site--scrollbar-native'), true);

        values.clear();
        globalThis.document.querySelector = () => null;
        applyPublicLayoutFromMeta();
        assert.equal(values.size, 0);
    } finally {
        if (previousDocument === undefined) delete globalThis.document;
        else globalThis.document = previousDocument;
    }
});
