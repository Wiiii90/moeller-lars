# Analytics contract

This document defines the application boundary for privacy-conscious analytics. Matomo runtime/topology is owned by [`Wiiii90/server-platform`](https://github.com/Wiiii90/server-platform); this repository owns tracking integration, reporting behavior and application-local operational aggregates. Current implementation observations were source-checked at `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46`; they do not establish active deployment flags, actual reporting availability or legal/privacy acceptance.

## Source of truth

Self-hosted Matomo Community/Core is the canonical source for **human visitor analytics**.

The Laravel/PostgreSQL application does not duplicate raw Matomo visits, pageviews or visitor-event history. Application-local `daily_metrics`/operational aggregates are reserved for lightweight operational/error/bot/performance signals and bounded disposable reporting cache where appropriate.

Matomo Cloud or mandatory premium/commercial plugins are not required by the product.

## Tracking and reporting are separate

Runtime capabilities are configured independently:

- `MATOMO_TRACKING_ENABLED`: request browser tracking.
- `MATOMO_TRACKING_WITHOUT_CONSENT_APPROVED`: explicit Boolean approval, false by default; required in addition to the tracking flag because the visitor consent UI remains deferred.
- `MATOMO_REPORTING_ENABLED`: independent server-side aggregate reporting.

Production may enable browser tracking only after the actual operator/legal review establishes that prior consent is not required for the selected configuration. The approval flag records that decision; it is not visitor consent or a legal determination by the application.

Validation may deliberately use:

```text
MATOMO_TRACKING_ENABLED=false
MATOMO_REPORTING_ENABLED=true
```

with a restricted read-only Reporting API identity. This allows dashboard review without recording Validation browser traffic as Production human traffic.

Tracking and reporting independently fall back to legacy `MATOMO_ENABLED` only when their respective current setting is absent. Approval never falls back to the legacy flag. [MatomoConfiguration](../../app/Domain/Analytics/MatomoConfiguration.php) validates an absolute HTTP(S) endpoint without credentials, query, fragment, whitespace/control characters or backslash; a positive integer Site ID; and, for reporting, a token and integer timeout/cache bounds. Production requires HTTPS; browser tracking always requires HTTPS. See [runtime boundaries](../architecture/application-runtime-boundaries.md) for effective startup configuration checks.

Reporting credentials/tokens remain server-side secrets. `SecurityHeaders` resolves a single eligible browser configuration before the downstream request. Only an eligible ordinary Public document carries `body[data-matomo-tracking]`, base URL and Site ID; Preview never does. The same validated origin is admitted into Public CSP script/connect/image sources. A retained SPA head node cannot enable tracking. `resources/js/matomo.js` loads one tracker for the endpoint/site identity and owns minimized link/download tracking, declarative events and the 15-second heartbeat; no parallel automatic raw-URL link tracking.

## Failure isolation

A Matomo **network outage or Reporting API failure** must not prevent public page rendering, Contact submission correctness, admin authentication, ordinary editorial work or Media/Storage/Page operations. Reporting uses bounded timeouts and caching; failures may produce unavailable/stale metrics without taking down the admin dashboard.

**Fail closed on malformed or unapproved browser tracking:** `browserTracking()` returns null, Public rendering and Contact responses continue under strict non-tracking CSP, and no tracking body marker is emitted. This replaces the earlier post-handler CSP exception. Reporting may remain enabled independently. Invalid reporting configuration is checked before cached reads; errors expose generic unavailable messages rather than private settings. Integrated [SecurityHeadersTest](../../tests/Feature/Public/SecurityHeadersTest.php) and [ContactWorkflowTest](../../tests/Feature/Public/Contact/ContactWorkflowTest.php) cover malformed/disabled/approved tracking, Preview exclusion, strict CSP and one successfully persisted Contact response with malformed tracking.

## Human event taxonomy

The public tracker may record normal page views/link/download behavior plus deliberately named artist-site interactions such as:

- `artwork_open`
- `artwork_zoom_used`
- `artwork_next`
- `artwork_previous`
- `exhibition_view`
- `exhibition_external_click`
- `exhibition_directions_click`
- `blog_view`
- `email_click`
- `instagram_click`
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

[MatomoReportingClient](../../app/Domain/Analytics/MatomoReportingClient.php) sends one bounded `API.getBulkRequest` form POST with the server-side token per live range fetch. Cache schema 8 uses an HMAC of the validated base URL, Site ID and token keyed by the application key, plus report end date, range preset and freshness (`fresh`, `stale`, `refreshing`). Defaults are a five-second timeout, 600-second fresh cache and 86,400-second stale cache (validated integer ranges 1–30, 1–3600 and 60–604800 respectively). Validate configuration before reading even a previously successful cache. Fresh hits avoid remote requests; failure returns only compatible stale data or unavailable. Disabled reporting does not fetch reports. The visit summary is required; absent optional reports produce availability/warnings, not fabricated zeroes.

The seven detail views (Content, Geography, Acquisition, Behavior, Interactions, Artwork and Technology), search and pagination project the already loaded report. Changing the range reloads it; switching detail views does not issue another Matomo request. Detail tables support 25, 50 and 100 rows per page of the returned bounded aggregate set. Do not transfer disposable reporting cache across environments; endpoint, credentials, site and date changes cannot reuse the old cache identity. `DeferMatomoReporting` stages a compatible stale/loading result for 60 seconds and dispatches a background refresh after the downstream response under a 30-second refresh marker. `RefreshMatomoReporting` verifies current identity, preset and enabled state, clears its marker and does not refresh stale identities. Cache/queue failures cannot replace a completed response or replay a failing downstream action. [AnalyticsReportProjectionTest](../../tests/Feature/Admin/Analytics/AnalyticsReportProjectionTest.php) covers identity changes, disabled/malformed settings, obsolete refresh, downstream exception and optional scheduling failure.

Human analytics and local operational health remain visually/conceptually distinct.

Matomo may not provide every metric for every arbitrary range. In particular, range-level unique visitor counts may be unavailable depending on Matomo processing/configuration. The application shows such a metric as unavailable rather than manufacturing it from incompatible daily values.

## Data minimization

- No clear-IP visitor list in the artist admin.
- Collection-time minimization is distinct from reporting labels: `publicTrackingUrl()` keeps same-origin paths without query/fragment and reduces other origins and initial referrers to origin. `minimizeTrackingRequest()` sanitizes the outgoing `url`, `urlref`, `link` and `download` parameters and removes campaign/search parameter families. The tracker disables cookies, browser-feature detection and campaign parameters, honors Do Not Track, and delegates link events without recording private internal route links. SDK/server behavior, actual request payloads, retention and anonymization still require real enabled-runtime verification. Report display sanitization remains separate; it is not a universal secret scrubber.
- Do not add fingerprinting to improve device/user accuracy.
- Raw IP/user-agent/security logs, when operationally required, remain in bounded infrastructure logging rather than being copied into editorial analytics tables.
- Contact form data is not analytics payload.

No visitor-consent controller has been accepted or implemented. Default-off tracking requires explicit deployment approval for tracking without prior consent; if consent is required, leave browser tracking disabled until a separately approved consent mechanism is verified. Reporting remains independent. [matomo.test.mjs](../../tests/js/matomo.test.mjs) contains synthetic tests for collection minimization, absent/malformed eligibility, SPA disposal and identity stability; the integrated source does not prove actual SDK/browser/network or legal acceptance.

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
