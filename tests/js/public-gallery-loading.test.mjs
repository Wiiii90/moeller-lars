import test from 'node:test';
import assert from 'node:assert/strict';
import { adjacentCaptionFit, initializeGalleryImageLoading } from '../../resources/js/public-gallery-loading.js';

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

function artworkDetailFixture({ complete = false, naturalWidth = 0, decode } = {}) {
    const image = Object.assign(new EventTarget(), {
        src: '/media/detail', complete, naturalWidth,
        dataset: { artworkImageState: 'pending' },
        matches: selector => selector === '.artwork-detail__image',
        closest: () => null,
        ...(decode ? { decode } : {}),
    });
    const root = {
        querySelector: selector => selector === '.artwork-detail__media-stage :is(.artwork-detail__image, .artwork-detail__video)' ? image : null,
        querySelectorAll: () => [],
    };
    return { image, root };
}

test('Artwork detail waits for decoding and ignores completion after disposal', async () => {
    const previousDocument = globalThis.document;
    globalThis.document = { querySelectorAll: () => [] };
    try {
        let finish;
        const { image, root } = artworkDetailFixture({
            decode: () => new Promise(resolve => { finish = resolve; }),
        });
        const dispose = initializeGalleryImageLoading(root);
        image.naturalWidth = 960;
        image.dispatchEvent(new Event('load'));
        assert.equal(image.dataset.artworkImageState, 'pending');
        finish();
        await Promise.resolve();
        assert.equal(image.dataset.artworkImageState, 'ready');

        image.dataset.artworkImageState = 'pending';
        image.dispatchEvent(new Event('load'));
        dispose();
        finish();
        await Promise.resolve();
        image.dispatchEvent(new Event('error'));
        assert.equal(image.dataset.artworkImageState, 'pending');
    } finally {
        if (previousDocument === undefined) delete globalThis.document;
        else globalThis.document = previousDocument;
    }
});

test('Artwork detail recognizes cached success and genuine failure', () => {
    const previousDocument = globalThis.document;
    globalThis.document = { querySelectorAll: () => [] };
    try {
        const cached = artworkDetailFixture({ complete: true, naturalWidth: 960 });
        const disposeCached = initializeGalleryImageLoading(cached.root);
        assert.equal(cached.image.dataset.artworkImageState, 'ready');
        disposeCached();

        const broken = artworkDetailFixture({ complete: true });
        const disposeBroken = initializeGalleryImageLoading(broken.root);
        assert.equal(broken.image.dataset.artworkImageState, 'error');
        disposeBroken();

        const pending = artworkDetailFixture();
        const disposePending = initializeGalleryImageLoading(pending.root);
        assert.equal(pending.image.dataset.artworkImageState, 'pending');
        pending.image.dispatchEvent(new Event('error'));
        assert.equal(pending.image.dataset.artworkImageState, 'error');
        disposePending();
    } finally {
        if (previousDocument === undefined) delete globalThis.document;
        else globalThis.document = previousDocument;
    }
});


test('Adjacent Artwork captions depend on reading area proportions rather than absolute viewport height', () => {
    // The short desktop window now qualifies even though its height exceeds
    // the former 32rem viewport cutoff.
    assert.deepEqual(adjacentCaptionFit(1100, 466, 1, 16), {
        imageWidth: 466, captionWidth: 256,
    });
    assert.ok(adjacentCaptionFit(650, 310, .6, 16));
    assert.ok(adjacentCaptionFit(650, 310, 2, 16));
    assert.ok(adjacentCaptionFit(800, 500, 1, 16));
    assert.equal(adjacentCaptionFit(799, 500, 1, 16), null);
    assert.equal(adjacentCaptionFit(1100, 820, 1, 16), null);
    assert.equal(adjacentCaptionFit(370, 720, .6, 16), null);
    assert.equal(adjacentCaptionFit(300, 150, 1, 16), null);
    assert.equal(adjacentCaptionFit(650, 0, 1, 16), null);
});
