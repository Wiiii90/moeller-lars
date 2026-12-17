<?php

use App\Domain\Analytics\BrowserVisitorExclusion;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

it('recognizes only the literal browser-local visitor exclusion marker', function (?string $value, bool $enabled): void {
    $cookies = $value === null ? [] : [BrowserVisitorExclusion::COOKIE_NAME => $value];

    expect(BrowserVisitorExclusion::enabled(Request::create('/', 'GET', [], $cookies)))->toBe($enabled);
})->with([
    'absent' => [null, false],
    'enabled' => ['1', true],
    'disabled' => ['0', false],
    'unexpected' => ['true', false],
]);

it('sets and expires the same host-only secure visitor exclusion cookie', function (): void {
    $before = time();
    $enabled = BrowserVisitorExclusion::responseCookie(true);
    $disabled = BrowserVisitorExclusion::responseCookie(false);

    expect($enabled->getValue())->toBe('1')
        ->and($enabled->getExpiresTime())->toBeGreaterThanOrEqual($before + 365 * 86400)
        ->and($enabled->getExpiresTime())->toBeLessThanOrEqual(time() + 365 * 86400)
        ->and($disabled->isCleared())->toBeTrue();

    foreach ([$enabled, $disabled] as $cookie) {
        expect($cookie->getName())->toBe(BrowserVisitorExclusion::COOKIE_NAME)
            ->and($cookie->getPath())->toBe('/')
            ->and($cookie->getDomain())->toBeNull()
            ->and($cookie->isSecure())->toBeTrue()
            ->and($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->getSameSite())->toBe(Cookie::SAMESITE_LAX);
    }
});
