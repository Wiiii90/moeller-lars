# Public security and privacy: LIVE, Preview, media, CSP and data flows

**Integrated source delta:** `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46` uses `CustomPageSetting::visibleComponents()` for Contact and embedded presentation: the projected traversal prunes hidden ancestor Layouts. Contact eligibility and delivery context are read via `CommittedRead`; the global endpoint accepts only if at least one published native Custom Page (including Home) has an eligible Contact form. Working-only visibility changes do not alter LIVE. Persist the message outside that scope; optional mail failure is not loss of the stored message. [Org transfer](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7346785711) records the source baseline, not a fresh qualification run.

**Source-only cross-check:** `dev@50998968a1aeca3eeea8bdff64c4b33d91028960` (1 December 2026), including [`routes/web.php`](../../routes/web.php), [`bootstrap/app.php`](../../bootstrap/app.php), [`UseCommittedPublicState`](../../app/Http/Middleware/UseCommittedPublicState.php), [`ProtectArtistPreview`](../../app/Http/Middleware/ProtectArtistPreview.php), [`EnforcePublicSiteGate`](../../app/Http/Middleware/EnforcePublicSiteGate.php), [`SecurityHeaders`](../../app/Http/Middleware/SecurityHeaders.php), [`PublicMediaController`](../../app/Http/Controllers/PublicMediaController.php), [`PublicContactController`](../../app/Http/Controllers/PublicContactController.php), and [`PublicSeoController`](../../app/Http/Controllers/PublicSeoController.php). This documents **technical boundaries and evidence limitations**, not a privacy/legal audit, proof of deployed proxy configuration or browser acceptance. The normative requirements remain in [Public Site](../public/site.md), [Media](../media.md), [Activity and Publication](../admin/activity-publication.md) and [Public Rights and Privacy](../public/rights-privacy.md). No native tests, network or database operations were executed.

## 1. Request entry, state and authorization

`bootstrap/app.php` installs `UseCommittedPublicState` before route model binding for Web requests. The middleware selects `CommittedRead::run()` for ordinary public `GET/HEAD` requests, not a global PostgreSQL `search_path` switch. The [PublicationPostgresGrammar](../../app/Database/PublicationPostgresGrammar.php) rewrites eligible unqualified tracked tables to `committed.*` inside scoped `REPEATABLE READ`; explicitly qualified and nontracked reads keep their separate semantics. Public state/visibility rules must still filter records within that committed snapshot.

| Request boundary | Source owner | Data/authorization rule |
| --- | --- | --- |
| Public `GET/HEAD`: Home `/`, published Pages/Journal/Artwork, sitemap, original/variant media | [`UseCommittedPublicState`](../../app/Http/Middleware/UseCommittedPublicState.php) and each public controller | Published LIVE reads via the committed schema scope; route visibility, active Journal template, Artwork/media eligibility and canonical slug policy remain independent checks |
| Private `/preview/*` `GET` | [`ProtectArtistPreview`](../../app/Http/Middleware/ProtectArtistPreview.php), [`SitePreviewContext`](../../app/Domain/Content/SitePreviewContext.php) | Requires authenticated `User.is_admin` or responds 404; activates Working Preview context, including separately authenticated staged form tokens; not ordinary public eligibility |
| Private `/preview/media/*` and `/admin/media-preview/*` | [`AdminMediaController`](../../app/Http/Controllers/AdminMediaController.php) and respective authentication/Preview middleware | May expose authorized Working media for editing without declaring the same IDs publicly eligible |
| Public `POST /contact` | [`EnforcePublicSiteGate`](../../app/Http/Middleware/EnforcePublicSiteGate.php), named `throttle:public-contact`, [`PublicContactController`](../../app/Http/Controllers/PublicContactController.php) | Not a global public GET/HEAD committed snapshot. Controller explicitly reads published form/recipient configuration via its own `CommittedRead` before persisting a Working `ContactMessage` |
| `/admin/*`, `/livewire/*`, `/up` | Their own Filament, Livewire and health owners | Excluded from the ordinary public committed-read switch; authorization must be enforced by their own middleware and domain guards |

**Current public site gate:** [`EnforcePublicSiteGate`](../../app/Http/Middleware/EnforcePublicSiteGate.php) (not the retired `EnforceHomePresentationGate`) redirects the gated public artwork, Journal/Page and Contact routes to the fixed `/` Home page when the root Site Section's `public_site_gate` is enabled. It does not automatically protect the sitemap, public media URLs or authenticated Preview; [`PublicSeoController::sitemap()`](../../app/Http/Controllers/PublicSeoController.php) separately restricts a gated sitemap to Home. Home is a protected root [`SiteSection`](../../app/Models/SiteSection.php), not a standalone legacy HomePresentation state store. Do not copy the former `throttle:5,1` string or old middleware path into a current route contract.

```mermaid
flowchart TD
    R["Web request"] --> M{"Ordinary public GET/HEAD?"}
    M -->|Yes| L["CommittedRead: scoped LIVE REPEATABLE READ"]
    M -->|No| N["Route-specific request context"]
    N --> V{"Authenticated Preview?"}
    V -->|Yes| A{"Admin authorized?"}
    A -->|No| X["404"]
    A -->|Yes| P["Working Preview; private no-store headers"]
    V -->|No| C{"POST /contact?"}
    C -->|Yes| D["CommittedRead: published owner, visible projected Contact, enabled form"]
    D --> E{"Any eligible form?"}
    E -->|No| X
    E -->|Yes| S["Validate; persist ContactMessage; optional mail"]
    C -->|No| O["Own auth/route/domain guards"]
    L --> F["Public Page, publication, media or SEO eligibility"]
    P --> W["Protected Working presentation only"]
```

This is a route/transaction **architecture sketch**, not a complete Laravel dispatch trace. Public SPA navigation is not an authorization boundary; server middleware and readers remain authoritative.

## 2. Response headers, strict public CSP and protected Preview

[`ProtectArtistPreview`](../../app/Http/Middleware/ProtectArtistPreview.php) adds `X-Robots-Tag: noindex, nofollow, noarchive`, `Cache-Control: private, no-store, max-age=0, must-revalidate` and `Pragma: no-cache` to authorized Preview responses. [`SecurityHeaders`](../../app/Http/Middleware/SecurityHeaders.php) supplies `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin` and a deny-by-default camera/microphone/geolocation Permissions Policy. Public framing is denied (`X-Frame-Options: DENY` and CSP `frame-ancestors 'none'`); authenticated Preview permits same-origin framing only (`SAMEORIGIN` / `'self'`).

For public and Preview responses, one request-scoped random nonce authorizes project-owned inline scripts and styles alongside `'self'`. Normal public CSP avoids `unsafe-inline` and `unsafe-eval` and permits image loading from `'self'`, `data:` and the configured OpenStreetMap tile origin. If browser tracking is eligible (including explicit approval), only a **validated HTTPS configured Matomo origin** is added to script/connect/image sources. The **Pulse** endpoint has an explicitly separate framework CSP including its own required exemptions; never generalize that to the Public site. Inline Public layout, custom content dimensions and SPA head replacements must pass the shared nonce/DOM contract rather than inventing CSS exceptions. [Public SPA](public-spa-lifecycle.md) is the owner of the actual client-side head/nonce transition.

**Integrated failure boundary:** `SecurityHeaders` resolves `MatomoConfiguration::browserTracking()` before `$next($request)` and stores the same nullable configuration for the body marker and response CSP. Browser tracking requires requested tracking, explicit positive visitor choice, a valid HTTPS endpoint and distinct event Site ID. Preview, excluded browsers, invalid settings and absent consent yield null and strict non-tracking headers; the previous post-side-effect configuration exception is superseded. Only eligible tracking uses `strict-origin` Referrer-Policy and adds the validated origin to script/connect/image sources. No `unsafe-inline` or `unsafe-eval` relaxation for Public. See [Analytics](../operations/analytics.md).

## 3. Rights reservation signals and canonical media delivery

Current source exposes `tdm-reservation: 1` on ordinary non-Preview public responses through [`SecurityHeaders`](../../app/Http/Middleware/SecurityHeaders.php), [`/.well-known/tdmrep.json`](../../routes/web.php), and the [`PublicSeoController::robots()`](../../app/Http/Controllers/PublicSeoController.php) documented crawler exclusions (`GPTBot`, `Google-Extended`, `ClaudeBot` and `CCBot`). Existing search/indexing and the Sitemap are preserved as distinct behavior. These signals express intended usage restrictions; they are **not a technical guarantee that a bot or visitor cannot copy publicly delivered bytes**, nor a determination of rights ownership or legal enforceability.

[`PublicMediaController`](../../app/Http/Controllers/PublicMediaController.php) checks [`PublicMedia`](../../app/Domain/Media/PublicMedia.php) eligibility **before** choosing the archived original, canonical variant or separately selected immutable rights artifact. An explicitly selected rights artifact requires a matching revision segment, and all delivery paths also require an available file. Responses are constructed with `Content-Disposition: inline`, stored hash `ETag`, long-lived immutable cache metadata, `Accept-Ranges: bytes` and `X-Sendfile` pointing to the private filesystem path.

A header-setting PHP method is **not proof** of the response bytes ultimately served by Apache/Caddy/X-Sendfile, actual byte-range/206 behavior or forwarding of CSP/TDM headers by the proxy. The optional prepared IPTC/XMP rights-artifact pipeline has **separate preparation and public-delivery flags**, off by default; code presence is not deployment activation. Current [Public Rights and Privacy](../public/rights-privacy.md#b-rights-metadata-across-storage-public-files-and-seo) owns metadata authorship, artifact integrity, optional rollout and abuse limits. Preserve full-quality artwork browsing and do not invent DRM/watermarks or unlimited scraping controls.

## 4. Authored legal content: one General editor and existing public component

[`General`](../../app/Filament/Pages/GlobalSettings.php) has **one four-tab Legal switcher**, mounting exactly **one full-width `AdminRichText` field at a time**. The saved rich-text fields are `legal_imprint`, `legal_privacy`, `legal_usage_rights` and the historical storage key `legal_disclaimer` (displayed as **External Links Notice**). `default_media_copyright_notice` is a separate single-line TextInput above the tabs, with the existing contextual Help and plain-text inheritance projection. Switching panes persists or rejects the previous active editor before mounting another; this is not four parallel rich-text editors or a second legal store.

The retired Custom Page type `legal_disclaimer` remains in stored documents
and in the published renderer until the editor explicitly removes it and
commits. Admin marks it invalid and permits deletion, not new creation or
editing. The canonical Legal page and the old published block read General's
authored sections through the same safe Rich Text service. The standalone
page has its own publication gate; the optional Footer links only to an
available public edition. Neither the old block nor the new page implies
a mandatory menu entry or popup.

The existing artwork detail intentionally does **not** show an inherited generic copyright-notice row, while its allowed photographic credit remains separate. These are authored/technical source decisions, not certification that actual operator data, legal addresses, publication state and reachability comply with applicable law. Artist control over the legal component and public visibility remains intact; operator facts, text correctness and actual browser discoverability need separate review. [Public Rights and Privacy](../public/rights-privacy.md#a-general--content--public-legal-rendering) is the normative owner.

## 5. PublicMedia eligibility for Layout-owned and hidden Journal references

**Current source-only review at `dev@a76840e2`:** [`CustomPageSetting`](../../app/Models/CustomPageSetting.php) stores flat components with stable Layout area IDs. [`MediaReferenceQuery::componentMediaIds()`](../../app/Domain/Media/MediaReferenceQuery.php) now builds an owner map using the **current `layout` type**, walks ancestor Layouts and rejects an unpublished Layout owner when `publishedOnly=true`. [`PublicMedia::publishedCustomPageReferencesAsset()`](../../app/Domain/Media/PublicMedia.php) consumes this result only for published Custom Pages. The old `type === 'grid'` mismatch was **fixed in source on `dev`**; the earlier possible authorization bug is no longer an uncorrected code finding. It still requires a genuine isolated Public GET regression: child otherwise published inside an unpublished Layout must be denied absent another public reference; active Layout, independent Gallery/Hero/Journal/Artwork reference and private Working Preview must behave distinctly. Neither the old negative nor the new positive HTTP response has been executed by Docs.

**Integrated source correction at `dev@56b4afb8`:** `Exhibition::hasDistinctPublicDescription()` hides disabled narrative; `PublicMedia::publishedJournalRichTextReferencesAsset()` requires `description_enabled=true`, published Exhibition and active published Exhibitions Journal. A sole disabled-description reference no longer qualifies for public delivery; another legitimate reference may still permit it. `JournalEntryMediaService::assertPublicReady()` now validates hidden stored Rich Text references without requiring public ALT/thumbnail readiness. Visible descriptions retain that requirement. See [ExhibitionEditorialTest](../../tests/Integration/Content/ExhibitionEditorialTest.php): `retains a hidden Exhibition description while requiring public readiness before re-enabling it`, and [OriginalAccessTest](../../tests/Feature/Public/Media/OriginalAccessTest.php). This preserves stored text and references, not public eligibility; no new runtime test executed here.

The old decorative Image-child/Home-List coverage claims are historical; the [source-pinned Media reference report](media-reference-and-cleanup.md#current-layout-ancestry-check) separates those from the current Layout and Journal boundaries. [Media](../media.md#deletion-and-cleanup) is the normative file-lifetime owner. No database/file operations, network requests or application repair occurred in this Docs review.

## 6. Contact, Matomo, map tiles and server-data flows

Repository code describes multiple **independent** data flows. It cannot establish the active Production/Validation runtime flags, remote server logs, mail retention or legal basis.

| Entry | Source-observed behavior | Independent operational/privacy check |
| --- | --- | --- |
| **`POST /contact`** | [`PublicContactController`](../../app/Http/Controllers/PublicContactController.php) reads the published form and email settings under `CommittedRead`, validates name ≤160, email ≤320, message ≤5000 and an empty company honeypot, then **persists `ContactMessage` first**. It attempts SMTP only when a validated private recipient/sender and mailer are ready; otherwise it marks delivery unavailable. SMTP errors retain the saved row with failed status; the visitor still receives the configured receipt message. | Actual relay behavior, access authorization, message deletion/retention, backups, logs and data-subject workflows; a failed/absent mailer is not proof no message was retained |
| **Private recipient versus public email** | [`ContactDeliveryReadiness`](../../app/Domain/Contact/ContactDeliveryReadiness.php) prefers General `contact_recipient_email`, then `config('contact.recipient')`; displayed `public_email` does **not** automatically become the SMTP recipient. | Do not reveal private delivery configuration or invent public legal operator data; confirm the actual displayed contact route |
| **Browser Matomo (when explicitly approved and valid)** | One eligible Public body marker, minimized URL/referrer/link/download request parameters, no automatic raw URL link tracking, cookies/browser-feature detection disabled and SPA event/heartbeat disposal. Preview is excluded. No visitor-consent UI exists; default-off approval is a deployment prerequisite, not consent. | Actual SDK/network/cookies, legal basis, operator approval, retention/anonymization and navigation across enabled/disabled states remain unverified. |
| **Exhibition map** | The public Exhibition display opens map content in an interactive dialog; local Leaflet code may load map tiles from the **external OSM tile server** when opened. | Actual network requests before/after opening and appropriate external-service disclosure; a local Leaflet JS bundle is not locally hosted map tiles |
| **Server access logs / possible Matomo log import** | App repository and browser-tracking code do not establish Caddy/Apache access-log configuration, host-level Matomo processing, mail/DB backups or retention. | [Server boundary](../operations/server-boundary.md) and deployed operator configuration require separate verification; disabling browser Matomo does not automatically stop server logs or log import |

**Current editorial placement:** New sites use the standalone Legal page
and may expose its links in the Footer. Existing published About/Contact
Legal blocks remain until explicitly removed. Verify discoverability
independently in each Home-gate, mobile and navigation state; do not infer
personal operator details or legal compliance from controller code.

## 7. Source evidence, negative paths and acceptance boundaries

**The following distinctions are mandatory:**

- **Implemented source**: selective committed reads, protected Preview, public media gate, CSP nonce and TDM headers, editorial Legal tabs, Contact persistence and optional Matomo/map code.
- **Residual external-image policy question:** Editor-allowed external Rich Text images can be emitted as `http(s)` URLs by [`CanonicalMediaImageRenderer`](../../app/Domain/Content/CanonicalMediaImageRenderer.php), whereas public CSP `img-src` ordinarily permits only Self/Data/OSM/optional Matomo. A valid externally hosted HTTPS image may therefore be **blocked by CSP in the browser**. Do not weaken CSP with `*`/`unsafe-inline` as a workaround; the allowed external-content product contract needs an explicit decision.
- **Corrected source path:** malformed/unapproved tracking now degrades to strict non-tracking responses, including after Contact persistence; integrated `SecurityHeadersTest` and `ContactWorkflowTest` cover the intended behavior. Actual runtime qualification of `dev@56b4afb8` remains separate.
- **Unverified runtime**: deployment flags, real proxy/HTTP status/Range and TDM header forwarding, actual Layout child Public media regression despite the source fix, hidden Exhibition Description eligibility, SPA/nonce and external-image CSP enforcement, Content gate/SEO behavior, contact/SMTP retry, tracker behavior, legal deep-link accessibility and actual host retention/anonymization.

Authored test sources, including [`SecurityHeadersTest.php`](../../tests/Feature/Public/SecurityHeadersTest.php), [`RightsReservationTest.php`](../../tests/Feature/Public/RightsReservationTest.php), and [`SafeRichTextRendererTest.php`](../../tests/Unit/Content/SafeRichTextRendererTest.php), are **test source**, not a test execution result here. Current isolated acceptance must independently cover ordinary GET/HEAD versus authenticated Preview, original/variant 404→authorized response, invalid Matomo config including Contact POST, actual CSP external-image behavior, the corrected Layout ancestor regression, hidden Exhibition Description media eligibility, page-gate redirects, legal fragment navigation, and third-party network/cookie flows. Production/Validation, ingress/proxy and legal acceptance require their **own** separately authorized operational gate.

Do not infer that declarative crawler reservations, TDM metadata, rich-text safety validation or private Preview authorizations provide universal copyright control, confidentiality or consent compliance.
