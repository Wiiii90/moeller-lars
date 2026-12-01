# Testing Worker 1 — frozen qualification handoff

- Active owner: replacement Testing Worker 1 chat, lease 11, branch `testing`, explicitly appointed 2026-12-01; replaces lease 8 and continues its full assignment. Testing-2/3 retain leases 9/10. Read branch AGENTS, testing skill, lifecycle, roster, three worker records and #34 coordination/evidence before takeover.
- Frozen Dev: `ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283`. Last checked Dev `ce6df28e6e617d429a4fadac02a90ccc8a214965` differed only in coordination metadata; refresh after current execution. Last accepted historical green Dev f54041ee / Testing f0d168b2 is not current qualification.
- Assignment: own Feature, shared test bootstrap/guards, qualification runners and one consolidated campaign; review all worker handoffs, source parity, runtime evidence and final qualification recommendation. [Issue #34 scope](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7313531577), [Admin-to-Public coverage](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7315993604). No application edits without separate permission; route product defects to Org/Dev. No CI, deployment, selective transfer or protected data mutation.

## Immediate checkpoint — operator campaign completed

- Exact candidate `ec5e5ca04d68d1bd6d356c2dc743f92fb7fc71ae` (parent 493bfbb0); repair reconstructs existing qualification runner from last uncorrupted blob c30b1eba at 606169ba, inserting only literal single-project guard. Prior replacement-string interpolation duplicated script; corrected structurally, PowerShell execution not yet independently verified. Prior handoff records source-only validation. Full campaign: 11 non-browser stages and 7 separately seeded browser projects; no second DB runner. Includes JS/build, Unit, Integration excluding dedicated concurrency, Migration, Schema, Feature, Publication and Public Session concurrency, Analyse/PHPStan, Pint, and all seven browser projects.
- Owner provided completed Full campaign stage table, 2026-12-01. Executed candidate previously pinned at ec5e5ca0; confirm exact SHA from manifest. **18/18 stages ended, 8 exit 0, 10 nonzero, cumulative stage durations 5894.3s (~98m).** Results below are stage-level evidence only, not individual case counts, warnings or acceptance. Do not rerun successful independent stages merely because other stages failed. Preserve original evidence until reviewed; no duplicate campaign or blanket cleanup.
 
| Stage | Exit | Seconds |
| --- | ---: | ---: |
| javascript | 0 | 3.8 |
| build | 0 | 4.7 |
| unit | 0 | 61.1 |
| integration | 0 | 279.7 |
| migration | 0 | 80.2 |
| schema | 0 | 61.5 |
| feature | 2 | 1575.3 |
| publication-concurrency | 0 | 696.0 |
| public-session-concurrency | 1 | 9.6 |
| phpstan | 1 | 373.0 |
| pint | 255 | 0.6 |
| component-chromium | 0 | 137.5 |
| e2e-chromium | 1 | 1138.1 |
| e2e-webkit-desktop | 1 | 601.9 |
| e2e-webkit-mobile | 1 | 309.6 |
| e2e-chromium-mobile | 1 | 213.5 |
| profiling-chromium | 1 | 136.1 |
| e2e-chromium-publication | 1 | 212.1 |

- Public Session runner reported missing fixture.json after the prepare subprocess returned 0; HTTP tests did not start. Do not infer the underlying error or a product session race. Pint exit 255 after 0.6s suggests startup failure, but diagnose from log. Other failures remain unclassified until individual reports are available. Next: collect the existing manifest, console and qualification logs, structured browser results and profiling evidence in one diagnostic archive without new test execution. Keep traces/screenshots locally for targeted follow-up. Testing-1 owns Feature, Public Session runner/bootstrap diagnosis and consolidation; Testing-2 owns Admin browser failures, Testing-3 owns PHPStan/Pint and Public browser failures/non-Feature evidence. Review all stage counts/warnings/skips, classify shared root causes across browser projects and plan only focused reruns after source repairs. Do not commit raw logs or private paths.

- Existing runner isolates PostgreSQL 17 tmpfs, validates real cluster/user/database/port/version and effective Laravel runtime before flags/destructive writes; clears inherited Preview flag and destructive flags, masks root dotenv only in disposable Linux container, selects isolated runtime dotenv for each Laravel bootstrap. Unit non-persisting Laravel tests share guard; Analyse read-only checkout/disposable cache; each Publication actor verifies cluster before destructive operations; Public Session cleanup/exception nonzero with retained logs. Existing campaign preserves per-stage evidence and checks tracked source before/after; failed build blocks dependent browser stages only. Browser project selection exactly one allowed name; no wildcard/multiple projects. Keep positive checks, fail closed, never use persistent Preview/Validation/Production, local persistent testing DB or its named volume. No new runner or suppression of warnings.

## Runtime evidence (historical candidates, not current passes)

| Candidate | Actual result / limitation |
| --- | --- |
| d626db16 | Feature 519 tests, 29 errors, 65 failures; browser 37 passed / 41 failed. Migration/Integration/Unit/JS/concurrency/build reported successful, not reproduced. Original logs retained locally. |
| 01eb191c | OriginalAccess 8/8 (231 assertions), SeoRoutes 2/2 (33 assertions); ten dotenv warnings. Positive isolated PostgreSQL 17. |
| Targeted Feature after 67b3bbdc (exact SHA absent) | 292 tests, 2834 assertions, 11 errors, 42 failures, exit 2. Only failures 11–42 plus tail of #10 available; early stacks missing. No repeat merely to recover truncated output. |
| 6ed25ed1 | Build succeeded, Browser preflight failed, no cases executed. |
| 8edc4455 | Browser PreflightOnly exit 0; actual e2e-chromium 45 cases in 12.7 min, 30 passed / 15 failed, exit 1. All 10 Public and 4 scroll-lock cases passed. All failures Admin. Other projects not qualified. |
| Testing-3 independent JS | 42/44 cases evidenced with exact blobs; two require locked vendor. Not full candidate execution. |

References: #34 comments 7312401260, 7313191357, 7314756110, 7315589502, 7316086890, 7316391938, 7316563054. Latest actual campaign evidence is pending, do not aggregate results from different candidates.

## Remaining Feature / production triage

- Source-corrected canonical tests for retired Home/Pages/contact forms, Gallery metrics/queue/submit/ALT, General inside alignment/Legal RichEditor/danger feedback, Pages slug/name/content/snapshot and stale no-op rejection, obsolete singleton resource and Home routing APIs. No confirmed new passes yet. Retain strict no-op, danger, security, transaction, audit, Working/Committed and actual user outcomes; no generic weakening. Earlier product corrections PublicMedia d4167901 (disabled Exhibition description 404) and PublicSeoController 16990f02 (numeric canonical Journal routes) passed targeted runs with warnings; explicit user permission for former, latter additionally source-confirmed and subject to transfer review.
- Known remaining Feature issues from old tail: Gallery Settings no-op unexpected notification (#11–12; verify actual mutation); Custom Page search omits authored name in componentSearchText (#29/#36); protected Home display slash fails ordinary slug validation (#37/#41); Home disabled parent default null (#40; review presentation/fixture). Old #38/#39 hierarchy expectations reconciled to preservation of hierarchy and explicit cascade confirmation; do not resurrect retired global nesting or unguarded delete. Initial error stacks and failures #1–9 unavailable. Route real defects to Dev/Org; no application work on testing without permission. See 7314798353 and previous worker record in Git at ec5e5ca0 for precise prior source actions.
- General Feature chain in CommittedPublicReadTest strengthened with two actual autosaves, persisted value/success, guest Preview 404, authenticated Preview changes, anonymous Public old before actual PublicationStateControl::commitPublication, one checkpoint/no Pending and new HTML after. Included in FeatureRepair scope; not computed style proof or runtime pass.
- Source parity gate: recursive blob comparison testing@13eeef98 vs dev@ce6df28 showed 14 runtime paths differing plus two preview helpers and one workstream document, all identical to executed 8edc4455. Twelve pre-existing d626 differences: AdminLifecycleRegistry, AdminOrderingState, ArtworkEditorialService, ContactSocialProfileCascade, GalleryHeroConfigurationService, GalleryHeroDummyGalleryMembership, SiteSectionMigrationValidator, PublicationVersionService, PublicContactController, 2026_09_15_000001_add_restorable_publication_versions.php, BrowserProfilingSeeder.php, gallery-hero.js; plus PublicMedia and PublicSeoController. Review individual exceptions with Org/Dev before selective transfer; no blind overwrite or merge. Earlier seven executor commits retained after diff review, including historical migration/table/hash, retired owner and Hero dataset corrections. Not automatic approval of historic restore or current runtime.

## Worker handoffs / browser qualification

- Testing-2: all 15 old Admin failures classified. 14 source repairs await real execution (modal wrapper geometry shared by Page creation and seven Rich Text plus Exhibition Action; navigation readiness, Gallery Clear, responsive Preview, Layout drag, unique Dashboard keys). Confirmed shared Organizer/Venue picker product identity defect in actual trace: input/trigger aria-controls catalog-options-1 vs teleported list catalog-options-3; click intercepted and detached, no selection persisted. Exact causal pointer sequence not fully proven. Same shared Blade blob on checked Dev. Org/Dev must correct stable shared identity, preserve genuine pointer/keyboard/close behavior and paired synchronization, no forced click; Testing-2 strengthened existing two tests with equality and uniqueness. [7316563054](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7316563054).
- Testing-2 three additional UI Admin→Preview→Commit→anonymous Public chains (General computed width, Custom Page text/hidden draft, Gallery decoded order); actual UI controls and separate anonymous contexts. Dedicated e2e-chromium-publication project (separate seed essential because default Public fixture deliberately diverges Working from Committed and UI Commit publishes ALL Working changes). Testing-3 new Journal/order/visibility/computed authored color Public browser and Blog Integration assertions, Exhibition override Migration case; source reviewed, not executed. No mixed seeds; run each project with existing guarded entrypoint. Review exact post-campaign candidate and worker handoffs before final gate.
- Testing-3 potential historic Exhibition restore gap: migration backfills new override flags, older PublicationVersionService payload projection may not recognize absent flags. Immutable historical payload must not be rewritten or fail-closed gate weakened. Need representative real predecessor checkpoint restoration and approved compatibility policy; Org/Dev owner. Both other workers remain active; no role reassignment or edits to their records.

## Cutover and completion gates

- Completed campaign on pinned ec5e5ca0 is not a cutover approval. Reconcile detailed stage results, missing evidence, actual product fixes and source/build parity; rerun only failed/dependent stages as appropriate after corrections, then final exact approved candidate gate. Confirm warning-free bootstrap and real concurrency outcomes.
- Representative recoverable matching artist-curated Validation DB/original-media backup, safe disposable restore, forward migration, compared counts/references, original SHA-256, historical snapshot/restore and Working/Committed parity, physical catalog/ER coordination with Docs-3, representative manual visual acceptance and profiling, explicit selective transfer/production release permission. No protected data writes. Issue #34 closes only with exact accepted app candidate and #209 data target.
- Unresolved previously recorded product policy (embedded media eligibility under hidden owner/Layout), historical compatibility details, Hero re-anchor, platform cache revocation/Range/queue and performance are not authority for speculative broad work. No new test command, CI or deployment initiated by replacement chat.

## Owner correction — local qualification artifact lifecycle

- Owner reports accumulated local files across worktree and AppData. Verified existing scripts scatter persistent evidence across host temp, browser reports and profiling output, while runtime cleanup is already guarded. Future scripts centralize evidence under ignored `artifacts/qualification/`, preserve one structured browser result and failure diagnostics, no duplicate HTML report, and do not repurpose the retained stage directory as TMP/TEMP. Shared evidence-path helper is not a new runner. Existing runtime/database isolation and cleanup remain unchanged. Review this source-only change separately from the completed pinned campaign; no repeat for the output policy. Local PowerShell/Docker execution not available here. Old evidence/runtime contents cannot be enumerated or cleaned from GitHub; after current evidence is reviewed, inspect exact owned leftovers with the operator and remove only confirmed obsolete generated data. No blind recursive cleanup, dependency removal or protected data changes. Retained reusable rule in Testing skill and operational instructions in tests/README.md.
