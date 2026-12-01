# Refactor Worker 1

- **Branch:** `refactor`
- **Lease:** 1
- **Status:** Active; collecting refactor-sweep observations. No application refactor authorized.
- **Activation:** Assigned explicitly as “Refactor 1 Worker” on 2026-10-26.
- **Work claimed:** No application work assigned. Registration failure-recovery guidance corrected in branch-local worker protocol (commit `4511d37cc4c4c6e2f897283dbea79166e5e0173f`). No source synchronization, test execution, merge, audit or refactor authorized yet.
- **Verified startup:** Read branch-local `AGENTS.md`, `.agents/skills/refactor/SKILL.md`, `.agents/README.md` and empty branch-local roster at `b0efda503816be7704a10b92e75c6f1a14cd419d`.
## Collected observations for later user-authorized sweep (not verified against source)

1. **Additive data-model patches / naming drift.** User reports that the Gallery/Artwork date model previously used `work_year` plus `work_date` and was extended with `date_precision` to express month granularity. The responsible Dev worker has reportedly corrected it to coherent `year`, `month`, `day` fields. Keep this as a motivating example, **not an open bug**. In a later explicitly authorized bounded sweep, check for *other* genuine duplicate representations, supplemental granularity flags and old names still used alongside a new model. A complete correction includes canonical owner, persistence/migration, validation, transformations, UI and direct consumers—not just a local rename.
2. **Unnecessary compatibility bridges.** User reports recurring aliases, fallback paths or live compatibility shims added for new pre-release code. Later assess specific candidates against actual source and consumer contracts; remove those without a proven requirement, but safeguard real stored data, migrations, immutable snapshots/history and external contracts.
3. **Evidence limit:** Repeat occurrences are suspected, not established. Do not launch automatic repository-wide searches or refactors. Plan finite, reviewable scope and secure explicit user approval first.

- **Next:** Continue collecting examples and evidence only. When the user authorizes a concrete refactor scope, compare current `dev`/`refactor` heads and inspect the canonical owner and direct consumers before modifying application code.


## Read-only architecture orientation — 2026-11-30

- **Observed Dev source:** `beb9b45169d219f12f12bdfaed62938a7acbe9cb` (30 Nov 2026); during review Dev advanced one commit to `c7625993401e585e7074844955685bb7573e4187`. Compared the intervening changed paths and rechecked the relevant Custom Page source at the newer head. **Refactor working tree was not synchronized.** Refactor HEAD before this note: `a85dc9776b8a9623c1aaada3a2b7bad6369548ff`.
- **Architecture map verified by source:** Laravel modular monolith; `app/Domain/{Content,Artwork,Media,Publication,Admin}`, `app/Filament/{Pages,Support}`, `app/Http/Controllers`, `app/Models`, `resources/js`, `resources/views`. Working/Committed/History and Public/Preview distinctions remain explicit in `PublicationSnapshot`, `CommittedRead`, `PublicationReadContext`, `SitePreviewContext`.
- **Documentation freshness:** `dev/docs/ARCHITECTURE.md` declares a 25 Oct 2026 application source boundary (`0200407`); use actual current Dev source for any later decisions.
- **Confirmed dependency direction concern:** `app/Domain/Content/CustomPageComponentPageService.php` imports `App\\Filament\\Support\\SiteNodePresentation` and delegates `workspaceUrl` to it. This crosses Domain → concrete Admin/Filament presentation. Future owner correction should move URL responsibility to its existing UI caller/owner; no new facade.
- **Possible duplicate representation requiring consumer tracing:** `CustomPageModule::forBlock` still uses `module_id`; `GalleryHeroSetting::forModule` and `GalleryHeroPresentationResolver::presentationForModule` still exist, whereas `CustomPageEditorialService::addBlock` creates actual child `SiteSection` pages with `page_id` and rejects new `module_id`. Do **not** presume old model dead; determine persisted records and remaining consumers before proposing deletion.
- **Complexity hotspots, not diagnosed bugs:** `JournalWorkspace` ~1,429 lines and `GalleryHeroConfigurationService` ~969 lines plus mixins. Determine cohesion and owners, not arbitrary line-count limits.
- **Persisted compatibility checkpoint:** `GalleryHeroDummyGalleryMembership::readDummyGalleries` falls back to older saved Manual/Semi-Automatic groups. Assess data/history requirements before any consolidation.
- **Positive evidence:** `ArtworkDate` handles canonical `year`/`month`/`day`; `PublicationSnapshot` centralizes published table lists; reusable `AdminPanelControl` exists for Admin panels.
- **Verification:** source/document read only, repository compare, no tests or browser run, no whole-repository audit. These are targeted architecture observations, not exhaustive defects or completed acceptance.
- **Next:** Continue collecting architecture observations; only on separate user authorization choose bounded owner and direct consumers, reconcile current Dev sources, then make behavior-preserving changes on `refactor`. No source sync, tests, deploy or merge authorized.


## Performance observation handoff — 2026-12-01

Read-only targeted inspection of `dev@bad5afbd0f5349384b887668eccbd652d0cfdaa7`; cross-checked intervening changes before the handoff. No application edits, runtime/browser tests or whole-repository sweep.

- **Catalog fields:** `AdminControl::catalogCombo` eagerly executes values callback during schema construction (Material, Venue, Organizer full name-list queries); shared `admin-catalog-combo.blade.php` re-parses the full JSON list on each typed input and re-filters in reactive `matches`. Real repeated operations, but actual latency not measured. Coordinate with Dev Workers 1/4/8; never regress the recently stabilized shared combobox/popup semantics.
- **Admin Preview:** `admin-live-preview.js::refreshPreview` sets a cache-busted iframe `src` for updates, triggering a full Public document load; geometry animation-frame throttling does not coalesce iframe navigation. Stage draft comparators skip some unchanged snapshots. Measure actual event/network duplication before proposing an edit; preserve current draft, navigation and scroll semantics.
- **Journal Exhibition:** `JournalWorkspace::loadExhibitions` eager loads full matching collection plus media relations, sorts via `ExhibitionChronology::order`, then paginates in memory. Potentially unbounded growth; chronology order must be preserved.
- **Public navigation:** `PublicNavigationService::items` fetches all `CustomPageSetting.blocks` to exclude embedded pages on each Public render; repeated on normal public page switches and preview. Preserve committed/preview identity and owner gating.
- **Gallery Admin:** `GalleryWorkspaceDataProjection::loadGalleryDataset` reloads the full Artwork/media projection after mutations, distinct from filtered presentation; preserve readiness and committed URL semantics.
- **Existing safeguards:** Public SPA initialization has page-scoped disposers, preview observers clean up, `MediaAssetSelect` paginates media results (16 initial/30 subsequent) and debounces search. No evidence of global listener leaks or Storage picker repeated requests from source alone.
- **Handoff:** Added a bounded, non-disruptive observation to active `dev/.agents/workers/dev-5.md` at commit `c156813c3a430b96c640f96da263a930cd7fa7de`; verified Dev Worker 5 lease 53 and unchanged active Storage Next. Any future repair requires scoped source/consumer review and coordination with active feature owners. Validation timing and query counts remain unmeasured.

- **Current Refactor state:** observations and handoff only; no source synchronization, refactor implementation, browser/test execution, merge, CI or deployment authorized.


## Follow-up performance review — 2026-12-01

Read-only review of `dev@b900ee5559b243f69f1f21795b5627a65191ee2f`; no local refactor/source synchronisation or test execution.

- **Dev Worker 5's previously reported follow-up was substantiated by Git commits:** catalog view-data evaluation deferred to render `88705e9`, unchanged JSON name-list parsing eliminated `8ffcc2b`, Gallery name projection switched to DB-only pluck, Journal Exhibition list relation loading limited to visible page and sorting key recomputation removed `f416efb`. Still loads lightweight full sorted candidate list; no runtime/performance timing data. His active lease is 53.
- **New confirmed redundant Gallery media file checks:** `GalleryWorkspaceDataProjection::loadGalleryDataset` calls `ArtworkPublicationService::readiness` plus `MediaPreviewVariant::preview` for the same eligible Artwork primary media. Each validated media-variant lookup in `MediaPreviewVariant::findUnique` performs Storage `exists` and `size`, potentially duplicating the pair per artwork during each full dataset projection. Preserve missing/truncated media protection and boundary freshness when considering reuse.
- **New confirmed Pages row query fanout:** `SitePages::loadSections` projects all root/child rows before pagination; `SitePages::row` runs `Artwork::exists` (Gallery) or `BlogPost::exists`/`Exhibition::exists` (Journal) for deletion affordances. Bulk existence projection is a possible bounded correction; actual delete must keep its authoritative transactional guard.
- **Unresolved earlier watchpoints:** `PublicNavigationService::items` materializes `CustomPageSetting.blocks` on public/preview renders; Live Preview might repeat full iframe navigations on changed editor events, requiring browser/network event count before editing.
- **Dev handoff published and verified:** `dev@70b3f4ccbe7c5a81457bba9e1385008eb4e4bd1b` updates only `.agents/workers/dev-5.md`; his active Storage/next focus and roster lease unchanged. Coordinate Gallery with Dev Worker 4, Pages/sidebar with Dev Worker 6, public navigation with Dev Worker 7. Do not start a parallel repair on refactor without explicit scope.
- **Evidence limit:** all findings from source and commit inspection. No runtime tests, query logs, filesystem timing or actual latency measurement. An architectural risk is not a measured release-blocking regression.


## Performance follow-up — 2026-12-01, Dev-1 and Dev-5

Read-only targeted inspection of `dev@333b8e3ce303d890b57178d95b292bd8e439a9f8`, reconciled against newer Dev source at `25e5626c6bbc20cec9eefbfc15562a780bd3b53c`. No application source changes, tests, browser measurements, CI, sync or merge.

- **Confirmed completed in Dev since preceding review:** Gallery media preview validates physical variant only once per Artwork projected row; Pages deletion prerequisite queries batched; Dev-5 reduced PublicNavigationService transferred CustomPageSetting candidate documents with a PostgreSQL containment predicate; Dev-1 removed the obsolete Domain → Filament workspace URL wrapper and switched Journal Blog status metrics from all-model hydration to grouped database counts. All improvements are **source-reviewed**, not measured/performance accepted.
- **New double pass:** `CustomPageEditorialService::persist` calls `assertEditableComponents`, while changed saves trigger `CustomPageSetting::saving` hook repeating full `validateBlocks(false)`. Each media component invokes its own MediaAsset lookup; avoid bypassing model-level save invariants and no-op validation while consolidating.
- **New public repeated lookup:** `CustomPageEmbeddedContent::presentation` calls `assertValid` (which resolves a SiteSection), then resolves the exact child Page again in the same rendering operation; potentially two SiteSection queries per visible embedded page.
- **Open Journal Blog full-ID projection:** `JournalWorkspace::loadPosts` fetches all ordered BlogPost IDs per Section for ranks and up/down before returning a paged result. The separate full hydration for Blog metrics was **already fixed** by Dev-1 and must not be re-reported as open.
- **Handoff:** Published and verified `dev@a4c3d7742177f2aa24fd35300f864eda392b7855` (notes-only in `.agents/workers/dev-1.md` and `.agents/workers/dev-5.md`). Dev-1 receives write-side Custom Page validation and Blog ordered-ID list as distinct future candidates; Dev-5 receives read-side embedded Page repeated resolution. Existing leases, worker current Next and scope ownership retained.
- **Other open measurement-only watchpoint:** Live Preview multiple iframe refresh requests require actual browser event/network traces. No evidence of a general public SPA event-listener leak from prior source inspection. No runtime query counts or latencies measured.
