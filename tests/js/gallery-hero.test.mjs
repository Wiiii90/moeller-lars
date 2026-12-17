import test from 'node:test';
import assert from 'node:assert/strict';
import { adjacentHeroIndex, initializeGalleryHero } from '../../resources/js/gallery-hero.js';
import { adminGalleryHeroStage } from '../../resources/js/gallery-hero-stage.js';

test('Hero artwork navigation wraps within the resolved group in both directions', () => {
    assert.equal(adjacentHeroIndex(0, 1, 3), 1);
    assert.equal(adjacentHeroIndex(2, 1, 3), 0);
    assert.equal(adjacentHeroIndex(0, -1, 3), 2);
    assert.equal(adjacentHeroIndex(1, -1, 3), 0);
    assert.equal(adjacentHeroIndex(0, -1, 2), 1);
});

test('Hero navigation rejects invalid group indices and directions', () => {
    assert.throws(() => adjacentHeroIndex(0, 1, 0), RangeError);
    assert.throws(() => adjacentHeroIndex(3, 1, 3), RangeError);
    assert.throws(() => adjacentHeroIndex(0, 0, 3), RangeError);
    assert.throws(() => adjacentHeroIndex(-1, -1, 3), RangeError);
});

test('Hero navigation switches once, signals shared playback after the switch, restores focus and disposes its handler', () => {
    let click;
    const playbackChanges = [];
    let changes = 0;
    const slides = [{ hidden: false }, { hidden: true }, { hidden: true }];
    const control = { dataset: { galleryHeroDirection: 'next' } };
    const group = {
        contains: button => button === control,
        querySelectorAll: selector => {
            assert.equal(selector, ':scope > [data-gallery-hero-slide]');
            return slides;
        },
        hasAttribute: () => false,
        addEventListener(type, handler) {
            assert.equal(type, 'click');
            click = handler;
        },
        removeEventListener(type, handler) {
            assert.equal(type, 'click');
            assert.equal(handler, click);
            click = null;
        },
        dispatchEvent(event) {
            if (event.type === 'public:video-context-change') {
                assert.equal(event.bubbles, true);
                playbackChanges.push(slides.findIndex(slide => !slide.hidden));
            } else {
                assert.equal(event.type, 'gallery-hero-change');
                changes += 1;
            }
        },
    };
    const root = {
        querySelectorAll(selector) {
            assert.equal(selector, '[data-gallery-hero]');
            return [group];
        },
    };
    const focused = [];
    slides.forEach((slide, index) => {
        slide.querySelector = selector => ({
            focus() {
                assert.equal(selector, '[data-gallery-hero-direction="' + control.dataset.galleryHeroDirection + '"]');
                focused.push(index);
            },
        });
    });
    const seen = [];
    const dispose = initializeGalleryHero(root, change => {
        seen.push(slides.findIndex(s => !s.hidden));
        change();
        seen.push(slides.findIndex(s => !s.hidden));
    });
    for (let index = 0; index < 3; index += 1) {
        click({ target: { closest: () => control } });
        assert.equal(slides.filter(slide => !slide.hidden).length, 1);
    }
    control.dataset.galleryHeroDirection = 'previous';
    click({ target: { closest: () => control } });
    assert.deepEqual(seen, [0, 1, 1, 2, 2, 0, 0, 2]);
    assert.deepEqual(focused, [1, 2, 0, 2]);
    assert.deepEqual(playbackChanges, [1, 2, 0, 2]);
    assert.equal(changes, 4);
    dispose();
    assert.equal(click, null);
});

test('Hero Stage simulation crosses a short UTC month without changing authored candidates or weights', () => {
    const rows = [
        { id: 'artwork:1', visual_key: 'media:1', weight: 6000 },
        { id: 'media:2', visual_key: 'media:2', weight: 4000 },
        { id: 'artwork:3', visual_key: 'media:3', weight: 0 },
        { id: 'artwork:4', visual_key: 'media:4', weight: 0, eligible: false },
    ];
    const original = JSON.parse(JSON.stringify(rows));
    const stage = adminGalleryHeroStage({
        rows,
        currentId: 'artwork:1',
        strategy: 'sequential',
        rotationCount: 1,
        rotationUnit: 'months',
        rotationStartedAt: '2027-01-31T12:00:00Z',
        sampledAt: '2027-02-27T12:00:00Z',
        nextRotationAt: '2027-02-28T12:00:00Z',
    });
    assert.equal(stage.activeId, 'artwork:1');
    stage.tick();
    assert.equal(stage.activeId, 'media:2');
    assert.equal(stage.nextAt.toISOString(), '2027-03-31T12:00:00.000Z');
    for (let day = 0; day < 30; day += 1) stage.tick();
    assert.equal(stage.activeId, 'media:2');
    stage.tick();
    assert.equal(stage.activeId, 'artwork:3');
    assert.equal(stage.nextAt.toISOString(), '2027-04-30T12:00:00.000Z');
    assert.deepEqual(rows, original);
    assert.deepEqual(stage.rows.map(row => row.id), ['artwork:1', 'media:2', 'artwork:3']);
});

test('Hero Stage random simulation excludes every reference to the current visual without changing the configured chances', () => {
    const stage = adminGalleryHeroStage({
        rows: [
            { id: 'artwork:1', visual_key: 'media:1', weight: 6000 },
            { id: 'media:1', visual_key: 'media:1', weight: 3000 },
            { id: 'artwork:2', visual_key: 'media:2', weight: 1000 },
        ],
        currentId: 'artwork:1',
        strategy: 'random',
        sampledAt: '2027-01-31T12:00:00Z',
    });
    assert.equal(stage.randomAvailable, true);
    assert.equal(stage.nextChance('artwork:1'), '0.00%');
    assert.equal(stage.nextChance('media:1'), '0.00%');
    assert.equal(stage.nextChance('artwork:2'), '100.00%');
    // The only allowed visual must win regardless of the random draw.
    stage.tick();
    assert.equal(stage.activeId, 'artwork:2');
    assert.deepEqual(stage.rows.map(row => row.weight), [6000, 3000, 1000]);
});
