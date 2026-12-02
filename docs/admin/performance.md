# Artist admin performance budget

This document defines the durable performance contract for the authenticated artist admin. It is about request/query/runtime behavior and browser responsiveness, not visual design or a one-off investigation diary.

## Normal warmed transitions

For representative data on Validation, ordinary warmed navigation/actions should remain comfortably interactive.

Target server response time for normal warmed Dashboard, Pages, Artwork/Gallery, Storage, cached Analytics and ordinary Livewire actions:

- **target:** <= 500 ms;
- repeated warmed responses >= 1 s require investigation;
- repeated warmed responses >= 2 s are a release-blocking regression unless the action is explicitly documented as an external/authoritative operation.

Browser wall-clock behavior remains authoritative. Fast server timings do not prove good UX if request/asset queueing or repeated Livewire work visibly stalls the page.

## Browser-reported latency is evidence

When the user reports that the first Settings/Edit/selection action takes a long time, treat that as a product/performance finding.

Do not dismiss it as “just Docker”. Local Docker may amplify latency, but the investigation must still inspect the source path for:

- repeated resolver/settings fetches;
- eager MediaAsset option loading/preloading;
- broad content/reference scans;
- N+1 relationship access;
- filesystem walks;
- repeated aggregate queries;
- synchronous telemetry writes;
- external Matomo/geocoding/network calls.

A fix should be source-justified. Do not introduce arbitrary caching before identifying the repeated/expensive work.

## Query behavior

- list/tree rendering must not introduce row-scaled query counts where data can be eager-loaded/aggregated;
- relationship labels, thumbnails, usage counts and ordering affordances should use bounded projections;
- presentation helpers should not hide DB I/O where callers expect pure projection;
- repeated expensive aggregates on one render path should be consolidated or cached when freshness permits;
- defer catalog option reads until the relevant controls actually render; reuse unchanged client option data without a second picker or stale cross-mutation cache;
- when canonical ordering/filtering requires a complete dataset, project only needed columns and defer page-local media relations until after pagination where the complete dataset does not need them; consolidate eligibility reads without replacing locked mutation checks;
- reuse a validated media variant or resolved component within the same presentation while retaining preview integrity, ownership, publication and alternative-text requirements;
- performance tests protect fanout/query invariants rather than fragile wall-clock numbers.

## Home

Opening a small settings dialog should not rebuild or requery the complete Home workspace unnecessarily.

The current Home workspace hydrates the settings identity/template/scalar configuration during workspace reload so opening Settings can fill from existing Livewire state rather than performing another settings query merely to open the modal.

Media selection stays lazy through central `MediaAssetSelect`; do not replace this with a full-library preload.

## Site navigation and Pages

The canonical Site Section tree supplies the shared persisted identity and ordering rules. Each consumer builds its own purpose-specific projection from required Site Section data and eager presentation relations; do not infer one shared query, cache or identical inclusion policy across consumers.

- Sidebar and Pages should not independently rebuild incompatible tree rules;
- `SiteNodePresentation` remains query-free;
- ordering capabilities should reuse bounded projection rather than issue one query per row/action affordance.

**Current Pages listing source (checked through `dev@415d4c53`):** [SitePages::loadSections()](../../app/Filament/Pages/SitePages.php) loads the ordered root Site Sections with their Custom Page settings and ordered direct children. It derives the ordinary children once per root, excluding the component-owned editor Page IDs, and constructs the full management projection **before** applying search/type/status filters or slicing the root groups for pagination. The Stage navigation uses that full projection; the table uses the filtered/paged groups. A paginated table is not evidence that the underlying tree read is paginated. Sidebar projection is independently owned by `SiteNavigation`; its rules for embedded editor Pages differ intentionally.

The row-level content-deletion prerequisites are now batched by `contentDeletionBlockers()` across this full ordinary management projection. It gathers distinct relevant hidden Gallery category IDs and all deletable Journal Page IDs, then uses at most one distinct owner-ID query per content table: Artworks by `artwork_category_id`, Blog Posts and Exhibitions by `site_section_id`. Empty ID sets skip the corresponding query family. Journal entries of either template block deletion even if their template is currently inactive. Each row consumes the resulting in-memory blocker set rather than issuing its own `exists()` queries. Protected Home and non-deletable types do not participate. Publication-state rejection precedes content-blocker help for non-Journal Pages.

This projection supplies the Delete affordance/help, not an authorization receipt or a complete cascade preflight. The domain services independently revalidate locked current records on deletion; see [confirmation and cascade boundaries](dialogs.md#confirm). The change removes the per-row content-existence query pattern only; it does not establish a total SQL count, eliminate every possible query source or prove faster browser transitions. [PageListingAndSelectionTest](../../tests/Feature/Admin/Pages/PageListingAndSelectionTest.php) contains the integrated regression `batches page content deletion prerequisites across roots and ordinary children`, covering ordinary child/root rows, inactive-template entries and refreshed eligibility after removing blocking records. The accepted test source no longer asserts an exact distinct-query count. The batching mechanism is source-reviewed; actual query-budget measurement remains separate.

**Current public navigation candidate filter (source checked through `dev@7634d701`):** [PublicNavigationService::items()](../../app/Domain/Content/PublicNavigationService.php) narrows the Custom Page settings read in PostgreSQL before materializing the component documents. It retains settings whose `blocks` JSON array contains at least one object of a type in `CustomPageSetting::EMBEDDED_COMPONENT_TYPES` (Gallery, Hero Artworks, Blog or Exhibitions), plus non-array shapes for the existing model's handling. It requests only `site_section_id` and `blocks`. The [model](../../app/Models/CustomPageSetting.php) still owns `componentPageIds()`: it reads the canonical list, extracts numeric Page IDs from recognized embedded component types and deduplicates them. The service combines those IDs and excludes them from its published Site Section query. Hidden owners must participate in this exclusion; the candidate filter is not a publication filter, a text search, a replacement identity extractor or a second menu model.

The visible menu policy is unchanged: embedded editor Pages never become independent menu destinations, while a published ordinary child of an excluded parent can become a root. See [Public site navigation](../public/site.md#site-navigation). [CustomPageRoutingTest](../../tests/Feature/Admin/Pages/CustomPageRoutingTest.php) adds coverage for all four embedded types, a hidden then published owner, an ordinary published child and an unrelated Text component containing embedded-type words. This narrows settings materialization only; no index use, bounded database scan, cache hit rate or measured latency improvement is established. The regression test was inspected but not executed here.

**Embedded Page rendering (source checked through `dev@f19ebc7f`):** [CustomPageEmbeddedContent](../../app/Domain/Content/CustomPageEmbeddedContent.php) now returns the resolved `SiteSection` from `assertValid()` and reuses it in `presentation()`, instead of resolving the same child identity twice. The required owner, recognized embedded type, matching child ID/parent/template and published child state remain enforced by the existing validation/resolution path. Editorial cleanup may retain a permitted obsolete reference, but public presentation returns no content for an invalid or unpublished child. This is reuse of one validated record inside one rendering operation, not a cross-request cache or a bypass of visibility checks. Native Gallery/Hero/Journal content queries still execute as needed. [CustomPageComponentsTest](../../tests/Integration/Content/CustomPageComponentsTest.php) now contains the four-template regression `creates an owned native child page for every embedded complete template and refuses foreign reassignment`, which exercises native creation, ownership, rename/publication, invalid references, no-op and hidden child presentation. The previous explicit single child-identity-query assertion is not present in the accepted Testing source. Reuse remains source-confirmed; a measured query-count guarantee is not established by this regression.

**Integrated Custom Page validation (`dev@56b4afb8`):** `CustomPageEditorialService::persist()` normalizes and compares document fingerprints. Changed documents use the existing `CustomPageSetting` saving hook for editable validation; unchanged documents validate explicitly and return false without a save/audit. This removes a redundant validation pass, not the domain gate. `CustomPageEmbeddedContent::presentations()` now uses the shared `visibleComponents()` traversal; `presentation()` continues to reuse its validated child Page. The existing [CustomPageComponentsTest](../../tests/Integration/Content/CustomPageComponentsTest.php) includes changed/unchanged validation and rollback behavior; exact query counts and timing are not measured by this source review.

## Journal listing and metrics

**Current Blog metrics source (checked through `dev@a4c3d774`):** [JournalWorkspace::loadPostMetrics()](../../app/Filament/Pages/JournalWorkspace.php) now requests a database-side `count(*)` grouped by state for the current Site Section. It no longer hydrates all Blog Post models merely to count Published, Scheduled, Draft and Unpublished entries. Absent state groups produce zero; summing all groups supplies both the unfiltered entry count and Total metric. These are Working-state counts, not counts of entries currently visible on LIVE. The separate 30-day Reads metric continues to use the existing Artist Reporting service.

**Current Blog listing source (checked through `dev@f19ebc7f`):** `loadPosts()` counts the filtered query, then joins a section-scoped subquery computing `row_number() over (order by position, id)` and `count(*) over ()`. The subquery ranks the entire Journal before the outer search/status filters and pagination. The page query returns the selected Blog Post rows with their canonical one-based ranks and total sibling count; Cover media/variants remain eager-loaded. This replaces the former complete ordered-ID `pluck()` and in-memory rank map, preserving Move up/down bounds independently of filtered results. Search/status changes reload the listing without recalculating the unfiltered metrics. The database may still rank all posts in the section: removal of the full ID transfer does not prove bounded database work, an improved query plan or a measured latency reduction.

Exhibitions are intentionally different: `loadExhibitionMetrics()` still reads the section's ID, state and partial-date fields and computes Current/Upcoming via the existing `temporalState()` owner using one reference time. Do not substitute Blog-style state grouping for calendar classification. This is a source comparison, not measured SQL latency or total query count; no regression tests were executed in this review.

**Current Journal media rendering work (source checked through `dev@47f1b084`):** [JournalMediaRenderer::render()](../../app/Domain/Content/JournalMediaRenderer.php) resolves visible caption credit and effective copyright only when `showCaption` is enabled. The existing independent copyright/inheritance flags still govern a visible caption; stored metadata and accessible alternative text are unchanged. Resolve the original media URL once when inline video playback or the viewer requires it, reusing the URL for both video source and viewer attributes. A plain image without the viewer needs only its existing preview variant URL. This is per-render avoidance of unnecessary resolution, not a new cache, a relaxation of media authorization or removal of other relation/variant queries. [JournalMediaCaptionTest](../../tests/Integration/Content/JournalMediaCaptionTest.php) checks hidden-caption accessibility and the same resolved address in the video source and viewer attributes. The earlier mocked exactly-once URL resolution assertion is absent from the accepted Testing source; reuse remains visible in the renderer. No latency or invocation-count measurement is inferred from these assertions. The [Public Journal contract](../public/site.md#journals) remains the authority for visual composition.

**Exhibition listing (source reviewed at `dev@76121aae`):** `JournalWorkspace::loadExhibitions()` applies Site Section, state and search predicates to a lightweight Exhibition projection. Timing filtering and chronology are evaluated in memory using one request-local date; `ExhibitionChronology::order()` computes each object's sort key once before comparison. The filtered collection is counted and paginated before loading Cover usages with their MediaAsset variants. This avoids loading Cover relationships for every matching Exhibition; it does not eliminate the full matching lightweight record set or separate unfiltered metrics query. The canonical [chronology](../content/exhibitions.md#automatic-exhibition-chronology) remains independent of Gallery-media order and Blog manual positions. No query-count, memory or browser latency benchmark has been run here.

**Blog dialog movement availability (`dev@56b4afb8`):** [JournalEntryOrderService::movementAvailability()](../../app/Domain/Content/JournalEntryOrderService.php) reads the current record's ID/position within its section, then uses two scoped neighbor-existence queries under canonical `(position, id)` ordering. A missing target disables both directions. `JournalWorkspace` uses this read for dialog actions rather than materializing all ordered IDs; actual mutation locks, normalized positions and audit remain unchanged. [JournalOrderingTest](../../tests/Feature/Admin/Journal/JournalOrderingTest.php) includes `reads Blog movement availability from the persisted timeline without changing it`. No index-plan or latency claim.

## Filesystem and storage accounting

- normal Dashboard/Storage navigation must not recursively walk the entire media filesystem;
- display capacity may use bounded cache/snapshot;
- explicit refresh and upload admission may perform authoritative measurement;
- upload admission never trusts stale display cache for quota enforcement.

## Storage media library

**Current source through `dev@6a85476e` (1 December 2026):** [`ListMediaAssets::mount()`](../../app/Filament/Resources/MediaAssets/Pages/ListMediaAssets.php) performs two distinct operations:

- **`loadLibrary()`** queries one bounded page (**25 / 50 / 100**, default **50**) and eager-loads the structured Artwork/Journal/Site Identity relations for those rows; it renders a canonical preview and each file's real reference/usage count. Pagination, search and filter changes rerun the library query, not an unbounded page-sized Image gallery.
- **`loadStorageOverview()`** uses [`StorageWorkspaceOverview::snapshot()`](../../app/Filament/Support/StorageWorkspaceOverview.php) and the existing **cached capacity measurement**. If available, `analyze()` resolves the measured original keys and their registered Asset references for the area distribution and concrete targets. Thus avoiding a new full **filesystem traversal** on normal mount **does not mean** the Storage overview performs no whole-library **database/reference analysis**. Dashboard's compact capacity widget uses its own cached-snapshot-only path and must not silently inherit this Storage-specific reference work.

[`MediaReferenceCatalog::contentReferenceRowsByMediaId()`](../../app/Filament/Support/MediaReferenceCatalog.php) builds one **request-local, lazily populated per-Asset index** when references are actually projected. It includes saved Blog body, Exhibition description, native Custom Page **flat Image/Video/Text components** (including protected Home as a native Page) and Gallery Hero source references; old standalone CV and Home List/Image child scanning is **retired**, not an unimplemented extra optimization. Multiple components using one Asset generate separate real reference rows. The Storage overview can traverse this index for measured Asset records, while ordinary paginated rows reuse it within the same request; this may still be expensive with a large library and should be **measured** rather than called a proven N+1 or known slow query.

The shared [`MediaAssetSelect`](../../app/Filament/Support/MediaAssetSelect.php) and [`MediaAssetPicker`](../../app/Filament/Support/MediaAssetPicker.php) avoid the former unbounded full-library dropdown and use **16 initial, then 30 per page** of search/open choices with minimal Asset columns and available canonical preview variants. The top-layer popup has stable viewport-bounded preferred width (**544 px** visual, **336 px** compact) and a single coalesced reposition on window scroll/resize; it must not resize based on loaded options, prefetch all media merely because the list is short, or create a second Save owner. Actual blocked first-open, image clipping, placement and scan cost require browser Network/Performance and SQL evidence before optimizing another layer.

### Current measurement watchpoints

These are **source-located cost candidates**, not permission to refactor or assertions of observed latency:

1. **Storage overview reference fan-out:** cached media size measurements still feed a potentially global `StorageWorkspaceOverview::analyze()` over measured originals; separate this from page-bounded `loadLibrary()` and inspect actual SQL count, cumulative time, relation hydration and reference index construction.
2. **Media Picker first-open and subsequent scroll:** 16-first/30-next renderless Livewire calls, filtered preview relation data, popup geometry and image decoding should be profiled as **separate** network, query and paint phases; do not infer a 30-result cap or replace the lazy picker with eager `pluck()`.
3. **Material/Organizer/Venue combobox:** the shared listbox caches its serialized option source, retains existing semantic change/row batching and renders a bounded teleported panel; do not introduce a second query or save per keystroke. Large catalogs require measured size/request evidence.
4. **Operational metrics middleware:** a synchronous daily operational-metric UPSERT on normal requests/Livewire actions can be a request tax; keep observability meaningful, bound/defer only with evidenced scope rather than disabling it blindly.

Measure warmed first-open, subsequent pagination, repeated selection, empty search, overlapping media usage and search with/without existing cached capacity before proposing an architectural change. No SQL, browser or performance benchmark was executed by Docs.

### Live Preview refresh measurement

The Org-accepted R07 disposition is measurement-only, not an established performance defect. [`admin-live-preview.js`](../../resources/js/admin-live-preview.js) already guards `onlyIfViewing`, and a same-document `focusOnly` action changes focus/scroll without an HTTP request. A real changed Working draft deliberately reloads the iframe; the pending target/hash and scroll behavior are part of the existing contract. Do not introduce speculative debounce/coalescing or another Preview owner. During approved R10 qualification, record actual iframe requests per semantic edit and focus-only action, request/paint latency, retained pending draft and target/hash/scroll correctness; fix only demonstrated redundant requests. No measurement or browser acceptance is asserted. See [Org's disposition](https://github.com/Wiiii90/moeller-lars/blob/0fa18fffb1f12a43cadf7f75c9d41e3810460e8f/.agents/org.md) and [Testing-2 evidence](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7345457088).

## Analytics

Matomo remains canonical human analytics.

- fresh cached Analytics belongs to normal warmed budget;
- a live Reporting API cache miss is an external-dependency operation and measured separately;
- reporting has bounded timeouts/stale-unavailable behavior;
- Matomo failure must not delay unrelated admin pages;
- prefer bounded/bulk retrieval over many sequential external requests.

## Geocoding

Exhibition geocoding is only required when the explicit Map feature needs valid coordinates. Ordinary address editing with Map disabled must not make a geocoding network operation part of every save/open path.

## Operational telemetry and audit

Security/audit correctness are not performance switches.

- auth/authorization/audit remain mandatory;
- normal request telemetry keeps synchronous DB work bounded;
- non-critical telemetry should be aggregated/deferred rather than adding avoidable synchronous writes to every interaction.

## Runtime assumptions

The immutable Production image may optimize deployed read-only code:

- OPcache remains enabled;
- Laravel optimization occurs after runtime configuration/secrets are injected;
- build-time optimization must not freeze environment-specific secrets;
- Production/Validation resource/proxy behavior is measured in deployed topology rather than guessed from local timings.

## Validation measurement protocol

For a performance-sensitive exact candidate:

1. confirm release identity/health;
2. use representative editorial data;
3. warm the admin once;
4. measure repeated Dashboard, Pages, Gallery/Artwork, Storage, Analytics and representative Livewire actions;
5. record browser wall-clock and server/proxy timing separately;
6. separate cached Analytics from intentional live API miss;
7. separate cached Storage from authoritative refresh/admission;
8. include one hard-load/parallel-asset pass;
9. inspect query/filesystem telemetry for fanout/scans;
10. treat visibly slow behavior as a regression even when one backend request looks acceptable.

During local browser-polish cycles, do not launch a performance test suite simply because one exists. First inspect/measure the exact slow interaction and make the narrowest evidenced correction.

## Diagnosing slow admin interactions

This runbook is the canonical workflow for diagnosing admin interactions that feel slow. It complements the durable budget in `docs/admin/performance.md`; it is not a replacement for browser/product acceptance.

### Diagnostic layers

Keep these questions separate:

1. **Browser/rendering** — is JavaScript, layout, paint or DOM morphing slow after the server responded?
2. **Request fan-out** — did one click create multiple navigations, Fetch/XHR or Livewire requests?
3. **Laravel request time** — is one individual HTTP request itself slow?
4. **Database work** — are duplicate queries, N+1 behavior or expensive SQL responsible?
5. **External/filesystem work** — is Matomo, geocoding, media/storage I/O or another dependency on the critical path?
6. **PHP execution** — if the request is slow but SQL/external I/O do not explain it, which services/listeners/rendering paths consume the CPU time?
7. **Deployed recurrence** — does the same class of slow request/query/job/outgoing dependency recur on Validation or Production?

Do not add page-local `microtime()` logging or speculative caches as the primary diagnostic method.

### Local Debugbar

Laravel Debugbar is a development-only Composer dependency. The Production image installs Composer dependencies with `--no-dev`, so Debugbar is absent from the normal Production runtime.

It is also opt-in locally. In the local `.env` set:

```dotenv
APP_ENV=local
APP_DEBUG=true
DEBUGBAR_ENABLED=true
```

Then clear configuration if it was cached:

```sh
php artisan config:clear
```

The repository hard-disables Debugbar's force-enable escape hatch. Do not change that to profile a public or Production environment.

For one suspicious request inspect at least:

- total request duration;
- SQL query count and cumulative query time;
- repeated/duplicate SQL and N+1 patterns;
- views/models/cache information where relevant;
- redirect/AJAX/Livewire request entries associated with the deliberate action;
- timeline/event information only when deliberately needed for the investigation.

Debugbar itself adds overhead. Compare structure and relative hotspots first; do not treat a Debugbar-enabled millisecond number as the Production latency baseline.

### Playwright interaction profiling

The repository contains a direct Playwright profiling suite in `tests/browser`. It runs separately from Pest because the performance contract needs browser traces, request classification, transfer/payload evidence and machine-readable per-flow metrics.

Run it only against an explicit disposable profiling environment:

```sh
npm run test:browser:profile
```

CI provides its own PostgreSQL database and synthetic admin. The suite records evidence under `artifacts/performance` and traces failures through Playwright. It does not persist request or response bodies.

The representative flows cover:

- warmed Dashboard → Pages navigation;
- Pages → Add page dialog;
- creation of one synthetic Custom Page through the real Filament action;
- Home → Settings dialog;
- Activity → Commits local view switching;
- Activity editorial-area filtering through SPA navigation;
- an idle Activity observation window that detects unexplained polling/request loops.

#### Blocking CI structural budgets

The browser suite stores the applicable budget beside each measured flow in `artifacts/performance/admin-interactions.json`. The current blocking contracts were derived from accepted Chromium runs at `78ae2545` and `9848bebd`; they protect request shape rather than GitHub-runner speed.

| Flow | Full navigation | Fetch/XHR | Response payload |
| --- | ---: | ---: | ---: |
| warmed Dashboard → Pages | exactly 0 | at most 1 | report only |
| Pages → Add page | exactly 0 | at most 2 | at most 44 KiB |
| create synthetic Custom Page | exactly 0 | at most 2 | report only |
| Home → Settings | exactly 0 | at most 2 | at most 76 KiB |
| Activity → Commits | exactly 0 | at most 2 | at most 640 KiB |
| Activity editorial-area filter | exactly 0 | at most 1 | report only |
| Activity idle window | exactly 0 | exactly 0 | exactly 0 B |

Every protected deliberate interaction must also complete from the first action and produce zero browser console/page errors. The local-action request-count ceiling deliberately allows a future reduction from two requests to one while still rejecting renewed request cascades.

The payload limits are intentionally selective. Pages → Add page, Home → Settings and Activity → Commits produced stable response sizes across both accepted baseline runs; their limits add roughly 25% headroom above the larger observed value. The newer Custom Page mutation and Activity filter have only one accepted baseline so their payload sizes remain report-only. Do not promote another payload threshold until repeated accepted runs show that it is deterministic enough for CI.

`Activity → Commits` currently transfers roughly 0.5 MiB and remains a payload watchpoint even though it is inside the measured ceiling. A passing budget is not a claim that this payload cannot be improved.

Wall-clock durations remain diagnostic output only. Do not turn the repository's product-level response targets into shared-runner microbenchmarks. Existing focused Pest performance tests continue to protect stable query-count/duplicate-query invariants independently from the browser suite.

### Chrome DevTools interaction capture

Use a warmed local admin candidate and perform exactly one deliberate interaction at a time.

#### Network

1. Open DevTools → Network and select Fetch/XHR when investigating a Livewire action.
2. Clear the existing requests.
3. Perform one action: for example open Settings, open Edit, change a table filter or navigate Pages → Home.
4. Record:
   - whether a full document navigation occurred;
   - Fetch/XHR/Livewire request count;
   - request ordering and whether requests were serialized or duplicated;
   - status and duration of each request;
   - transferred/request/response size where available;
   - whether the action needed a second click.
5. Check Console for errors or rejected promises during the same interaction.

Do not infer a server bottleneck merely because the visible interaction took a long time. A fast request followed by a long browser task is a browser-side finding.

#### Performance

When Network does not explain the visible delay, record one interaction in DevTools → Performance. Inspect:

- long JavaScript tasks;
- Livewire/DOM morph work;
- style recalculation and layout;
- paint/compositing;
- periods where the main thread is blocked after the HTTP response completed.

#### Idle check

After the page is fully settled:

1. clear Network;
2. do nothing for at least 15 seconds;
3. verify that no unexplained application Fetch/XHR/Livewire polling loop appears.

A feature that intentionally polls must own and document that behavior; otherwise repeated idle requests are a regression candidate.

### Request-level classification

Correlate the browser request with Debugbar:

- **many browser requests, each fast** → investigate Livewire/event/request fan-out;
- **one slow request dominated by SQL** → inspect duplicate/N+1/aggregate queries;
- **one slow request with little SQL** → inspect filesystem, external HTTP, listeners/events or PHP execution;
- **server request fast but interaction slow** → investigate browser JavaScript/rendering/payload size;
- **large Livewire request/response** → inspect dehydrated public component state before refactoring it.

For Pages/Home specifically, large public Livewire arrays remain a hypothesis until request/snapshot evidence shows that serialization or payload size is material.

### Targeted PHP callgraph profiling

Use a callgraph only when one PHP request is demonstrably slow and Debugbar/Network do not explain the time through SQL or external I/O. Xdebug must be installed only in the local/profiling runtime, never added to the normal Production image.

Start a local PHP process with the profiler in trigger mode, for example:

```sh
mkdir -p /tmp/moeller-lars-xdebug
php \
  -d xdebug.mode=profile \
  -d xdebug.start_with_request=trigger \
  -d xdebug.output_dir=/tmp/moeller-lars-xdebug \
  artisan serve
```

Trigger only the request being investigated with `XDEBUG_TRIGGER=1` (query parameter or temporary browser cookie), then remove the trigger immediately. Inspect the generated Cachegrind file with a compatible viewer such as QCacheGrind/KCacheGrind.

Look for service/resolver/listener/rendering call stacks that account for meaningful inclusive time. Do not optimize functions merely because they appear in the callgraph; optimize the path that explains the measured slow request.

### Laravel Pulse deployed telemetry

Laravel Pulse is the aggregate deployed-observability layer, not the per-request profiler. It is a runtime dependency because Validation/Production may record telemetry, but recording is **off by default** through `PULSE_ENABLED=false`.

The application-owned Pulse configuration intentionally records only signals relevant to current performance work when enabled:

- exceptions;
- queue throughput and slow jobs, including background Matomo refresh work;
- slow application requests;
- slow SQL queries;
- slow outgoing Laravel HTTP-client requests;
- server CPU/memory/storage data when the platform runs `php artisan pulse:check`.

Broad cache-key and per-user request/job recorders are disabled by default. Pulse storage and ingest retention default to three days. Slow outgoing requests are grouped to the dependency hostname so full URLs, query parameters and API tokens are not stored as grouping keys.

The `/pulse` dashboard is protected by the `viewPulse` authorization gate and is accessible only to authenticated administrator accounts. Do not replace that with environment-only authorization. It is an explicit Filament-SPA URL exception: entering Pulse is a normal document navigation into Pulse's own Livewire application rather than navigation inside the admin shell.

The application repository owns Pulse dependency/configuration, schema and authorization. Long-running `pulse:check`, process supervision, runtime environment values and deployment topology remain platform-owned. Enable Pulse first on Validation, inspect overhead/data quality, then decide the Production runtime setting. Do not claim that a Pulse aggregate identifies the root cause of one slow browser action; reproduce that action through Playwright/DevTools/Debugbar when exact attribution is required.

For a copy/paste or machine-readable snapshot of retained aggregate telemetry, use the application-owned `php artisan pulse:report --hours=24` command. On Validation, the platform wrapper is `server-platform-moeller-lars-validation pulse-report --hours=24`. See [PULSE-REPORT.md](../operations/pulse.md) for supported options, schema, aggregate semantics, privacy limits and read-only guarantees.

### Evidence record

For a meaningful investigation, keep a compact record containing:

- exact Git SHA and environment;
- warmed interaction name;
- browser request/full-navigation counts;
- relevant transferred bytes/payload sizes;
- server request duration;
- query count, cumulative SQL time and duplicate-query finding;
- console errors;
- identified bottleneck class and the evidence supporting it;
- before/after structural evidence for any fix.

Do not publish credentials, auth/session tokens, Contact-form contents or private visitor data in traces, Pulse grouping keys or screenshots.

### How the profiling layers fit together

- **Local Debugbar + DevTools + optional callgraph** decompose one suspicious interaction/request.
- **Playwright interaction tracing** reproduces representative browser actions in CI and preserves request/trace evidence.
- **Laravel Pulse** shows where slow requests, queries, jobs and outgoing dependencies recur on protected Validation/Production deployments.
- **CI performance budgets** are derived from stable measurements, preferring request counts, duplicate-query absence, payload bounds and idle behavior over fragile runner-specific microbenchmarks.

A green CI run is not runtime-performance acceptance. Runtime telemetry is not proof of a specific browser interaction. Final performance acceptance still requires the representative Validation build to be exercised end to end.
