<?php

use App\Domain\Media\PublicMedia;
use App\Http\Middleware\SecurityHeaders;
use App\Models\CustomPageSetting;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Symfony\Component\HttpFoundation\Response;

it('uses a Pulse-specific CSP without weakening the public CSP', function (): void {
    $middleware = app(SecurityHeaders::class);

    $pulseResponse = $middleware->handle(
        Request::create('/pulse', 'GET'),
        static fn (): Response => new Response('ok'),
    );

    $pulseCsp = $pulseResponse->headers->get('Content-Security-Policy');

    expect($pulseCsp)
        ->toContain("script-src 'self' 'unsafe-inline' 'unsafe-eval'")
        ->toContain("style-src 'self' 'unsafe-inline' https://fonts.bunny.net")
        ->toContain("font-src 'self' data: https://fonts.bunny.net")
        ->toContain("connect-src 'self'")
        ->toContain("frame-ancestors 'none'");

    $publicRequest = Request::create('/', 'GET');
    $publicResponse = $middleware->handle(
        $publicRequest,
        static fn (): Response => new Response('ok'),
    );

    $publicCsp = $publicResponse->headers->get('Content-Security-Policy');
    $nonce = $publicRequest->attributes->get(SecurityHeaders::STYLE_NONCE_ATTRIBUTE);

    expect($nonce)->toBeString()->not->toBe('')
        ->and($publicCsp)
        ->toContain("script-src 'self'")
        ->toContain("style-src 'self' 'nonce-{$nonce}'")
        ->not->toContain("'unsafe-inline'")
        ->not->toContain("'unsafe-eval'");
});

it('enforces non-frameable public pages and same-origin administrator Preview with fresh strict CSP nonces', function (): void {
    $public = $this->get('/')
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY');
    $publicCsp = (string) $public->headers->get('Content-Security-Policy');

    expect($publicCsp)
        ->toContain("frame-ancestors 'none'")
        ->not->toContain("'unsafe-inline'")
        ->not->toContain("'unsafe-eval'");

    $this->get('/preview')->assertNotFound();
    $this->actingAs(User::factory()->create(), 'web')
        ->get('/preview')
        ->assertNotFound();

    $admin = User::factory()->admin()->create();
    $preview = $this->actingAs($admin, 'web')
        ->get('/preview')
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    $previewCsp = (string) $preview->headers->get('Content-Security-Policy');

    expect($previewCsp)
        ->toContain("frame-ancestors 'self'")
        ->not->toContain("'unsafe-inline'")
        ->not->toContain("'unsafe-eval'");

    $publicNonceMatch = preg_match("/style-src 'self' 'nonce-([^']+)'/", $publicCsp, $publicNonce);
    $previewNonceMatch = preg_match("/style-src 'self' 'nonce-([^']+)'/", $previewCsp, $previewNonce);

    expect($publicNonceMatch)->toBe(1)
        ->and($previewNonceMatch)->toBe(1)
        ->and($previewNonce[1])->not->toBe($publicNonce[1])
        ->and($previewCsp)->toContain("'nonce-{$previewNonce[1]}'")
        ->and((string) $preview->getContent())->toContain('nonce="'.$previewNonce[1].'"');
});

it('emits TDM rights reservation for public HTML and media without affecting admin CSP', function (): void {
    $middleware = app(SecurityHeaders::class);
    foreach (['/', '/artworks/example', '/media/original/9', '/media/variant/9'] as $path) {
        $response = $middleware->handle(Request::create($path, 'GET'), static fn (): Response => new Response('ok'));
        expect($response->headers->get('tdm-reservation'))->toBe('1');
    }
    foreach (['/admin', '/pulse', '/preview/artworks/example'] as $path) {
        $response = $middleware->handle(Request::create($path, 'GET'), static fn (): Response => new Response('ok'));
        expect($response->headers->has('tdm-reservation'))->toBeFalse();
    }
});

it('serves the public CSP-safe Livewire script without changing the Admin runtime configuration', function (bool $debug): void {
    config()->set('app.debug', $debug);
    $before = config('livewire.csp_safe', false);

    $response = $this->get(route('public.livewire.csp'));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('javascript')
        ->and(config('livewire.csp_safe', false))->toBe($before);
})->with([true, false]);

it('renders 50 percent Custom Page image size as CSP-authorized rules in Blade', function (): void {
    $asset = new MediaAsset;
    $asset->setRawAttributes(['id' => 140, 'state' => 'available'], true);
    $variant = new MediaVariant;
    $variant->setRawAttributes(['id' => 240], true);

    $media = Mockery::mock(PublicMedia::class);
    $media->shouldReceive('thumbnailVariantForAsset')->once()->with($asset)->andReturn($variant);
    $media->shouldReceive('variantUrl')->once()->with($variant)->andReturn('/media/variants/240');

    $blocks = [[
        'type' => 'image',
        'published' => true,
        'media_asset_id' => 140,
        'image_decorative' => true,
        'image_scale_percent' => 50,
    ]];
    $assets = collect([140 => $asset]);
    $componentSettings = new CustomPageSetting;
    $label = 'Image scaling test';
    $isHome = false;
    $isPreview = false;
    request()->attributes->set(SecurityHeaders::STYLE_NONCE_ATTRIBUTE, 'image-size-test-nonce');

    $rendered = Blade::render(
        "@include('pages.partials.component-sequence') @stack('public-component-styles')",
        compact('blocks', 'assets', 'media', 'componentSettings', 'label', 'isHome', 'isPreview'),
    );

    expect($rendered)->toContain('id="custom-page-image-0"')
        ->toContain('<style nonce="image-size-test-nonce">')
        ->toContain('--custom-page-image-width: 14rem;')
        ->not->toContain('--custom-page-image-width-narrow: 10rem;')
        ->not->toContain('style="--custom-page-image-width');
});

it('grants a single validated tracking origin only for an explicitly eligible public document', function (): void {
    config([
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.reporting_enabled' => true,
        'analytics.matomo.base_url' => 'https://analytics.example.test:8443/matomo',
        'analytics.matomo.site_id' => 7,
        'analytics.matomo.event_site_id' => 8,
    ]);
    $this->get('/')->assertOk()->assertDontSee('data-matomo-tracking', false)
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $this->withUnencryptedCookie('ml_analytics_consent', 'v1-deny')->get('/')->assertOk()->assertDontSee('data-matomo-tracking', false);
    $this->withUnencryptedCookie('ml_analytics_consent', 'invalid')->get('/')->assertOk()->assertDontSee('data-matomo-tracking', false);
    $public = $this->withUnencryptedCookie('ml_analytics_consent', 'v1-allow')->get('/')->assertOk()
        ->assertSee('data-matomo-tracking', false)
        ->assertSee('data-matomo-site-id="8"', false)
        ->assertHeader('Referrer-Policy', 'strict-origin');
    $csp = (string) $public->headers->get('Content-Security-Policy');
    expect(substr_count($csp, 'https://analytics.example.test:8443'))->toBe(3)
        ->and($csp)->not->toContain("'unsafe-inline'")->not->toContain("'unsafe-eval'");
    config(['analytics.matomo.event_site_id' => 7]);
    $this->get('/')->assertOk()->assertDontSee('data-matomo-tracking', false);
    config(['analytics.matomo.event_site_id' => 8]);
    $excluded = $this->withUnencryptedCookie('ml_analytics_exclude', '1')
        ->get('/')->assertOk()->assertDontSee('data-matomo-tracking', false);
    expect((string) $excluded->headers->get('Content-Security-Policy'))->not->toContain('analytics.example.test');
    $this->withUnencryptedCookie('ml_analytics_exclude', '10')
        ->get('/')->assertOk()->assertSee('data-matomo-tracking', false);
    $preview = $this->actingAs(User::factory()->admin()->create(), 'web')
        ->get('/preview')->assertOk()->assertDontSee('data-matomo-tracking', false);
    expect((string) $preview->headers->get('Content-Security-Policy'))
        ->not->toContain('analytics.example.test')
        ->toContain("frame-ancestors 'self'");
});

it('degrades malformed enabled tracking to the strict non-tracking public response', function (?string $url, int $siteId): void {
    config([
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.base_url' => $url,
        'analytics.matomo.site_id' => $siteId,
        'analytics.matomo.event_site_id' => 8,
    ]);
    $response = $this->withUnencryptedCookie('ml_analytics_consent', 'v1-allow')->get('/')->assertOk()->assertDontSee('data-matomo-tracking', false);
    $csp = (string) $response->headers->get('Content-Security-Policy');
    expect($csp)->not->toContain('analytics.example.test')
        ->not->toContain("'unsafe-inline'")
        ->not->toContain("'unsafe-eval'")
        ->toContain("connect-src 'self'");
})->with([
    'missing URL' => [null, 1],
    'insecure URL' => ['http://analytics.example.test', 1],
    'credentials' => ['https://private:secret@analytics.example.test', 1],
    'query' => ['https://analytics.example.test?token=private', 1],
    'fragment' => ['https://analytics.example.test#private', 1],
    'invalid site' => ['https://analytics.example.test', 0],
]);

it('persists an explicit interaction choice and rejects external redirect targets', function (): void {
    $this->post('/analytics-preference', ['choice' => 'allow', 'return_path' => '/'])->assertStatus(303)->assertPlainCookie('ml_analytics_consent', 'v1-allow');
    $this->post('/analytics-preference', ['choice' => 'deny', 'return_path' => '/'])->assertStatus(303)->assertPlainCookie('ml_analytics_consent', 'v1-deny');
    $this->post('/analytics-preference', ['choice' => 'allow', 'return_path' => '//example.test'])->assertSessionHasErrors('return_path');
});
