<!doctype html>
@php
    $publicStyleNonce = request()->attributes->get(\App\Http\Middleware\SecurityHeaders::STYLE_NONCE_ATTRIBUTE);
    $showNavigation = $navigationVisible && ! $__env->hasSection('hide_navigation');
    $artworkHeaderDivider = trim($__env->yieldContent('artwork_header_divider', ''));
    $effectiveHeaderDivider = ! $showNavigation ? 'fine' : (in_array($artworkHeaderDivider, ['fine', 'separate'], true)
        ? $artworkHeaderDivider : $publicHeaderDivider);
    $artworkWideMenu = trim($__env->yieldContent('artwork_menu_surface_wide', '')) === '1';
    // Blade already escapes the inline title sections. Preserve that output
    // through @yield rather than encoding authored ampersands a second time.
    $pageTitle = trim($__env->yieldContent('title'));
    $siteTitle = \App\Domain\Content\PublicAppearance::DEFAULT_HEADER_TEXT;
    $matomoTracking = $isPreview ? null : request()->attributes->get(\App\Http\Middleware\SecurityHeaders::MATOMO_TRACKING_ATTRIBUTE);
@endphp
{{-- Render the Footer before the head so Rich Text can register its nonce-authorized styles. --}}
@section('public-site-footer')
    @if ($footerSettings !== null)
        <x-public.site-footer :settings="$footerSettings" :preview="$isPreview" />
    @endif
@endsection
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>@if ($pageTitle !== '' && $pageTitle !== e($siteTitle))@yield('title') - @endif{{ $siteTitle }}</title>
        <meta name="description" content="{{ trim($__env->yieldContent('meta_description', 'Lars Möller — artist')) }}">
        <link rel="canonical" href="{{ trim($__env->yieldContent('canonical', app(\App\Domain\Content\CanonicalUrl::class)->current())) }}">
        @if ($isPreview)
            <meta name="robots" content="noindex,nofollow,noarchive">
        @endif
        @if ($faviconVariant !== null)
            <link rel="icon" href="{{ app(\App\Domain\Media\PublicMedia::class)->variantUrl($faviconVariant) }}" type="{{ $faviconVariant->mime_type }}">
        @endif
        {{-- All public CSS is bundled in the single app.js Vite entry. --}}
        @vite('resources/js/app.js')
        {{-- Navigation uses Livewire's established document-swap runtime, not a
             second router. Nonces keep the public policy strict. --}}
        @livewireStyles(['nonce' => $publicStyleNonce])
        <meta data-public-layout
            data-public-layout-frame-style="{{ $publicFrameStyle }}"
            data-public-layout-menu-alignment="{{ $publicMenuAlignment }}"
            data-public-layout-background="{{ $publicBackgroundCss ?? '' }}"
            data-public-layout-menu-background="{{ $publicMenuBackgroundCss ?? '' }}"
            data-public-layout-content-background="{{ $publicContentBackgroundCss ?? '' }}"
            data-public-layout-scrollbar-width="{{ $publicScrollbarCss['width'] }}"
            data-public-layout-scrollbar-color="{{ $publicScrollbarCss['color'] }}"
            data-public-layout-scrollbar-variant="{{ $publicScrollbarCss['variant'] }}"
            data-public-layout-scrollbar-arrows="{{ $publicScrollbarCss['arrows'] ? '1' : '0' }}"
            data-public-layout-scrollbar-thumb="{{ $publicScrollbarCss['thumb'] }}"
            data-public-layout-scrollbar-track="{{ $publicScrollbarCss['track'] }}"
            data-public-layout-shell="{{ $publicLayoutCss['shell'] }}"
            data-public-layout-art="{{ $publicLayoutCss['art'] }}"
            data-public-layout-padding="{{ $publicLayoutCss['padding'] }}"
            data-public-layout-padding-ratio="{{ $publicLayoutCss['paddingRatio'] }}"
            data-public-layout-title-color="{{ $publicHeaderColor ?? '' }}"
            data-public-layout-title-gradient="{{ $publicHeaderGradientCss ?? '' }}"
            data-public-layout-title-size="{{ $publicHeaderSize }}"
            data-public-layout-title-min-size="{{ $publicHeaderMinSize }}"
            data-public-layout-divider-mode="{{ $effectiveHeaderDivider }}"
            data-public-layout-artwork-wide-menu="{{ $artworkWideMenu ? '1' : '0' }}"
            data-public-layout-divider-color="{{ $publicHeaderDividerColor ?? '' }}"
            data-public-layout-divider-gradient="{{ $publicHeaderDividerGradientCss ?? '' }}">
        @if (is_string($publicStyleNonce) && $publicStyleNonce !== '')
            <style data-public-layout-style nonce="{{ $publicStyleNonce }}">:root {@if ($publicBackgroundCss !== null) --public-page: {{ $publicBackgroundCss }};@endif @if ($publicMenuBackgroundCss !== null) --public-menu-background: {{ $publicMenuBackgroundCss }};@endif @if ($publicContentBackgroundCss !== null) --public-content-background: {{ $publicContentBackgroundCss }};@endif @if ($publicHeaderColor !== null) --public-title-color: {{ $publicHeaderColor }};@endif @if ($publicHeaderGradientCss !== null) --public-title-paint: {{ $publicHeaderGradientCss }};@endif @if ($publicHeaderDividerColor !== null) --public-separator-color: {{ $publicHeaderDividerColor }};@endif @if ($publicHeaderDividerGradientCss !== null) --public-separator-gradient: {{ $publicHeaderDividerGradientCss }}; --public-separator-paint: {{ $publicHeaderDividerGradientCss }};@endif --public-title-size: {{ $publicHeaderSize }}; --public-title-min-size: {{ $publicHeaderMinSize }}; --public-scrollbar-width: {{ $publicScrollbarCss['width'] }}; --public-scrollbar-color: {{ $publicScrollbarCss['color'] }}; --public-scrollbar-thumb: {{ $publicScrollbarCss['thumb'] }}; --public-scrollbar-track: {{ $publicScrollbarCss['track'] }}; --public-shell-max: {{ $publicLayoutCss['shell'] }}; --public-art-max: {{ $publicLayoutCss['art'] }}; --public-content-padding: {{ $publicLayoutCss['padding'] }}; --public-content-padding-ratio: {{ $publicLayoutCss['paddingRatio'] }}; }</style>
        @endif
        {{-- Dynamic component dimensions live in nonce-authorized CSS, never
             forbidden inline style attributes. --}}
        @stack('public-component-styles')
    </head>
    <body class="public-site public-site--frame-{{ $publicFrameStyle }} public-site--scrollbar-{{ $publicScrollbarCss['variant'] }}{{ $publicScrollbarCss['arrows'] ? ' public-site--scrollbar-arrows' : '' }}"
        @if ($matomoTracking !== null)
            data-matomo-tracking
            data-matomo-base-url="{{ $matomoTracking['base_url'] }}"
            data-matomo-site-id="{{ $matomoTracking['site_id'] }}"
        @endif>
        @if ($isPreview)
            <div
                class="public-preview-badge"
                role="status"
                aria-label="Artist preview mode"
            >PREVIEW</div>
        @endif
        {{-- The Menu and Page each own one real backing surface in Backing
             mode; Plain leaves both surfaces unadorned. --}}
        <div class="public-paper-frame">
        @if ($publicHeaderVisible || $showNavigation)
        <header class="site-header @if ($showNavigation && $navigationFullWidth) site-header--navigation-full @endif @if ($artworkWideMenu) site-header--artwork-wide-menu @endif site-header--name-{{ $publicHeaderPosition }} site-header--caps-{{ $publicHeaderCaps }} site-header--menu-align-{{ $publicMenuAlignment }} site-header--title-align-{{ $publicHeaderAlignment }} site-header--mobile-title-align-{{ $publicHeaderMobileAlignment }} @if ($publicHeaderGradientCss !== null) site-header--gradient-title @endif @unless ($publicHeaderVisible) site-header--title-hidden @endunless @if ($publicHeaderAutoScale) site-header--title-fluid @endif">
            @if ($publicHeaderVisible && ($publicHeaderPosition === 'below' || ! $showNavigation))
                <x-public.artist-name :home-url="$homeUrl" :title="$publicHeaderText" />
            @endif
            @if ($showNavigation)
                <div class="site-navigation-surface">
                @php
                    $selectedNavigationParent = collect($navigationItems)->first(fn ($item) => $item['active'] && $item['children'] !== []);
                @endphp
                <div class="site-navigation" data-site-navigation>
                    @if ($publicHeaderVisible && $publicHeaderPosition !== 'below')
                        <x-public.artist-name :home-url="$homeUrl" :title="$publicHeaderText" />
                    @endif
                    <div class="site-navigation__rail" data-navigation-main @if ($selectedNavigationParent) hidden @endif>
                        <button class="site-navigation__control" type="button" data-direction="previous" aria-label="Previous page" hidden>
                            <x-public-icon name="chevron-left" />
                        </button>
                        <nav aria-label="Main navigation" data-navigation-window-scroll>
                            @foreach ($navigationItems as $navigationItem)
                                @php
                                    $submenuId = 'site-navigation-submenu-'.$navigationItem['tie_breaker'];
                                @endphp
                                @php
                                    $selectedChildParent = $navigationItem['active'] && $navigationItem['children'] !== [];
                                @endphp
                                <div class="site-navigation__item @if ($navigationItem['active']) is-active @endif" data-navigation-item data-navigation-key="{{ $navigationItem['tie_breaker'] }}:{{ $navigationItem['label'] }}">
                                    <div class="site-navigation__primary">
                                        @if ($navigationItem['destination'] !== null)
                                            <a href="{{ $navigationItem['destination'] }}" wire:navigate
                                                @if ($navigationItem['current']) aria-current="page" @endif
                                                @if ($navigationItem['children'] !== [])
                                                    aria-expanded="{{ $selectedChildParent ? 'true' : 'false' }}"
                                                    aria-controls="{{ $submenuId }}" data-navigation-parent-link
                                                @endif
                                            ><span class="site-navigation__label">{{ $navigationItem['label'] }}</span></a>
                                        @else
                                            @if ($navigationItem['children'] !== [])
                                                <button type="button" aria-expanded="{{ $selectedChildParent ? 'true' : 'false' }}"
                                                    aria-controls="{{ $submenuId }}" data-navigation-parent-link
                                                ><span class="site-navigation__label">{{ $navigationItem['label'] }}</span></button>
                                            @else
                                                <span class="site-navigation__text"><span class="site-navigation__label">{{ $navigationItem['label'] }}</span></span>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </nav>
                        <button class="site-navigation__control" type="button" data-direction="next" aria-label="Next page" hidden>
                            <x-public-icon name="chevron-right" />
                        </button>
                    </div>
                    @foreach ($navigationItems as $navigationItem)
                        @if ($navigationItem['children'] !== [])
                            @php
                                $submenuId = 'site-navigation-submenu-'.$navigationItem['tie_breaker'];
                            @endphp
                            @php
                                $selectedChildParent = $navigationItem['active'];
                            @endphp
                            <div id="{{ $submenuId }}" class="site-navigation__submenu" data-navigation-submenu
                                @unless ($selectedChildParent) hidden @endunless>
                                <button class="site-navigation__control" type="button" data-direction="previous" aria-label="Previous subpage" hidden>
                                    <x-public-icon name="chevron-left" />
                                </button>
                                <div class="site-navigation__content" data-navigation-content>
                                    <button class="site-navigation__back" type="button" data-navigation-back aria-label="Return to main navigation from {{ $navigationItem['label'] }}" title="Return to main navigation">
                                        <x-public-icon name="corner-up-left" />
                                    </button>
                                    <span class="site-navigation__breadcrumb-separator" aria-hidden="true"></span>
                                    <nav aria-label="{{ $navigationItem['label'] }} subnavigation" data-navigation-window-scroll>
                                        @if ($navigationItem['url'] !== null)
                                            <div class="site-navigation__item @if ($navigationItem['current']) is-active @endif" data-navigation-item data-navigation-key="{{ $navigationItem['tie_breaker'] }}:parent">
                                                <div class="site-navigation__primary">
                                                    <a href="{{ $navigationItem['url'] }}" wire:navigate @if ($navigationItem['current']) aria-current="page" @endif>
                                                        <span class="site-navigation__label">{{ $navigationItem['label'] }}</span>
                                                    </a>
                                                </div>
                                            </div>
                                        @endif
                                        @foreach ($navigationItem['children'] as $child)
                                            <div class="site-navigation__item @if ($child['current']) is-active @endif" data-navigation-item data-navigation-key="{{ $loop->index }}:{{ $child['url'] ?? $child['label'] }}">
                                                <div class="site-navigation__primary">
                                                    @if ($child['url'] !== null)
                                                        <a href="{{ $child['url'] }}" wire:navigate @if ($child['current']) aria-current="page" @endif><span class="site-navigation__label">{{ $child['label'] }}</span></a>
                                                    @else
                                                        <span class="site-navigation__text"><span class="site-navigation__label">{{ $child['label'] }}</span></span>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </nav>
                                </div>
                                <button class="site-navigation__control" type="button" data-direction="next" aria-label="Next subpage" hidden>
                                    <x-public-icon name="chevron-right" />
                                </button>
                            </div>
                        @endif
                    @endforeach
                </div>
                </div>
            @endif
            <x-public.sheet-edge :mode="$effectiveHeaderDivider" />
        </header>
        @endif
        <div class="public-page-surface @if ($pageFullWidth) public-page-surface--full @endif @if ($publicPageTransparent) public-page-surface--transparent @endif">
            <main id="content" @hasSection('analytics_gallery_key') data-matomo-event-on-load="gallery_view" data-matomo-event-category="Gallery" data-matomo-event-name="@yield('analytics_gallery_key')" @endif class="site-content @if ($pageFullWidth) site-content--full-sheet @endif @if ($publicPageTransparent) site-content--transparent @endif @yield('content_class')">
                {{-- One content owner; the inner flow keeps its configured reading width. --}}
                <div class="public-content-reveal">
                    @yield('content')
                </div>
            </main>
        </div>
        </div>
        @yield('public-site-footer')
        @if (session('contact_success'))
            @php($contactLocale = session('contact_success_locale', 'en'))
            <dialog lang="{{ $contactLocale }}"  open class="public-contact-feedback" aria-label="{{ \App\Domain\Content\PublicLegalContent::label('confirmation', $contactLocale) }}" data-public-contact-feedback>
                <div class="public-contact-feedback__copy">
                    <span class="public-contact-feedback__label" aria-hidden="true">{{ \App\Domain\Content\PublicLegalContent::label('contact', $contactLocale) }}</span>
                    <p role="status"
                        data-matomo-event-category="Contact"
                        data-matomo-event-on-load="contact_submit_success"
                        data-matomo-event-name="Contact form"
                    >{{ session('contact_success') }}</p>
                </div>
                <form method="dialog">
                    <button type="submit" aria-label="{{ \App\Domain\Content\PublicLegalContent::label('dismiss', $contactLocale) }}"
                        title="{{ \App\Domain\Content\PublicLegalContent::label('dismiss', $contactLocale) }}">
                        <x-public-icon name="close" />
                    </button>
                </form>
            </dialog>
        @endif
        @if (! $isPreview && request()->attributes->get(\App\Http\Middleware\SecurityHeaders::MATOMO_PREFERENCE_ATTRIBUTE))
            <x-public.analytics-preference />
        @endif
        <x-artwork-viewer />
        @livewireScripts(['nonce' => $publicStyleNonce, 'url' => route('public.livewire.csp')])
    </body>
</html>
