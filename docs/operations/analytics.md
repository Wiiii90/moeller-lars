# Analytics contract

This document defines the application boundary for privacy-conscious analytics. Matomo runtime/topology is owned by [`Wiiii90/server-platform`](https://github.com/Wiiii90/server-platform); this repository owns tracking integration, reporting behavior and application-local operational aggregates. Current implementation observations were source-checked at `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46`; they do not establish active deployment flags, actual reporting availability or legal/privacy acceptance.

## Source of truth

Self-hosted Matomo Community/Core is the canonical source for **human visitor analytics**.

The Laravel/PostgreSQL application does not duplicate raw Matomo visits, pageviews or visitor-event history. Application-local `daily_metrics`/operational aggregates are reserved for lightweight operational/error/bot/performance signals and bounded disposable reporting cache where appropriate.

Matomo Cloud or mandatory premium/commercial plugins are not required by the product.

## Tracking and reporting are separate

Runtime capabilities are configured independently:

- `MATOMO_TRACKING_ENABLED`: request browser tracking.
- Browser interactions require the explicit versioned visitor preference. No deployment bypass remains.
- `MATOMO_REPORTING_ENABLED`: independent server-side aggregate reporting.
- `MATOMO_SITE_ID`: server-log visitor reporting website.
- `MATOMO_REPORT_TIMEZONE`: named timezone matching both reporting websites (default `Europe/Berlin`, as configured on Production). Application-local operational request counts retain their independent UTC calendar dates.
- `MATOMO_EVENT_SITE_ID`: distinct browser-interaction website; an absent or conflicting ID disables browser collection and marks event reports unavailable. The reporting identity must have read access to both. The platform operator must also ensure the event website differs from the technical log website.

Enable browser interaction preferences only after review of actual privacy disclosures and retention. Only a positive visitor choice enables collection.

Validation may deliberately use:

```text
MATOMO_TRACKING_ENABLED=false
MATOMO_REPORTING_ENABLED=true
```

with a restricted read-only Reporting API identity. This allows dashboard review without recording Validation browser traffic as Production human traffic.

Tracking and reporting independently fall back to legacy `MATOMO_ENABLED` only when their respective current setting is absent. Consent never falls back to a configuration flag. [MatomoConfiguration](../../app/Domain/Analytics/MatomoConfiguration.php) validates an absolute HTTP(S) endpoint without credentials, query, fragment, whitespace/control characters or backslash; a positive integer Site ID; and, for reporting, a token and integer timeout/cache bounds. Production requires HTTPS; browser tracking always requires HTTPS. See [runtime boundaries](../architecture/application-runtime-boundaries.md) for effective startup configuration checks.

Reporting credentials/tokens remain server-side secrets. `SecurityHeaders` resolves a single eligible browser configuration before the downstream request. Only an eligible ordinary Public document carries `body[data-matomo-tracking]`, base URL and Site ID; Preview never does. The same validated origin is admitted into Public CSP script/connect/image sources. A retained SPA head node cannot enable tracking. `resources/js/matomo.js` loads one tracker for the endpoint/site identity and owns minimized link/download tracking and declarative events only. There is no automatic pageview or heartbeat: Matomo event requests can themselves create visits, so the browser uses its distinct event website. Traffic summaries and geography continue to use only the log-import visitor website.

## Failure isolation

A Matomo **network outage or Reporting API failure** must not prevent public page rendering, Contact submission correctness, admin authentication, ordinary editorial work or Media/Storage/Page operations. Reporting uses bounded timeouts and caching; failures may produce unavailable/stale metrics without taking down the admin dashboard.

**Fail closed on malformed or unapproved browser tracking:** `browserTracking()` returns null, Public rendering and Contact responses continue under strict non-tracking CSP, and no tracking body marker is emitted. This replaces the earlier post-handler CSP exception. Reporting may remain enabled independently. Invalid reporting configuration is checked before cached reads; errors expose generic unavailable messages rather than private settings. Integrated [SecurityHeadersTest](../../tests/Feature/Public/SecurityHeadersTest.php) and [ContactWorkflowTest](../../tests/Feature/Public/Contact/ContactWorkflowTest.php) cover malformed/disabled/approved tracking, Preview exclusion, strict CSP and one successfully persisted Contact response with malformed tracking.

## Browser-local operator exclusion

The top-right Admin Settings dialog exposes an Analytics toggle using the existing Edit autosave boundary. The control reads the actual browser cookie, not an account field. It sets or expires the host-only `ml_analytics_exclude=1` cookie with path `/`, Secure, HttpOnly and SameSite=Lax. The one-year lifetime is renewed on a successful Settings save while enabled. Clearing cookies removes the exclusion; signing out does not. No user identity, database preference, tracking activation or additional requests are introduced.

Caddy reads the literal marker before the application and exports only the Boolean `operator_excluded` flag. The platform normalizer excludes marked requests from the human visitor import (reporting site 1), not the separate technical import (site 2). Private routes are independently excluded from Matomo export. The setting does not remove previously imported visits and does not change browser tracking consent or deployment flags. The same marker prevents browser tracker initialization even if tracking is configured.

The Analytics workspace presents aggregate application-side public document requests in the searchable Traffic detail report, independently of Matomo availability: unclassified visitor candidates, recognized bots, and excluded browser requests. These are mutually exclusive request counts, not Matomo visits or identified persons. Only successful ordinary public HTML GET routes are counted; prefetch and private routes are excluded. The existing operational metric batch stores daily totals without browser identifiers or request history. The first recorded date is shown so periods before deployment do not imply a complete historical classification. Bot detection remains heuristic, and these application counters are not an ingress-wide reconciliation. Browser interaction collection is identified as disabled in the affected empty or unavailable interaction report, not as a separate workspace banner; previously collected data in the configured event website, if present, remains reportable. Actual ingress, daily import and report acceptance require the platform verification in server-platform #55 and application #222.

## Human event taxonomy

The public tracker records sanitized link/download behavior and deliberately named artist-site interactions, not automatic pageviews, such as:

- `artwork_open`
- `artwork_zoom_used`
- `artwork_next`
- `artwork_previous`
- `exhibition_view`
- `exhibition_external_click`
- `exhibition_directions_click`
- `blog_view`
- `email_click`
- `contact_submit_success`

Event values may identify already-public editorial content where useful, but must never include form message contents, visitor names/email addresses, admin IDs, credentials/tokens or other unnecessary personal/private values.

High-frequency interactions such as zoom should be de-duplicated/bounded rather than emitted for every wheel/pinch increment.

## Reporting dashboard

`/admin/analytics` is an application-owned artist dashboard backed by Matomo's Reporting API rather than a second analytics database.

Supported aggregate reporting includes, where Matomo provides it:

- visits and unique visitors;
- actions/pageviews and actions per visit;
- average visit duration and bounce rate;
- current-range versus previous-range context;
- trends for Today, 7d, 30d and 12m;
- acquisition/referrer/channel information;
- country/continent geography;
- visitor behavior such as new/returning visits, visit-duration bands, pages per visit, local visit time and day of week;
- device class, browser and operating-system aggregates;
- landing/exit/content paths;
- downloads/outbound links/site search where available;
- artist interaction events and content attention.

[MatomoReportingClient](../../app/Domain/Analytics/MatomoReportingClient.php) sends one bounded `API.getBulkRequest` form POST with the server-side token per live range fetch. Cache schema 13 uses an HMAC of the validated base URL, visitor and event Site IDs, reporting timezone and token keyed by the application key, plus report end date, range preset and freshness (`fresh`, `stale`, `refreshing`). Defaults are a five-second timeout, 600-second fresh cache and 86,400-second stale cache (validated integer ranges 1–30, 1–3600 and 60–604800 respectively). Validate configuration before reading even a previously successful cache. Fresh hits avoid remote requests; failure returns only compatible stale data or unavailable. Disabled reporting does not fetch reports. The visit summary is required; absent optional reports produce availability/warnings, not fabricated zeroes.

The ten detail views (Content, Traffic, Geography, Acquisition, Behavior, Interactions, Artwork, Artwork exposure, Content interactions and Technology), search and pagination project the already loaded report or local traffic aggregates. Traffic shows request counts, shares of classified requests and the first recorded day. The six visitor metrics remain the only metric strip; loading/unavailable states belong to the affected metric, stage pane or detail-table empty state. Changing the range reloads it; switching detail views does not issue another Matomo request. Detail tables support 25, 50 and 100 rows per page of the returned bounded aggregate set. Do not transfer disposable reporting cache across environments; endpoint, credentials, site and date changes cannot reuse the old cache identity. `DeferMatomoReporting` stages a compatible stale/loading result for 60 seconds and dispatches a background refresh after the downstream response under a 30-second refresh marker. `RefreshMatomoReporting` verifies current identity, preset and enabled state, clears its marker and does not refresh stale identities. Cache/queue failures cannot replace a completed response or replay a failing downstream action. [AnalyticsReportProjectionTest](../../tests/Feature/Admin/Analytics/AnalyticsReportProjectionTest.php) covers identity changes, disabled/malformed settings, obsolete refresh, downstream exception and optional scheduling failure.

Human analytics and local operational health remain visually/conceptually distinct.

Matomo may not provide every metric for every arbitrary range. In particular, range-level unique visitor counts may be unavailable depending on Matomo processing/configuration. The application shows such a metric as unavailable rather than manufacturing it from incompatible daily values. Log-derived unique visitor counts are estimates of recognized visitor identities, not counts of distinct people. The Overview and Analytics metric identify them as estimated visitors. New/returning classifications are also estimates. Caddy's visitor-log import deliberately removes referrers and query strings; acquisition reports can therefore only represent any historically collected referral data, not a complete current acquisition breakdown. Missing daily series values remain null, not zero.

## Data minimization

- No clear-IP visitor list in the artist admin.
- Collection-time minimization is distinct from reporting labels: `publicTrackingUrl()` keeps same-origin paths without query/fragment and reduces other origins and initial referrers to origin. `minimizeTrackingRequest()` sanitizes the outgoing `url`, `urlref`, `link` and `download` parameters and removes campaign/search parameter families. The tracker disables cookies, browser-feature detection and campaign parameters, honors Do Not Track, and delegates link events without recording private internal route links. SDK/server behavior, actual request payloads, retention and anonymization still require real enabled-runtime verification. Report display sanitization remains separate; it is not a universal secret scrubber.
- Do not add fingerprinting to improve device/user accuracy.
- Raw IP/user-agent/security logs, when operationally required, remain in bounded infrastructure logging rather than being copied into editorial analytics tables.
- Contact form data is not analytics payload.

The native public preference form stores a versioned choice in a host-only secure cookie for 180 days. Only consented ordinary public documents carry the tracking marker and tracking origin. The tracker checks the current cookie before each event; withdrawal uses a full navigation. Server access statistics are independent. Browser/network and legal acceptance remain required.

## Operational metrics

Local application/platform aggregates may cover:

- request/status/error counts;
- response-time summaries;
- admin request health;
- upload/storage failures;
- bot/suspicious-request families;
- deployment/storage health signals.

They do not become a shadow human visitor analytics database.

Full access-log import, if used for operational/bot analysis, is a platform responsibility and must remain separated from the human Matomo Website/reporting identity.

## Retention principles

Retention values are operational/privacy targets, not immutable legal mandates. Prefer the shortest retention that preserves useful product/operations value.

Typical targets may include:

- detailed Matomo visit data: short/medium retention such as ~90 days;
- longer-lived aggregate trends when useful for year-over-year reporting;
- local operational aggregates: bounded historical retention;
- raw application/ingress logs: short retention appropriate to operations/security.

The authoritative deployed retention configuration belongs to the relevant platform/Matomo configuration, not this prose document.

## Ownership

`moeller-lars` owns:

- browser tracking integration and semantic event taxonomy;
- tracking/reporting feature flags;
- Matomo Reporting API client and artist dashboard;
- safe labeling/data minimization in the application UI;
- application-local operational aggregates;
- failure-isolation behavior.

`server-platform` owns:

- Matomo service/database runtime;
- persistence/backups;
- networking/ingress;
- runtime secrets/reporting token injection;
- resource limits;
- archiving/retention jobs;
- upgrades/health/monitoring;
- platform access/log pipelines.

## Performance

Fresh cached Analytics navigation belongs to the normal admin performance budget. A deliberate live Reporting API cache miss is an external operation and is measured separately.

Prefer bounded/bulk API retrieval over many sequential requests when supported. See [ADMIN-PERFORMANCE.md](../admin/performance.md).

## Official references

- [Matomo Reporting API](https://developer.matomo.org/guides/reporting-api)
- [Matomo JavaScript tracker](https://developer.matomo.org/guides/tracking-javascript-guide)
- [Matomo user permissions](https://developer.matomo.org/guides/permissions)
- [Matomo API token guidance](https://matomo.org/faq/general/faq_114/)
- [Matomo privacy configuration](https://matomo.org/faq/general/configure-privacy-settings-in-matomo/)
- [Matomo IP anonymisation](https://matomo.org/faq/general/how-does-ip-address-anonymisation-work-in-matomo/)

Geography retains Matomo country codes and requests all archived country rows for the current and previous equal-length periods. Flag files are vendored locally outside blocked dependency paths; unsupported territory codes remain text. The map uses bounded area-scaled markers and four relative shading levels, with selected-country details and available previous-period visit counts. Unavailable comparisons are not fabricated. Shape selection uses one delegated handler, and arrival animations are limited to twelve markers. No external runtime asset request or additional Reporting API round trip is introduced.

The Analytics page consumes an initially deferred loading report using at most five visible-page refresh attempts at three-second intervals. Polling stops when a report is available or the bounded attempt count is reached; range selection resets the attempts. No continuous worker or browser-triggered Matomo archiving is added. A loading or unavailable report is explicitly labelled rather than implying zero visits.


### Interaction collection on the hotfix branch

The event-only tracker records explicit interactions without generating additional pageviews or heartbeats; pageview totals continue to originate in server log imports. Artwork impressions and visible time represent loaded media in the viewport (at least 25% visible), not gaze or verified human attention. Visible intervals of at least three seconds are reported separately from the artwork viewer's existing attention events. Gallery page views and hero navigation, exhibition opening, exhibition visibility and external actions, and blog reading events use stable content identifiers. Named content event reports share the expanded action report with artwork metrics; unavailable subtables are not interpreted as zero. The public choice is persisted for 180 days and may be changed without granting access to gated content. Already-open public documents must be reloaded after changing the separate administrator browser exclusion. The event site must be distinct from both server-log sites. Enable collection only after deploying the new consent-aware application and provisioning its event site and read-only reporting access. Production browser validation and privacy review remain required.
