<?php

namespace App\Http\Middleware;

use App\Domain\Analytics\BrowserInteractionConsent;
use App\Domain\Analytics\BrowserVisitorExclusion;
use App\Domain\Analytics\MatomoConfiguration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public const STYLE_NONCE_ATTRIBUTE = 'public_csp_style_nonce';

    public const MATOMO_TRACKING_ATTRIBUTE = 'public_matomo_tracking';

    public const MATOMO_PREFERENCE_ATTRIBUTE = 'public_matomo_preference';

    public function __construct(private readonly MatomoConfiguration $matomo) {}

    public function handle(Request $request, Closure $next): Response
    {
        $pulsePath = trim((string) config('pulse.path', 'pulse'), '/');
        $isAdminRequest = $request->is('admin', 'admin/*');
        $isAuthenticationRequest = $request->is('admin/login', 'admin/password-reset/*', 'admin/invitations/accept');
        $isPulseRequest = $pulsePath !== '' && $request->is($pulsePath, $pulsePath.'/*');
        $isPublicRequest = $isAdminRequest === false && $isPulseRequest === false;
        $isArtistPreviewRequest = $request->is('preview', 'preview/*');
        $styleNonce = null;
        $tracking = null;

        if ($isPublicRequest) {
            $styleNonce = base64_encode(random_bytes(18));
            $request->attributes->set(self::STYLE_NONCE_ATTRIBUTE, $styleNonce);
            $eligible = $isArtistPreviewRequest || BrowserVisitorExclusion::enabled($request)
                ? null
                : $this->matomo->browserTracking();
            $tracking = BrowserInteractionConsent::choice($request) === BrowserInteractionConsent::ALLOW ? $eligible : null;
            $request->attributes->set(self::MATOMO_PREFERENCE_ATTRIBUTE, $eligible !== null);
            $request->attributes->set(self::MATOMO_TRACKING_ATTRIBUTE, $tracking);
        }

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', $isArtistPreviewRequest ? 'SAMEORIGIN' : 'DENY');
        $response->headers->set('Referrer-Policy', $tracking !== null ? 'strict-origin' : 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($isAuthenticationRequest) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        // Public content and media reserve text/data mining rights, independently of CSP.
        if ($isPublicRequest && ! $isArtistPreviewRequest) {
            $response->headers->set('tdm-reservation', '1');
        }

        if ($isPulseRequest) {
            $response->headers->set('Content-Security-Policy', $this->pulseContentSecurityPolicy());
        } elseif ($isPublicRequest) {
            $response->headers->set('Content-Security-Policy', $this->publicContentSecurityPolicy($styleNonce, $isArtistPreviewRequest, $tracking));
        }

        return $response;
    }

    private function pulseContentSecurityPolicy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net",
            "img-src 'self' data:",
            "font-src 'self' data: https://fonts.bunny.net",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'none'",
            "form-action 'self'",
        ]).';';
    }

    /** @param array{base_url:string,site_id:int,origin:string}|null $tracking */
    private function publicContentSecurityPolicy(string $styleNonce, bool $allowSameOriginFraming, ?array $tracking): string
    {
        $scriptSources = ["'self'", "'nonce-{$styleNonce}'"];
        $styleSources = ["'self'", "'nonce-{$styleNonce}'"];
        $connectSources = ["'self'"];
        $imageSources = ["'self'", 'data:'];
        // Interactive Exhibition tiles are requested only after opening the map dialog.
        $imageSources[] = 'https://tile.openstreetmap.org';

        if ($tracking !== null) {
            $origin = $tracking['origin'];
            $scriptSources[] = $origin;
            $connectSources[] = $origin;
            $imageSources[] = $origin;
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $scriptSources),
            'style-src '.implode(' ', $styleSources),
            'img-src '.implode(' ', $imageSources),
            "font-src 'self' data:",
            'connect-src '.implode(' ', $connectSources),
            "frame-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            'frame-ancestors '.($allowSameOriginFraming ? "'self'" : "'none'"),
            "form-action 'self'",
        ]).';';
    }
}
