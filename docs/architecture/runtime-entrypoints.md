# HTTP, Filament and browser entrypoints

**Current source-only reconciliation:** `dev@50998968a1aeca3eeea8bdff64c4b33d91028960` (1 December 2026), read from [`routes/web.php`](../../routes/web.php), [`bootstrap/app.php`](../../bootstrap/app.php), [`AdminPanelProvider`](../../app/Providers/Filament/AdminPanelProvider.php), [`AppServiceProvider`](../../app/Providers/AppServiceProvider.php), [`User`](../../app/Models/User.php), and [`resources/js/app.js`](../../resources/js/app.js). This is **not** an executed Laravel route list, authentication test or browser/network capture.

**Current curated artifact:** [`runtime-entrypoints.json`](runtime-entrypoints.json) has been reconciled against `dev@9cae29e7bc01b17877781331568f28942163dd6c` with 32 literal GET/POST declarations, source lines, controllers/actions and the named Public Livewire-CSP closure. The checker now accounts for the protected Preview and authenticated Admin upload prefixes. The previous native 21-route check is historical; the corrected 32-route catalog passed the operator's native check on 2 December 2026 after the prefix correction.

## Current literal Web route map

The current `routes/web.php` source has **32 syntactically explicit `Route::get/post(...)` declarations** (manually source-counted for this Docs review). They appear in **seven** coherent groups, with route prefixes and middleware applied around the declarations:

| Route group | Explicit declarations | Current owner / boundary |
| --- | ---: | --- |
| Public baseline `/`, `POST /contact`, `/sitemap.xml`, `/robots.txt`, `/.well-known/tdmrep.json` | 5 | Home and SEO public controllers; **Contact POST** uses current `EnforcePublicSiteGate` and named `throttle:public-contact` |
| Public CSP-safe Livewire asset `/site-assets/livewire-csp.js` | 1 | Dedicated closure calls `FrontendAssets::returnJavaScriptAsFile()` with a **temporary** `livewire.csp_safe=true` configuration restored in `finally` |
| Protected `/preview/*`, including Home, original/variant media, Gallery/Journal/Custom staged previews, Artwork, Home Journal entry, Journal entry and SiteSection | 10 | `ProtectArtistPreview` requires authenticated Admin and sets private no-store/noindex; three staged preview endpoints have route-scoped session-token/draft checks |
| Private resumable upload `/admin/media-upload/*` (start, failure, chunk, finish, status, cancel) | 6 | `auth` Web middleware plus the controller's **is_admin** check for every method; private stable IDs, offset/size/quota guards in canonical upload service, throttle on `failure` |
| Private `/admin/media-preview/*` and `/admin/media-download/*` | 4 | `AdminMediaController::authorizeAdmin()`; independent available-file checks, selected-download consistency and optional Preview-specific Working revision matching |
| Public `/media/original/*` and `/media/variant/*` | 2 | `PublicMediaController` checks actual public asset/variant eligibility and optional matching rights revision, plus file readability; **no request-time variant regeneration** |
| Public gated content: Artwork, Home Journal entry, Journal entry, SiteSection | 4 | Current `EnforcePublicSiteGate` on the group; fixed Home `SiteSection.public_site_gate` redirects gated content to `/`; explicit slug patterns remain bounded |

**Important distinctions:** The [JSON route manifest](runtime-entrypoints.json) now includes the staged Preview endpoints, resumable upload group, revision-aware media paths and fourth gated public content entry. The source count of 32 is also **not** the complete HTTP surface: Filament, Livewire, authentication, health and package-owned routes register dynamically. For that complete result an isolated, user-authorized `artisan route:list` is still required.

The old `EnforceHomePresentationGate` middleware does **not** exist in current source. Route level protection now uses [`EnforcePublicSiteGate`](../../app/Http/Middleware/EnforcePublicSiteGate.php) and the root Site Section. The old `throttle:5,1` string is also retired; `public-contact` is a named limiter whose effective policy belongs to its central configuration, not this literal route listing. The older `EnsureMediaVariantFile` middleware was removed; variant availability is not silently repaired on public GET.

## Laravel middleware and Working/LIVE read path

`bootstrap/app.php` appends `RecordOperationalMetrics`, and registers `UseCommittedPublicState`, `SecurityHeaders` and `AttachPublicationState` on Web requests. It inserts `UseCommittedPublicState` **before** `SubstituteBindings` in the middleware priority order so public route models resolve within the committed read scope when appropriate. The code **does not** make every request a committed transaction:

```mermaid
sequenceDiagram
    participant Browser
    participant Middleware as UseCommittedPublicState
    participant Context as CommittedRead
    participant Route as Web route/controller
    participant Grammar as PublicationPostgresGrammar
    participant DB as PostgreSQL

    Browser->>Middleware: HTTP request
    alt Ordinary public GET/HEAD
        Middleware->>Context: run(next)
        Context->>DB: Scoped REPEATABLE READ transaction
        Context->>Route: Resolve eligible public route
        opt Tracked unqualified Eloquent table
            Route->>Grammar: Compile query
            Grammar->>DB: committed.<table>
        end
    else Admin/Preview/Livewire/health or other method
        Middleware->>Route: Normal route-specific context
    end
    Route-->>Browser: Response or rejection
```

`UseCommittedPublicState` excludes `admin/*`, `preview/*`, `livewire/*` and `up` and only wraps `GET/HEAD`. The private `/preview/*` group activates a separate Working `SitePreviewContext` after its Admin guard. A public `POST /contact` is **not** automatically a committed read, so [`PublicContactController`](../../app/Http/Controllers/PublicContactController.php) explicitly uses `CommittedRead::run()` when checking the published form and recipient before writing a ContactMessage. [`Publication architecture`](publication.md#public-gethead-read-path) is the owner of the scoped grammar/transaction semantics.

`AppServiceProvider::register()` binds `PublicationReadContext`, `AdminMutationSnapshotBuffer` and `AdminUndoContext` as scoped services and installs [`PublicationPostgresGrammar`](../../app/Database/PublicationPostgresGrammar.php) for PostgreSQL. Its lifecycle observers record mutation snapshots; an Eloquent model change is **not** automatically a domain Audit or an Admin Notification. The single [`AttachPublicationState`](../../app/Http/Middleware/AttachPublicationState.php) may add `X-Publication-Pending: 0|1` to an eligible, marked Livewire response after a **successful** current status read. It does not send the header on every HTTP response. [Admin Commit flow](publication.md#admin-commit-navigation-livewire-and-feedback) owns the Sidebar/Activity event consumption and no-op/error boundaries.

## Filament discovery and Admin authorization

[`AdminPanelProvider::panel()`](../../app/Providers/Filament/AdminPanelProvider.php) declares `id/path=admin`, native SPA, the Web guard, login/password recovery, persistent `Authenticate`, `SetAdminLocale` and `DeferMatomoReporting` middleware, explicit navigation and discovery of Pages/Resources. [`User::canAccessPanel()`](../../app/Models/User.php) additionally requires panel ID `admin` and `is_admin=true`. An authenticated user without Admin permission is **not** thereby allowed into the Panel. The Page/Action URLs discovered by Filament cannot be inferred merely from literal `routes/web.php` declarations.

[`ProtectArtistPreview`](../../app/Http/Middleware/ProtectArtistPreview.php) denies non-Admins with 404, activates the preview scope and applies `noindex, nofollow, noarchive` and private `no-store`. [`AdminMediaController`](../../app/Http/Controllers/AdminMediaController.php) explicitly checks Admin identity on both Preview and separate Admin-media routes (403 on denied Admin-media access), then validates actual file state and matching revision where required. [`AdminResumableMediaUploadController`](../../app/Http/Controllers/AdminResumableMediaUploadController.php) also rechecks Admin identity in its own `adminId()` method despite the `auth` route middleware. The public media controller has **a different and narrower permission model**: only publicly eligible LIVE references authorize bytes.

The separate [Admin Authentication contract](../admin/authentication.md) owns login, MFA, password reset and session policies. Former [`AdminAuthenticationTest`](https://github.com/Wiiii90/moeller-lars/blob/78c82627d4eca8a9fe1e3a1dde3ff67bfd4aba69/tests/Feature/Admin/Authentication/AdminAuthenticationTest.php) assertions and source-pinned Testing branch references are historical evidence, **not** a test run by this Docs worker.

## SEO discovery, rights and URL constraints

[`PublicSeoController::tdmReservation()`](../../app/Http/Controllers/PublicSeoController.php) produces `/.well-known/tdmrep.json` with site-wide `tdm-reservation: 1`. [`SecurityHeaders`](../../app/Http/Middleware/SecurityHeaders.php) also attempts `tdm-reservation: 1` for non-Preview public responses and emits the separate public CSP. `robots.txt` declares additional documented model/data-crawler exclusions without blocking ordinary indexing by all search crawlers. These are **rights reservation signals, not universal access barriers**; the [Public Security contract](public-security-privacy-boundaries.md#3-rights-reservation-signals-and-canonical-media-delivery) owns operational and browser limitations.

Generic `/{section}` and `/{section}/{slug}` match bounded lowercase ASCII slug formats, not arbitrary fallback depth. The public-media routes are evaluated before generic section routes. [`PublicSeoController::sitemap()`](../../app/Http/Controllers/PublicSeoController.php) specifically reduces sitemap results to Home when its public gate is enabled; ordinary page availability is separately owned by its routes and Publication/section state, not the sitemap alone.

## Public SPA lifecycle is not a second router

[`layouts/app.blade.php`](../../resources/views/layouts/app.blade.php) and [`resources/js/app.js`](../../resources/js/app.js) use Livewire 4 Document Navigation on existing **server-rendered Laravel/Blade public routes**. [`public-spa.js`](../../resources/js/public-spa.js) installs a single delegated eligible-link click handler with native fallback. The public client avoids Admin, media, Livewire, logout, vendor, API and asset URLs, foreign origins, download links and modifier-key navigation. `livewire:navigating` disposes old Page owners; `livewire:navigated` rebuilds after a changed Content root; `applyPublicLayoutFromMeta()` owns server-authorized style variables/nonce transition.

A public SPA navigation still performs an ordinary server request subject to the same committed scope, published record guards and media authorization. The full [Public SPA lifecycle](public-spa-lifecycle.md) is the owner of event sequencing, Legal deep links, Gallery/Viewer/Map/Matomo disposal and browser acceptance; do not make a local client URL function a security policy.

## Generated route catalog and execution boundary

The manual repository script [`scripts/check-architecture-routes.php`](../../scripts/check-architecture-routes.php) uses PHP token inspection (`token_get_all`), not naive comment/string regex matching, to compare explicit literal Web routes against the source-reconciled JSON manifest, including both current prefix declarations. Its previously documented `--self-test` catches false code matches, and the historical `--check` passed on the dated 21-route checkout.

```sh
php scripts/check-architecture-routes.php --self-test
php scripts/check-architecture-routes.php --check
```

The operator's 2 December native check at 9cae29e7 reported 32 source declarations versus the old 21-row manifest. The source-reconciled replacement and prefix correction above address that known mismatch; the subsequent native check passed: 32 literal routes across all seven groups, with the corrected six-route upload group and ten-route Preview group. Independent authenticated HTTP, contact, Preview, TDM/CSP headers, media bytes/Range, Laravel dynamic route list, SPA Back/Forward, MFA and proxy behavior still require their own isolated tests. No CI, deployment or connected Production/Validation data access was performed.
