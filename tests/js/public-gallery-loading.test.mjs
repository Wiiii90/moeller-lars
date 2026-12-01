import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeGalleryImageLoading } from '../../resources/js/public-gallery-loading.js';

function galleryFixture(images) {
    const listeners = new Map();
    return {
        root: {
            querySelectorAll: (selector) => selector === '.artwork-card__image' ? images : [],
            querySelector: (selector) => selector === '[data-gallery-infinite]' ? {} : null,
            addEventListener: (type, handler) => listeners.set(type, handler),
            dispatch: (type, target, detail = {}) => listeners.get(type)?.({ type, target, detail }),
        },
    };
}

test('Gallery uses existing native image sources and reports decoded readiness or failure', async () => {
    const previousDocument = globalThis.document;
    globalThis.document = { querySelectorAll: () => [] };
    try {
        let finish;
        const first = { src: '/media/1', complete: false, naturalWidth: 0,
            dataset: { galleryImageState: 'pending' }, decode: () => new Promise(resolve => { finish = resolve; }) };
        const second = { src: '/media/2', complete: false, naturalWidth: 0,
            dataset: { galleryImageState: 'pending' } };
        const { root } = galleryFixture([first, second]);
        const dispose = initializeGalleryImageLoading(root);
        first.complete = true;
        first.naturalWidth = 850;
        root.dispatch('load', first);
        assert.equal(first.dataset.galleryImageState, 'pending');
        finish();
        await Promise.resolve();
        assert.equal(first.dataset.galleryImageState, 'ready');
        root.dispatch('error', second);
        assert.equal(second.dataset.galleryImageState, 'error');
        assert.equal(first.src, '/media/1');
        assert.equal(second.src, '/media/2');
        dispose();
        first.dataset.galleryImageState = 'pending';
        root.dispatch('load', first);
        assert.equal(first.dataset.galleryImageState, 'pending');
    } finally {
        if (previousDocument === undefined) delete globalThis.document;
        else globalThis.document = previousDocument;
    }
});

test('appended Gallery batches enter the same image lifecycle', () => {
    const previousDocument = globalThis.document;
    globalThis.document = { querySelectorAll: () => [] };
    try {
        const image = { src: '/media/new', complete: true, naturalWidth: 960,
            dataset: { galleryImageState: 'pending' } };
        const { root } = galleryFixture([]);
        const dispose = initializeGalleryImageLoading(root);
        root.dispatch('gallery:items-appended', root, {
            elements: [{ querySelectorAll: () => [image] }],
        });
        assert.equal(image.dataset.galleryImageState, 'ready');
        dispose();
    } finally {
        if (previousDocument === undefined) delete globalThis.document;
        else globalThis.document = previousDocument;
    }
});
