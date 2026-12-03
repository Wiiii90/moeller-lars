# Public SPA navigation and page-instance lifecycle

**Current source-only review:** `dev@d370bd4a34d3d98d17019ee8f37b0aac540f83f0` (1 December 2026), including [`app.js`](../../resources/js/app.js), [`public-spa.js`](../../resources/js/public-spa.js), [`layouts/app.blade.php`](../../resources/views/layouts/app.blade.php), [`public-gallery-batches.js`](../../resources/js/public-gallery-batches.js), [`public-gallery-loading.js`](../../resources/js/public-gallery-loading.js), [`gallery-hero.js`](../../resources/js/gallery-hero.js), [`artwork-viewer.js`](../../resources/js/artwork-viewer.js), [`journal-presentation.js`](../../resources/js/journal-presentation.js) and relevant Public controllers. This records the actual source lifecycle, **not** executed navigation, CSP, HTTP or browser acceptance. The normative [Public Site](../public/site.md), [Public Security](public-security-privacy-boundaries.md), [Media](../media.md) and [Publication](publication.md) contracts remain the primary owners.

**Frozen diagram review:** the entrypoint and navigation sequence were rechecked at `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283`. The intervening source delta changes Journal presenter caption/width handling and the shared Blade title; the `app.js` bootstrap and `public-spa.js` delegation are unchanged. The diagram distinguishes callback registration from invocation during the document swap. This is source reconciliation, not a rendered-diagram or browser execution result.

**Historic design context:** earlier `dev@62a104a0` Folio motion and subsequent `dev@2ad31502` static-paper changes are dated source evidence; removed `public-paper-frame.js`, `public-folio-motion.js` and `home-hero.js` must not be reintroduced as active SPA owners.

## Server-rendered page, Livewire-owned document swap

The Public site is **Laravel/Blade server-rendered**, using **Livewire 4 Document Navigation** on its existing public routes. It is not a second JSON API frontend or a custom JavaScript router. Public GET/HEAD still uses [`UseCommittedPublicState`](../../app/Http/Middleware/UseCommittedPublicState.php) and the canonical publication/media guards; protected Preview is a distinct authenticated Working scope.

```mermaid
sequenceDiagram
    participant Browser
    participant Delegate as public-spa.js
    participant LW as Livewire Navigate
    participant Server as Laravel + committed read
    participant App as app.js
    participant Page as Page-scoped presenters

    Note over App,Page: Bootstrap once; first document initializes after DOM readiness
    App->>Page: Initialize current #content and retain disposers
    Browser->>Delegate: Eligible internal public link
    Delegate->>LW: Delegate when not already wire:navigate
    LW->>Server: GET current public route
    Server-->>LW: Authorized Blade document
    LW->>App: livewire:navigating
    App->>Page: Dispose page owners and clear content identity
    App->>LW: Register onSwap(applyPublicLayoutFromMeta)
    LW->>Delegate: Invoke layout callback during swap
    LW->>App: livewire:navigated
    alt New connected content node
        App->>Page: Initialize presenters and retain disposers
        App->>Page: Reveal linked legal disclosure
    else Missing or unchanged content node
        App->>App: Return without reinitializing
    end
```

[\`public-spa.js\`](../../resources/js/public-spa.js) installs **one document-level delegated click listener**. Its `isPublicSpaDestination()` allows a same-origin HTTP(S) destination only when it is a genuine navigable document link: not download, foreign `target`, modified/non-primary click, external `rel`, deliberate full-load marker, asset/image/PDF/media URL, or excluded Admin/Livewire/Pulse/API/system path. A link with an existing `wire:navigate` attribute is left to Livewire's native owner. An ordinary same-path hash remains native fragment scrolling; a missing `window.Livewire.navigate` yields native browser fallback rather than a JavaScript-only broken route. The filter deliberately does not grant authorization; for example, an otherwise navigable protected Preview URL is still subject to the backend Admin check.

## Public history and strict resource policy

Livewire 4.4.9 retains three native document serialization callers: replacement of the current history entry, outgoing cache on popstate and same-document fragment pushes. [The existing guarded Public bundle patch](../../scripts/patch-livewire-csp-history.php) reflects the active nonce property onto the detached document copy and omits transient navigation progress; upstream normalizes fetched response nonces, not cached document swaps. Both distributed Public bundles are verified by exact SHA-256, with a matching cache manifest. Admin bundles remain unchanged. The [native dependency report](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7348149938) confirms original/patched hashes, cache identity and repeated patch idempotency; actual [browser history and fragment regression](../../tests/browser/e2e/public/public-spa-navigation.spec.mjs) remains pending integrated qualification. No second history store or relaxed Content Security Policy is introduced.

## One global bootstrap, per-page teardown and re-entry

[\`resources/js/app.js\`](../../resources/js/app.js) is the single Page lifecycle owner. It attaches one `livewire:navigating` handler, which disposes page owners **before** the DOM swap and registers `onSwap(applyPublicLayoutFromMeta)`. On `livewire:navigated` it initializes the new Content tree. The first visit is handled after DOM readiness. It compares the current `#content` node identity; if unchanged it does **not** repeat initialization or record an extra Matomo pageview.

| Current owner initialized once per page | Owned resources and teardown |
| --- | --- |
| [`artwork-viewer.js`](../../resources/js/artwork-viewer.js) | Artwork and scoped Journal image/video Viewer, active dialog state, controls/attention and globally attached listeners; `AbortController` + close/clear on dispose |
| [`public-gallery-loading.js`](../../resources/js/public-gallery-loading.js) | Artwork card/detail decode/error state and responsive Artwork/Hero fitted-media measurements; removes listeners, pending frames and temporary CSSOM fitting variables |
| [`gallery-hero.js`](../../resources/js/gallery-hero.js) | The actual current Hero Gallery slide group (not `home-hero.js`), cyclic Prev/Next when at least two eligible slides; **returns its own disposer** |
| [`public-media-playback.js`](../../resources/js/public-media-playback.js) | Page video intersection, document/slide visibility, reduced-motion and optional sound controls; stops video and disconnects observers/listeners at disposal |
| [`journal-presentation.js`](../../resources/js/journal-presentation.js) | Journal slideshow/carousel, active caption/media width fitting, Exhibition video preview, lazy map dialog and anchor focus; own cleanup of observers, queued animation frame, temporary sizing properties, listeners and map |
| [`matomo.js`](../../resources/js/matomo.js) | One global SDK instance if enabled, but **page-scoped click/view events** and one pageview for each new Content tree; disposes old observers |
| [`public-header.js`](../../resources/js/public-header.js) | Conditional Inside-title/menu fitting via window resize and font-load completion; **not** a Page-wide ResizeObserver |
| [`public-navigation.js`](../../resources/js/public-navigation.js) | Native main/child navigation rail, size and destination-scoped `sessionStorage` handoff, keyboard/window listeners; all current page owners disposed |
| [`public-gallery-batches.js`](../../resources/js/public-gallery-batches.js) | Incremental Gallery fragment transport/IntersectionObserver, click fallback and in-flight request abortion on page leave |
| [`public-legal.js`](../../resources/js/public-legal.js) | Lightweight fragment disclosure reveal on initial Page init and one global `hashchange` callback; no new dialog or Legal router |

**No duplicate per-page global listeners:** The SPA link delegate, document navigation listeners and Legal hashchange listener are installed once at module import. Each subsequent page module must return an effective disposer when it retains global resources. An asynchronously loading map checks whether its dialog remains connected/open before attaching a map after its Leaflet promise resolves.

## Public Gallery: six-card server batches and Viewer manifest on demand

The previous source description “all canonical cards and Viewer items are in the initial document” is **obsolete**. [`PublicArtworkQuery::categoryBatch()`](../../app/Domain/Artwork/PublicArtworkQuery.php) obtains an all-eligible **ID/position outline** without eager media relations, then loads only **six complete Artwork cards** for the selected page. [`PublicArtworkController::categoryForSection()`](../../app/Http/Controllers/PublicArtworkController.php) serves the first batch as Blade and accepts `?gallery_page=N` on the same route for later pages. It reuses `pages.artworks.partials.batch` in both HTML and JSON responses; server-side `GalleryPresentation` ordering and committed publication remain the one truth.

The first **two** Page 1 images are marked eager, the first only high priority. **Every rendered card already has its canonical image `src` and native browser lazy loading**; current [`public-gallery-loading.js`](../../resources/js/public-gallery-loading.js) tracks decode/error appearance, not an extra `data-gallery-src` prefetch queue. In particular, do **not** preserve the old 960px/two-speculative-image JavaScript reader as active implementation. The only Gallery lookahead IntersectionObserver is in [`public-gallery-batches.js`](../../resources/js/public-gallery-batches.js), on the **Load more** link: it requests the next six-card fragment with `X-Gallery-Chunk: 1` and `Accept: application/json` when near viewport. The same link remains functional without JS or when a user explicitly clicks.

The batch JSON includes `html`, nonce-protected component `styles` and `nextPage`, with `private, no-store` cache. The browser applies CSS using the **current document's layout-style nonce**, deduplicates immutable aspect rules, appends the server-rendered fragment, and emits `gallery:items-appended` so existing image/video owners can track the new media. A failed request becomes **Retry loading artworks** without an autonomous infinite retry loop. On navigation away, pending fetch/observer/event callbacks are aborted/disconnected.

The full Viewer list is requested **only on opening** through a distinct response shape from the **same Gallery public route**, `?gallery_viewer=1` plus `X-Gallery-Viewer: 1`. [`artwork-viewer.js`](../../resources/js/artwork-viewer.js) caches that ordered JSON manifest for its current dialog lifetime and never fabricates missing items from only the initial six cards. This is not a second publication reader, a second sort order or a separate Gallery route. The server verifies eligible Artwork/media state each time. The Viewer response is also `private, no-store`. No image bytes can be inferred as public merely because an outline ID exists.

[Gallery delivery and loading](../public/site.md#gallery-delivery-and-loading) is the normative visual, no-JS, access and image-readiness contract. Neither this source trace nor an authored unit test proves smooth six-card loading and Viewer navigation with Back/Forward, slow media or a real Livewire swap.

## Public media, video and Journal interaction owners

- **Image first paint:** [`public-gallery-loading.js`](../../resources/js/public-gallery-loading.js) retains intrinsic dimensions; display waits for actual image decode or exposes a genuine load-error state. Dynamic batch cards join the same tracking through `gallery:items-appended`. Artwork/Hero fitted-media measurement may schedule an animation frame or observe relevant resizing, but that is **not** the removed generic Paper Frame observer pipeline.
- **Gallery Hero:** [`gallery-hero.js`](../../resources/js/gallery-hero.js) uses server-authorized `data-gallery-hero-slide` elements. A slide transition pauses the previous video and dispatches `gallery-hero-change` so media fitting can respond. The disposer unregisters local controls. A Hero can belong to Home or another real SiteSection, not a separate HomePresentation store.
- **Inline videos:** [`public-media-playback.js`](../../resources/js/public-media-playback.js) checks slide and document visibility, intersection threshold and reduced-motion preference before muted looping playback; native audible controls and the Artwork Viewer are separate opt-ins. New Gallery batches are registered by the shared append event. Rejecting autoplay must not trigger an unbounded retry timer.
- **Journal carousel and Exhibition Map:** [`journal-presentation.js`](../../resources/js/journal-presentation.js) owns stepped slides, map dialog and Exhibition video preview. Leaflet assets are loaded only upon opening the map; the public browser may then request **external OSM tiles**. A concurrent SPA exit marks the dialog disposed, disconnects its observer, removes the map and refuses to attach a stale async result. Invalid coordinates or load failure present a contained unavailability outcome rather than another map system.
- **Legal fragment:** [`public-legal.js`](../../resources/js/public-legal.js) opens an existing published `<details>` only for the four supported `#legal-*` fragment IDs. No duplicate Legal page, footer or auto-unpublished disclosure is implied. Source-only existence does not prove the legal destination is reachable in every SPA/Home-gate state.

## Static paper, Public layout meta and Content Security Policy

The Public Paper Frame is a **static, naturally content-sized CSS/Blade structure**. Its contour comes from current content width, Header/Menu/Page compatibility and native CSS; the retired `public-paper-frame.js`, Folio WAAPI engine, observer-driven outer Paper writes and timer loop are **not** current code. Shared fitted Artwork/Hero media sizing is a **different, narrower** image owner and is not permission to reinstall a general Paper measurements pipeline.

The server supplies a [`meta[data-public-layout]`](../../resources/views/layouts/app.blade.php) envelope and a nonce-protected `style[data-public-layout-style]` root rule. `applyPublicLayoutFromMeta()` reads the **destination** envelope during Livewire's document swap, sets the canonical body frame style and Header divider class and updates the existing `:root` CSSStyleRule via CSSOM. It does **not** write arbitrary `element.style` attributes that Livewire would snapshot with an incompatible per-request nonce. The actual values remain authorized by the server's normalized `PublicAppearance` projection; the JS is merely a lifecycle bridge.

The Public shell loads Livewire through `@livewireScripts(['nonce' => $publicStyleNonce, 'url' => route('public.livewire.csp')])`. [`GET /site-assets/livewire-csp.js`](../../routes/web.php) temporarily sets `livewire.csp_safe=true` for that script and restores its previous value in `finally`. It is **not** a global Admin/Filament CSP override or permission to add `unsafe-eval` on normal Public responses. Each request has its own nonce. A Gallery batch CSS rule must be authorized with the **current document's** nonce, not the independent batch response's nonce.

The architecture trace does **not** prove Livewire's head reconciliation of a fresh Canonical URL, robots flags, CSP nonce and style/script tags across complex navigation, Back/Forward or different Artworks. Browser/network acceptance must compare actual response headers and DOM head, Console `securitypolicyviolation` reports, scroll/focus restoration and Media requests. [Public Security](public-security-privacy-boundaries.md#2-response-headers-strict-public-csp-and-protected-preview) owns strict headers and authorization.

## Matomo, navigation and negative browser checks

Browser Matomo is optional. At `dev@56b4afb8`, `SecurityHeaders` resolves the eligible configuration before rendering, requiring requested tracking, strict Boolean approval for tracking without prior consent, valid HTTPS endpoint and Site ID. Only eligible Public body markers initialize tracking; stale SPA head metadata cannot. `matomo.js` stops the previous page's event owners and heartbeat, initializes the SDK once per endpoint/site identity, sends one minimized pageview per actual new Content root, and refuses a changed identity within the retained document. Missing/invalid marker leaves tracking inactive. The final request processor removes query/fragment and campaign/search parameters; Preview never tracks. No visitor-consent UI exists. See [Analytics](../operations/analytics.md) and [matomo.test.mjs](../../tests/js/matomo.test.mjs) for synthetic lifecycle assertions; real SDK/network and legal/operator acceptance remain open.

Public main/submenu navigation keeps an intentional destination-scoped `sessionStorage` handoff of visible window entries, so a return to the same parent can restore the appropriate cyclic whole-item rail. A different width/available-space measurement may legitimately refit it. The Page header's inside-title fit listens to resize and font-load completion and disposes with the current Content tree.

**Required isolated acceptance, not executed:**

1. Home → standard Gallery (7+ Artworks) → Load more / auto sentinel → Artwork Viewer → Journal → Custom Page → Back/Forward. Verify six-card server boundaries, no-JS fallback, JSON no-store, `X-Gallery-Chunk`/Viewer manifest headers, on-demand requests, stable order and no duplicated cards.
2. Disable `IntersectionObserver`, produce a batch network failure, delete/corrupt a required WebP thumbnail, and navigate away during a pending batch/map request. Verify Retry, native fallback, no stale append/map, no fake media success and no second listener/auto-retry loop.
3. Switch between different PublicAppearance colors/dividers/widths, landscape/portrait Artwork and Home Hero. Check server-authorized nonce CSS, Header and Paper geometry, media decode, Viewer/video paused at disposal, no orphaned fitting variable or old style after Back.
4. Enter a published Legal `#legal-privacy` fragment directly and by SPA navigation; verify the intended disclosure opens once and ordinary native same-page hash scrolling survives.
5. Confirm current CSP/nonce, Canonical/Robots/TDM and published-route guards on **real HTTP requests**, including authenticated Preview (noindex/no-store), public Media original/variant access, optional Matomo, and malicious/malformed links. Accepted client delegation is never proof of server authorization.
6. Verify navigation rail window session restoration, current Admin/Public asset isolation, keyboard/focus restoration and the one-pageview-per-new-root Matomo event model. These cases are separate from authored PHP/JS assertions.

Earlier pinned examples [`public-spa.test.mjs`](https://github.com/Wiiii90/moeller-lars/blob/14af6804d5f3a298feaceb70020c62546017a2dc/tests/js/public-spa.test.mjs), [`public-spa-navigation.spec.mjs`](https://github.com/Wiiii90/moeller-lars/blob/14af6804d5f3a298feaceb70020c62546017a2dc/tests/browser/e2e/public/public-spa-navigation.spec.mjs) and [`SecurityHeadersTest.php`](https://github.com/Wiiii90/moeller-lars/blob/14af6804d5f3a298feaceb70020c62546017a2dc/tests/Feature/Public/SecurityHeadersTest.php) are **historically pinned authored test source**, not a fresh execution result. No production/browser acceptance, native tests, build, network calls or live database operations were performed by this Docs worker.
