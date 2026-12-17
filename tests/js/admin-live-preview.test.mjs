import test from 'node:test';
import assert from 'node:assert/strict';
import { previewRefreshTarget } from '../../resources/js/admin-live-preview.js';

const origin = 'https://artist.example';
const target = (detail, current) => previewRefreshTarget(detail, origin + current, origin);

test('ordinary mutations retain the viewed document; explicit focus remains supported', () => {
    assert.equal(target({}, '/preview/gallery#work'), undefined);
    assert.equal(target({ url: '/preview/journal-stage/42/AbC' }, '/preview/gallery'), '/preview/journal-stage/42/AbC');
});

test('an unpublished entry falls back only when that entry is being viewed', () => {
    const detail = { invalidatedUrls: ['/preview/journal/12'], replacementUrl: '/preview/journal' };
    assert.equal(target(detail, '/preview/journal/12?language=de&_appearance=123#content'), '/preview/journal');
    assert.equal(target(detail, '/preview/journal/13'), undefined);
    assert.equal(target(detail, '/preview/journal-stage/42/AbC'), undefined);
    assert.equal(target(detail, '/preview/journal'), undefined);
});

test('page identity changes preserve a renamed detail path and the viewed fragment', () => {
    const detail = { routeChanges: [{ from: '/preview/old', to: '/preview/new', descendants: true, preserveSuffix: true }] };
    assert.equal(target(detail, '/preview/old/12?language=de#content'), origin + '/preview/new/12?language=de#content');
    assert.equal(target(detail, '/preview/old/'), origin + '/preview/new');
    assert.equal(target(detail, '/preview/older/12'), undefined);
});

test('removed pages fall back without redirecting unrelated pages or all of Preview', () => {
    const detail = { routeChanges: [{ from: '/preview/old', to: '/preview', descendants: true }] };
    assert.equal(target(detail, '/preview/old/12'), origin + '/preview');
    assert.equal(target(detail, '/preview/other'), undefined);
    assert.equal(target({ routeChanges: [{ from: '/preview', to: '/preview/other', descendants: true }] }, '/preview/journal'), undefined);
});

test('a removed private draft or Artwork detail does not invalidate another private draft', () => {
    const detail = { routeChanges: [{ from: '/preview/gallery-stage/42/AbC', to: '/preview/gallery' }, { from: '/preview/artworks/old', to: '/preview/artworks/new', preserveSuffix: true }] };
    assert.equal(target(detail, '/preview/gallery-stage/42/AbC?_appearance=123'), origin + '/preview/gallery');
    assert.equal(target(detail, '/preview/gallery-stage/42/Def'), undefined);
    assert.equal(target(detail, '/preview/artworks/old?language=en'), origin + '/preview/artworks/new?language=en');
});

test('route identity is origin scoped', () => {
    assert.equal(target({ invalidatedUrls: ['https://foreign.example/preview/journal/12'], replacementUrl: '/preview/journal' }, '/preview/journal/12'), undefined);
});
