import test from 'node:test';
import assert from 'node:assert/strict';
import { BOOT_PHASES, isAdminDestination, isLoginRequest, hasAdminRedirect } from '../../resources/js/admin-auth-boot.js';

test('startup follows only a same-origin protected admin redirect', () => {
    const current = 'https://example.test/admin/login';
    for (const target of ['/admin', '/admin/dashboard', '/admin/pages?tab=all']) {
        assert.equal(isAdminDestination(target, current), true, target);
    }
    for (const target of ['/admin/login', '/admin/login/', '/admin/password-reset/request',
        '/administrator', '/', 'https://other.test/admin/dashboard', 'javascript:alert(1)', null, undefined, '']) {
        assert.equal(isAdminDestination(target, current), false, target);
    }
});

test('startup is limited to authentication actions in the native simple layout', () => {
    const request = (name, simple) => ({
        messages: new Set([{
            component: { el: { closest: () => simple ? {} : null } },
            actions: new Set([{ name }]),
        }]),
    });
    assert.equal(isLoginRequest(request('authenticate', true)), true);
    assert.equal(isLoginRequest(request('authenticate', false)), false);
    assert.equal(isLoginRequest(request('request', true)), false);
    assert.equal(isLoginRequest(request('resetPassword', true)), false);
    assert.equal(isLoginRequest(request('callMountedAction', false)), false);
    assert.equal(isLoginRequest({}), false);
    assert.deepEqual(Object.values(BOOT_PHASES), [1, 2, 3, 4]);
});

test('native authentication response preserves pending presentation only for protected redirects', () => {
    const current = 'https://example.test/admin/login';
    const response = redirect => ({ components: [{ effects: { redirect } }] });
    assert.equal(hasAdminRedirect(response('/admin/dashboard'), current), true);
    for (const url of ['/admin/login', '/admin/password-reset/request', '/home', 'https://other.test/admin', null]) {
        assert.equal(hasAdminRedirect(response(url), current), false);
    }
    assert.equal(hasAdminRedirect({ components: [{ effects: { errors: ['Invalid credentials'] } }] }, current), false);
    assert.equal(hasAdminRedirect(null, current), false);
});
