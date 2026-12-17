import test from 'node:test';
import assert from 'node:assert/strict';
import { minimizeTrackingRequest, publicTrackingUrl } from '../../resources/js/matomo.js';

const origin = 'https://artist.example.test';

test('removes private URL parameters from the actual tracker request while retaining public actions', () => {
    const request = new URLSearchParams({
        url: `${origin}/gallery?email=private@example.test#token`,
        urlref: 'https://referrer.example.test/private-path?secret=1',
        link: 'https://outbound.example.test/private-path?secret=2#token',
        download: `${origin}/media/public.pdf?signature=private#token`,
        _rcn: 'private campaign',
        _rck: 'private keyword',
        mtm_campaign: 'private campaign',
        search: 'private query',
        e_c: 'Artwork',
        e_a: 'artwork_open',
        idsite: '7',
    });
    const actual = new URLSearchParams(minimizeTrackingRequest(request.toString(), origin));
    assert.deepEqual(Object.fromEntries(actual), {
        url: `${origin}/gallery`,
        urlref: 'https://referrer.example.test',
        link: 'https://outbound.example.test',
        download: `${origin}/media/public.pdf`,
        e_c: 'Artwork', e_a: 'artwork_open', idsite: '7',
    });
    assert.equal(publicTrackingUrl('mailto:private@example.test', origin), null);
    assert.equal(publicTrackingUrl('https://user:password@other.example.test/', origin), null);
});

function fixture(t) {
    let configuration = null;
    const scripts = [];
    const listeners = new Map();
    const root = {
        addEventListener(name, callback) { listeners.set(name, callback); },
        removeEventListener(name, callback) {
            if (listeners.get(name) === callback) listeners.delete(name);
        },
        querySelectorAll() { return []; },
        querySelector() { return null; },
    };
    const beforeWindow = globalThis.window;
    const beforeDocument = globalThis.document;
    globalThis.window = { location: new URL(`${origin}/gallery?secret=1#token`) };
    globalThis.document = {
        querySelector(selector) {
            assert.equal(selector, 'body[data-matomo-tracking]');
            return configuration;
        },
        cookie: 'ml_analytics_consent=v1-allow',
        title: 'Public artwork',
        referrer: 'https://referrer.example.test/private?token=2',
        createElement(tag) {
            assert.equal(tag, 'script');
            return { addEventListener() {} };
        },
        head: { appendChild(script) { scripts.push(script); } },
    };
    t.after(() => {
        if (beforeWindow === undefined) delete globalThis.window;
        else globalThis.window = beforeWindow;
        if (beforeDocument === undefined) delete globalThis.document;
        else globalThis.document = beforeDocument;
    });
    return {
        root, scripts, listeners,
        configure(baseUrl, siteId = '7') {
            configuration = baseUrl === null ? null : { dataset: { matomoBaseUrl: baseUrl, matomoSiteId: siteId } };
        },
    };
}

test('does not create a tracker or event queue without an eligible body or with malformed configuration', async (t) => {
    const f = fixture(t);
    const tracker = await import('../../resources/js/matomo.js?disabled');
    for (const baseUrl of [null, 'not a URL', 'http://analytics.example.test', 'https://analytics.example.test?token=private']) {
        f.configure(baseUrl);
        assert.doesNotThrow(() => tracker.initializeMatomoTracking(f.root));
        assert.equal(tracker.trackMatomoEvent('Contact', 'contact_submit_success'), false);
        assert.equal(window._paq, undefined);
        assert.equal(f.scripts.length, 0);
        assert.equal(f.listeners.size, 0);
    }
});

test('initializes one minimized tracker, disposes SPA events without pageviews or heartbeat and never switches identity in-place', async (t) => {
    const f = fixture(t);
    const tracker = await import('../../resources/js/matomo.js?eligible');
    f.configure('https://analytics.example.test/matomo');
    const stop = tracker.initializeMatomoTracking(f.root);
    const commands = () => window._paq.map(entry => entry[0]);
    assert.equal(f.scripts.length, 1);
    assert.equal(f.scripts[0].src, 'https://analytics.example.test/matomo/matomo.js');
    assert.equal(f.scripts[0].referrerPolicy, 'no-referrer');
    assert.deepEqual(window._paq.find(entry => entry[0] === 'setCustomUrl'), ['setCustomUrl', `${origin}/gallery`]);
    assert.deepEqual(window._paq.find(entry => entry[0] === 'setReferrerUrl'), ['setReferrerUrl', 'https://referrer.example.test']);
    assert.ok(commands().includes('disableCookies'));
    assert.ok(commands().includes('disableBrowserFeatureDetection'));
    assert.ok(!commands().includes('enableLinkTracking'));
    assert.equal(commands().filter(command => command === 'trackPageView').length, 0);
    assert.ok(!commands().includes('enableHeartBeatTimer'));
    assert.equal(tracker.trackMatomoEvent('Artwork', 'artwork_open', 'public-key'), true);
    document.cookie = 'ml_analytics_consent=v1-deny';
    assert.equal(tracker.trackMatomoEvent('Artwork', 'artwork_open', 'public-key'), false);
    document.cookie = 'ml_analytics_consent=v1-allow';

    const click = f.listeners.get('click');
    click({ target: { closest(selector) {
        if (selector === 'a[href]') return { href: 'https://other.example.test/private?email=x#hash', hasAttribute: () => false };
        return null;
    } } });
    assert.deepEqual(window._paq.at(-1), ['trackLink', 'https://other.example.test', 'link']);
    stop();
    assert.equal(f.listeners.size, 0);
    assert.ok(!commands().includes('disableHeartBeatTimer'));
    assert.equal(tracker.trackMatomoEvent('Contact', 'contact_submit_success'), false);

    window.location = new URL(`${origin}/contact?private=1`);
    tracker.initializeMatomoTracking(f.root);
    assert.equal(f.scripts.length, 1);
    assert.equal(commands().filter(command => command === 'trackPageView').length, 0);
    assert.equal(f.listeners.size, 5);
    f.configure(null);
    tracker.initializeMatomoTracking(f.root);
    assert.equal(f.listeners.size, 0);
    assert.equal(tracker.trackMatomoEvent('Contact', 'contact_submit_success'), false);
    f.configure('https://other-analytics.example.test', '8');
    tracker.initializeMatomoTracking(f.root);
    assert.equal(f.scripts.length, 1);
    assert.equal(commands().filter(command => command === 'trackPageView').length, 0);
});


test('requires a current explicit consent choice and counts only opened exhibitions', async (t) => {
    const f = fixture(t);
    const tracker = await import('../../resources/js/matomo.js?choice');
    f.configure('https://analytics.example.test/matomo');
    for (const cookie of ['', 'ml_analytics_consent=v1-deny', 'ml_analytics_consent=invalid']) {
        document.cookie = cookie;
        tracker.initializeMatomoTracking(f.root);
        assert.equal(f.scripts.length, 0);
        assert.equal(tracker.trackMatomoEvent('Artwork', 'artwork_open', 'public-key'), false);
    }
    document.cookie = 'ml_analytics_consent=v1-allow';
    const stop = tracker.initializeMatomoTracking(f.root);
    const target = { open: false, dataset: { matomoEventOpen: 'exhibition_open', matomoEventCategory: 'Journal', matomoEventName: 'exhibition:7' } };
    const before = window._paq.length;
    f.listeners.get('toggle')({ target });
    assert.equal(window._paq.length, before);
    target.open = true;
    f.listeners.get('toggle')({ target });
    assert.deepEqual(window._paq.at(-1), ['trackEvent', 'Journal', 'exhibition_open', 'exhibition:7']);
    document.cookie = 'ml_analytics_consent=v1-deny';
    assert.equal(tracker.trackMatomoEvent('Artwork', 'artwork_open', 'public-key'), false);
    stop();
    assert.equal(f.listeners.size, 0);
});
