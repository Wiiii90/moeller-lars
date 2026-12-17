import { test } from 'node:test';
import assert from 'node:assert/strict';
import { adminScrollToTop } from '../../resources/js/admin-scroll-to-top.js';

function environment(t, { height = 800, reducedMotion = false, heading = null } = {}) {
    const calls = [];
    const document = {
        documentElement: { clientHeight: height },
        querySelector: selector => selector === '.fi-main .admin-workspace__title' ? heading : null,
    };
    const window = {
        scrollY: 0,
        scrollTo: options => calls.push(options),
        matchMedia: () => ({ matches: reducedMotion }),
    };
    const previousWindow = globalThis.window;
    const previousDocument = globalThis.document;
    globalThis.window = window;
    globalThis.document = document;
    t.after(() => {
        if (previousWindow === undefined) delete globalThis.window;
        else globalThis.window = previousWindow;
        if (previousDocument === undefined) delete globalThis.document;
        else globalThis.document = previousDocument;
    });
    return { window, document, calls };
}

test('visibility follows document scroll distance and viewport height', t => {
    const { window, document } = environment(t);
    const action = adminScrollToTop();
    action.init();
    assert.equal(action.visible, false);
    window.scrollY = 399;
    action.sync();
    assert.equal(action.visible, false);
    window.scrollY = 400;
    action.sync();
    assert.equal(action.visible, true);
    document.documentElement.clientHeight = 1000;
    action.sync();
    assert.equal(action.visible, false);
    document.documentElement.clientHeight = 200;
    window.scrollY = 159;
    action.sync();
    assert.equal(action.visible, false);
    window.scrollY = 160;
    action.sync();
    assert.equal(action.visible, true);
    window.scrollY = 0;
    action.sync();
    assert.equal(action.visible, false);
});

test('activation scrolls to the document start and moves focus without a second scroll', t => {
    const focusCalls = [];
    const heading = { hasAttribute: () => false, focus: options => focusCalls.push(options) };
    const { window, calls } = environment(t, { heading });
    const action = adminScrollToTop();
    action.returnToTop();
    assert.deepEqual(calls, []);
    window.scrollY = 600;
    action.sync();
    action.returnToTop();
    assert.equal(heading.tabIndex, -1);
    assert.deepEqual(focusCalls, [{ preventScroll: true }]);
    assert.deepEqual(calls, [{ top: 0, behavior: 'smooth' }]);
});

test('reduced motion uses an immediate document scroll', t => {
    const { window, calls } = environment(t, { reducedMotion: true });
    const action = adminScrollToTop();
    window.scrollY = 600;
    action.sync();
    action.returnToTop();
    assert.deepEqual(calls, [{ top: 0, behavior: 'instant' }]);
});
