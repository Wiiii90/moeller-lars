import test from 'node:test';
import assert from 'node:assert/strict';
import { headerNeedsStack } from '../../resources/js/public-header.js';

test('Inside title retains a minimum navigation rail within the measured reading width', () => {
    assert.equal(headerNeedsStack(800, 145, 24), false);
    assert.equal(headerNeedsStack(640, 320, 24), false);
    assert.equal(headerNeedsStack(560, 320, 24), true);
    assert.equal(headerNeedsStack(390, 145, 24), true);
    assert.equal(headerNeedsStack(420, 145, 24), false);
    assert.equal(headerNeedsStack(800, 540, 24), true);
});

test('narrow viewport forces the shared header stack', () => {
    assert.equal(headerNeedsStack(800, 145, 24, true), true);
    assert.equal(headerNeedsStack(800, 145, 24, false), false);
});
