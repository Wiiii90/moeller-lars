import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

const patch = readFileSync(
    new URL('../../scripts/patch-filament-scroll-lock.php', import.meta.url),
    'utf8',
);
const source = patch.split("$template = <<<'JS'\n")[1]?.split('\nJS;')[0];

assert.ok(source?.endsWith(',__NEXT_DECLARATION__='), 'Versioned replacement source must exist');

function modalLock({ height, viewportHeight, scrollY = 0, scrollX = 0, rootStyle = {}, bodyStyle = {} }) {
    const originalRoot = { overflow: '', overflowX: '', overflowY: '', minHeight: '', ...rootStyle };
    const originalBody = { position: '', top: '', left: '', width: '', ...bodyStyle };
    const root = { style: { ...originalRoot }, scrollHeight: height, clientHeight: viewportHeight };
    const body = { style: { ...originalBody } };
    const listeners = new Map();
    const window = {
        scrollX,
        scrollY,
        addEventListener(name, listener) { listeners.set(name, listener); },
        removeEventListener(name, listener) {
            if (listeners.get(name) === listener) listeners.delete(name);
        },
        scrollTo({ left, top }) { this.scrollX = left; this.scrollY = top; },
    };
    const environment = { document: { documentElement: root, body }, window };
    const sourceWithoutNextDeclaration = source.slice(0, -',__NEXT_DECLARATION__='.length);
    const { acquire, release } = runInNewContext(
        `${sourceWithoutNextDeclaration}; ({ acquire: __ACQUIRE_SCROLL__, release: __RELEASE_SCROLL__ })`,
        environment,
    );

    return { acquire, release, root, body, window, listeners, originalRoot, originalBody };
}

test('long pages retain their native scrollbar and frozen scroll position', () => {
    const state = modalLock({ height: 2400, viewportHeight: 800, scrollY: 560 });
    state.acquire();
    assert.equal(state.root.style.overflowY, 'scroll');
    assert.equal(state.root.style.minHeight, '2400px');
    assert.equal(state.body.style.position, 'fixed');
    assert.equal(state.body.style.top, '-560px');

    state.window.scrollY = 640;
    state.listeners.get('scroll')();
    assert.equal(state.window.scrollY, 560);

    state.release();
    assert.deepEqual(state.root.style, state.originalRoot);
    assert.deepEqual(state.body.style, state.originalBody);
    assert.equal(state.listeners.size, 0);
    assert.equal(state.window.scrollY, 560);
});

test('short pages do not gain a native scrollbar or reserved gutter', () => {
    const state = modalLock({ height: 800, viewportHeight: 800 });
    state.acquire();
    // This fixture uses plain style objects, not CSSStyleDeclaration: the
    // overflow shorthand does not populate overflowY here as it does in a DOM.
    assert.equal(state.root.style.overflow, 'hidden');
    assert.equal(state.root.style.minHeight, '');
    assert.equal(state.body.style.position, '');
    assert.equal(state.listeners.size, 0);
    state.release();
    assert.deepEqual(state.root.style, state.originalRoot);
    assert.deepEqual(state.body.style, state.originalBody);
    assert.equal(state.listeners.size, 0);
    assert.equal(state.window.scrollY, 0);
});

test('nested short-page modals keep the body in flow until final unlock', () => {
    const state = modalLock({ height: 700, viewportHeight: 800 });
    state.acquire();
    state.acquire();
    assert.equal(state.root.style.overflow, 'hidden');
    assert.deepEqual(state.body.style, state.originalBody);
    assert.equal(state.listeners.size, 0);
    state.release();
    assert.equal(state.root.style.overflow, 'hidden');
    state.release();
    assert.deepEqual(state.root.style, state.originalRoot);
    assert.deepEqual(state.body.style, state.originalBody);
});

test('nested Filament modals release the shared lock only after the last close', () => {
    const state = modalLock({ height: 2400, viewportHeight: 800, scrollY: 440 });
    state.acquire();
    state.acquire();
    state.release();
    assert.equal(state.body.style.position, 'fixed');
    assert.equal(state.listeners.size, 1);
    state.release();
    assert.deepEqual(state.body.style, state.originalBody);
    assert.equal(state.listeners.size, 0);
});

test('unmatched releases and subsequent acquisitions preserve original inline styles and scroll coordinates', () => {
    const state = modalLock({
        height: 2400,
        viewportHeight: 800,
        scrollX: 12,
        scrollY: 450,
        rootStyle: { overflow: 'auto', overflowX: 'auto', overflowY: 'scroll', minHeight: '100px' },
        bodyStyle: { position: 'relative', top: '2px', left: '3px', width: '95%' },
    });
    state.release();
    state.acquire();
    state.acquire();
    state.window.scrollX = 99;
    state.window.scrollY = 800;
    state.listeners.get('scroll')();
    assert.equal(state.window.scrollX, 12);
    assert.equal(state.window.scrollY, 450);
    state.release();
    assert.equal(state.listeners.size, 1);
    state.release();
    state.release();
    assert.deepEqual(state.root.style, state.originalRoot);
    assert.deepEqual(state.body.style, state.originalBody);
    assert.equal(state.listeners.size, 0);

    state.window.scrollY = 700;
    state.acquire();
    assert.equal(state.body.style.top, '-700px');
    state.release();
    assert.equal(state.window.scrollY, 700);
    assert.equal(state.listeners.size, 0);
});
