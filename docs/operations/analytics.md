# Analytics contract

This document defines the application boundary for privacy-conscious analytics. Matomo runtime/topology is owned by [`Wiiii90/server-platform`](https://github.com/Wiiii90/server-platform); this repository owns tracking integration, reporting behavior and application-local operational aggregates. Current implementation observations were source-checked at `dev@47f1b084a80f05b12407bcfa42e439e8dcec447b`; they do not establish active deployment flags, actual reporting availability or legal/privacy acceptance.

## Source of truth

Self-hosted Matomo Community/Core is the canonical source for **human visitor analytics**.

The Laravel/PostgreSQL application does not duplicate raw Matomo visits, pageviews or visitor-event history. Application-local `daily_metrics`/operational aggregates are reserved for lightweight operational/error/bot/performance signals and bounded disposable reporting cache where appropriate.

Matomo Cloud or mandatory premium/commercial plugins are not required by the product.

## Tracking and reporting are separate

Runtime capabilities are configured independently:

- `MATOMO_TRACKING_ENABLED`
- `MATOMO_REPORTING_ENABLED`

Production may enable both.

Validation may deliberately use:

```text
MATOMO_TRACKING_ENABLED=false
MATOMO_REPORTING_ENABLED=true
```

with a restricted read-only Reporting API identity. This allows dashboard review without recording Validation browser traffic as Production human traffic.

The two flags independently fall back to the legacy `MATOMO_ENABLED` only when their respective current setting is absent. [MatomoConfiguration](../../app/Domain/Analytics/MatomoConfiguration.php) validates an absolute base URL, a positive Site ID and, for server reporting, a nonempty API token. Production requires HTTPS; Public content security policy (CSP) additionally requires an HTTPS origin for enabled tracking. The production entrypoint still tests only the legacy enable flag: see the [runtime boot discrepancy](../architecture/application-runtime-boundaries.md#matomo-boot-validation-versus-current-feature-flags).

Reporting credentials/tokens remain server-side secrets and must never be exposed to browser code or committed to Git. The public layout emits the base URL and Site ID only when browser tracking is configured and the request is not an artist Preview; `resources/js/matomo.js` then loads the tracker and enables link tracking and a 15-second heartbeat. This is separate from the protected Validation environment's runtime tracking flag.

## Failure isolation

A Matomo **network outage or Reporting API failure** must not prevent public page rendering, Contact submission correctness, admin authentication, ordinary editorial work or Media/Storage/Page operations. Reporting uses bounded timeouts and caching; failures may produce unavailable/stale metrics without taking down the admin dashboard.

A malformed **enabled tracking configuration** is different. Reconfirmed in current `SecurityHeaders`: it rejects an absent/invalid/non-HTTPS Matomo origin while constructing Public CSP **after** the downstream request handler. A valid Contact POST can therefore persist or send a message before its HTTP response fails. This is a [source-only negative case](../architecture/public-security-privacy-boundaries.md#2-response-headers-strict-public-csp-and-protected-preview), not observed Production behavior or acceptable failure isolation. The layout also validates tracking configuration before emitting it. Configuration preflight and actual HTTP regression tests remain open on `dev`/`testing`; weakening the strict CSP is not a fix.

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

[MatomoReportingClient](../../app/Domain/Analytics/MatomoReportingClient.php) sends one bounded `API.getBulkRequest` form POST with the server-side token per live range fetch. Its schema-versioned fresh/stale cache is keyed by Site ID and range preset. Defaults are a five-second request timeout, 600-second fresh cache and 86,400-second stale cache (configurable within the validation bounds in MatomoConfiguration). A fresh hit avoids a remote request; on live failure a compatible retained stale report is returned as stale, otherwise reporting becomes unavailable. Disabled reporting does not fetch reports. The current visit summary is required; individual missing optional reports are recorded in `report_availability` and warnings, not presented as observed zeroes.

The seven detail views (Content, Geography, Acquisition, Behavior, Interactions, Artwork and Technology), search and pagination project the already loaded report. Changing the range reloads it; switching detail views does not issue another Matomo request. Detail tables support 25, 50 and 100 rows per page of the returned bounded aggregate set, not unbounded remote browsing. For environment changes, do not transfer the disposable reporting cache or assume a Site ID identifies the same Matomo instance: cache keys do not incorporate the base URL. Clear/rebuild this state through the approved environment transition rather than treating a cached result as proof of the new connection.

Human analytics and local operational health remain visually/conceptually distinct.

Matomo may not provide every metric for every arbitrary range. In particular, range-level unique visitor counts may be unavailable depending on Matomo processing/configuration. The application shows such a metric as unavailable rather than manufacturing it from incompatible daily values.

## Data minimization

- No clear-IP visitor list in the artist admin.
- Reporting labels are normalized for display: content URLs become paths, external URLs become host/path, and ordinary nonempty suffixes beginning with `?` or `#` are stripped where the normalizer can do so. This is not a universal secret scrubber or collection-time filter. The browser tracker currently passes `window.location.href` as the custom URL; the actual tracker/server-side exclusion of unnecessary query parameters and other personal data must be verified before an enabled rollout. Do not equate dashboard label sanitization with Matomo retention or anonymization.
- Do not add fingerprinting to improve device/user accuracy.
- Raw IP/user-agent/security logs, when operationally required, remain in bounded infrastructure logging rather than being copied into editorial analytics tables.
- Contact form data is not analytics payload.

Consent/cookie behavior depends on the actual deployed Matomo/privacy configuration and applicable legal requirements and must be reviewed before Production. This repository does not make a blanket legal claim that consent is always required or always exempt.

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
