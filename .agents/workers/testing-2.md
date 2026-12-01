# Testing Worker 2 — Admin browser qualification

- Owner: Testing Worker 2, lease 9, branch `testing`; supports Testing Worker 1.
- Frozen Dev: `ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283`. Original failed browser candidate: `d626db16c19835e20d7c5333bcd47c98f760aa60` (37 passed, 41 failed across all browser projects, not current evidence).
- Scope: [#34 coordination](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7313531577): all Admin browser E2E/component/profiling, Admin browser support, Playwright config. Testing-1 owns Feature, shared runner/bootstrap and grouped execution; Testing-3 owns Public browser/component and other test layers. No production changes.
- State: Admin source corrections published; **qualification OPEN**, including runtime triage and subsequent exact-candidate verification. Reviewed Admin test owners and current implementation for the four explicitly reported failure groups, plus other Admin tests. Exact historical individual logs not present in GitHub; local original directory remains `storage/framework/testing/qualification-d626db16-20261201`. Do not infer the remaining original failures from aggregate counts.

## Published changes

| Commit | Source-reviewed correction |
| --- | --- |
| `a28e9c56` | Dialog long-page baseline after explicit trigger visibility; exact scroll/gutter checks and wheel observations retained. Historical 551px displacement not conclusively diagnosed without trace. |
| `cf737f90` | Expanded roster and worker record. |
| `eab8fd70` | Shared real-UI Custom Page creation/search fixture, exact table link before/after reload; seven Rich Text scenarios retained; current native General Storage picker and field-specific Livewire response. |
| `91728931` | Preserve Gallery wide-grid real drag; actual narrow device fallback tap in mobile profiles, Page ordering explicitly non-paginated, genuine dialog wheel unlock. Temporary config discovery adjustment superseded below. |
| `358d977d` | Dashboard native checkbox autosave instead of switch; field-specific Dashboard/filter update waits; genuine wheel release and actual Help focus transition. |
| `e74d5446` | Profiling separates legitimate iframe navigation from main document navigation, additionally checks main document time origin; console error checks preserved. |
| `38b26ca4` | Testing-3 restored the separate Public artwork-fit spec; restore original three device-project match lists. No edits to Public test content. |

All test scenarios retained. Source-only V8 syntax parsing of all 11 Admin E2E files, profiling, support and config succeeded at `38b26ca4` (module import/export syntax stripped for parser; no execution or import resolution). Exact configured file paths exist. No Playwright pass claimed.

## Grouped runtime matrix — Testing-1 execution

Use the existing `tests/Support/RunPublicationConcurrency.ps1 -QualificationSuite Browser --project=<name>` entrypoint from the synchronized clean testing root. Runner forces isolated Linux/Docker, disposable PostgreSQL and seeded fixtures, and forwards project/options to Playwright. No direct npm invocation against persistent Preview. Each project gets its own fresh database/fixture; include Public tests in the same project run rather than running each worker's paths separately. Preserve per-project stdout/stderr, exit code, test-results/traces, screenshots, HTML report and profiling JSON before next project overwrites them. Record exact candidate SHA/build; no automatic CI/deployment.

| Project | Admin cases (source count, not actual discovery) |
| --- | ---: |
| e2e-chromium | 35 (all 11 Admin files) |
| e2e-webkit-desktop | 9 (Gallery 2, Rich Text 7) |
| e2e-webkit-mobile | 2 (Gallery) |
| e2e-chromium-mobile | 2 (Gallery) |
| profiling-chromium | 1 (3 measured flows) |
| component-chromium | 0 (Public-only, Testing-3) |

49 Admin project instances expected. Include all six projects in full campaign. Mobile emulation is not physical Safari. For any residual failure preserve first assertion, test/project, call log, DOM/trace, screenshot and relevant request/response; diagnose stale test vs implementation without weakening contracts. Prioritize common Page creation fixture failures first, then Rich Text, Gallery and scroll/geometry. No source changes based on speculation.

**Blocker:** Chat workspace has no mounted Windows repository, Docker or PowerShell and no current browser runtime or historical complete traces. Testing-1 owns grouped execution; after actual results arrive, Testing-2 owns remaining Admin failure diagnosis. No protected data operation, CI, deployment or qualification acceptance performed.

## Follow-up — continued Admin review, 2026-12-01

- `64f54b5f7ab8e769638b27b0235349b5fbeabcbe`: shared Livewire URL/method/field matchers for plain/hashed update endpoint, Rich Text held-response proof now requires a successful canonical notification before release and unchanged first edited DOM after release; stale independent editor must produce exact danger reason, no success, retain dialog, and leave the first persisted content intact. Forged-selection/late opening checks retained. Seven scenarios unchanged. Verified exact helper blob `5d296333686cee1469f023c10e0bc6b4f3f083bb` against Git SHA-1 locally; extracted unchanged helpers executed under Node 22.16.0 with 10 mock-request checks, 10 passed/0 failed. This checks test utilities only, not application/browser behavior.
- Page Creation and Rich Text fixture now verify numeric Custom Page workspace link and unpublished Working state via exact Publish/absence-of-Unpublish controls; Page Creation checks anonymous Public 404 using the separate API request fixture. A Public 404 alone cannot distinguish a hidden page from a published-but-uncommitted Working page. Source-confirmed strengthening; no added scenario, product change, data mutation or weakened invariant.
- Latest Feature runtime evidence in #34 comment 7314756110 is not Admin Browser evidence. Testing-1 retains Feature ownership; no Feature edits here. No new Admin browser trace/result found in current issue or project context. Grouped Browser runtime remains necessary. The local sandbox has Node and Chromium but no locked repository/dependencies, Docker, PostgreSQL service, or authorized Windows operator access; no genuine application browser pass claimed.

- Follow-up commits `c53b3034183450dbc6aa97da488919bbfbb12ad6` and `05b799a3c34a93f7106779f0edf4140837cace4b`: assert unpublished Working state and anonymous Public 404; use a row-relative link matcher (a previously table-scoped inner locator was corrected before handoff). Executed headless Chromium on a synthetic DOM reproducing the Pages role hierarchy, including duplicate title outside the table and state change to Unpublish; 7/7 selector/state assertions passed. This is a selector smoke test, not the Laravel application. No extra production changes or operator runs.
- Status remains active, lease 9; current Admin runtime results unavailable. Do not equate 10 Node checks and 7 synthetic Chromium assertions with the 49 Admin project executions.

## Browser preflight follow-up — 2026-12-01

- Subsequent operator Browser attempt reached positive initial PostgreSQL identity but stopped before effective Laravel verification with `An explicitly isolated qualification runtime is required.` No Playwright cases ran. Org comment 7315222401 records the exact failing candidate `6ed25ed1cf54490f02188cc568f3e880c275251b`, exit 1, successful build, and zero Playwright cases; actual resolved runtime paths remain unavailable. Current source reviewed at `6ed25ed1cf54490f02188cc568f3e880c275251b`; the worker falls back to CONCURRENCY_RUNTIME if the optional qualification marker is absent. Diagnose individual realpath/parent/pattern predicates under the Browser-specific www-data user, not by weakening the guard or assuming that setting the marker alone resolves the error.
- Confirmed an additional, separate fixture-start blocker: Dockerfile local-preview inherits MOELLER_LARS_PERSISTENT_PREVIEW=1, RunPublicationConcurrency.ps1 currently skips null environment overrides rather than overriding the image flag. BrowserProfilingSeeder calls LocalPreviewDatabaseGuard before any synthetic fixture write. Verified exact guard blob ab39cfde33229a0a654948e61129c8e012a7da32 via git hash-object; PHP 8.4.24 executed both guard methods for five distinct combinations, 10/10 expected outcomes (inherited 1 blocks even with disposable flags; explicit 0 accepts only with both flags). No DB or Laravel startup. The canonical product guard is correct and must remain intact.
- Reported both findings to Testing-1, the owner of the shared runner/bootstrap, in [#34 comment 7315250787](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7315250787). Require explicit non-preview flag only on verified isolated containers, keep destructive permission flags gated by positive preflight, and diagnose effective runtime path before retry. No conflicting runner edits, product edits, new test cases, protected data operations or new manual command series. Existing grouped campaign can be used after prerequisites and candidate approval. Qualification remains OPEN; no new application browser results.

- Independently executed 2026-12-01 in the local disposable Linux sandbox: exact Git SHA-1 verified LocalPreviewDatabaseGuard blob ab39cfde33229a0a654948e61129c8e012a7da32 and QualificationEnvironment blob 2cabc9398e63686500943d7ec93609861ede2bc7. PHP 8.4.24: 10/10 guard outcomes for five flag combinations and both guard methods; 6/6 synthetic path checks using a minimal Application stub, root and www-data. Valid direct child accepted; wrong token and outside parent rejected; a root-owned 0700 testing parent leaves parent realpath resolvable but runtime realpath false for www-data, yielding the exact reported runtime error, whereas root succeeds; unreadable empty dotenv yields the distinct file error. No Laravel boot or Docker/DB. This demonstrates a plausible permission-related mechanism, not the actual operator-container root cause. Prior guard evidence now independently reproduced. Org explicitly requires preflight repair before further Playwright assertion debugging; no speculative browser changes or separate operator run.


## Owner-requested scope handoff — 2026-12-01: executed Chromium evidence + Admin-to-Public E2E

This is an **Org-written owner-requested task handoff**, not Testing-2's claimed completed progress. The user already forwarded the complete 45-test execution log to Testing-1 and Testing-2. Do not request it again, issue a redundant full-suite rerun, or interpret this entry as automatic delivery to another ChatGPT session.

**Actual owner-run evidence:** `testing@8edc4455694582828dd5b7832edd8742d440870b`; isolated PostgreSQL 17/Linux preflight positive (`root_environment_isolated`, `preview_disabled`, `destructive_flags_disabled` all true). `--project=e2e-chromium`: **45 tests / 30 passed / 15 failed / 12.7 minutes / exit 1**. All **15 failed cases are Admin E2E**; **10/10 Public E2E cases in this project passed**. This does not qualify other browser projects. The durable owner log contains all failed test names, excerpts, screenshot/trace paths; screenshots and traces were not included with the uploaded log.

**Failure classification for triage**, not root-cause claims:
- 1 `dialog-lifecycle` Admin page navigation timed out at `page.goto('/admin/pages')`; 2 more `dialog-lifecycle` failures concerned organizer option click intercepted by `html` and an Add exhibition dialog hidden after opening.
- 1 `gallery-ordering`: expected `Clear` control missing/unavailable.
- 1 `general-appearance`: live Preview `iframe` exists but Playwright considers it hidden.
- 1 `page-creation`: Add page dialog exists but hidden.
- 1 `page-ordering`: expected Layout component header not found/scrollable for drag.
- **7 `rich-text-editor` tests all stop at the same shared `createCustomPage` precondition: Add page dialog exists but hidden.** Diagnose the common Page dialog/fixture before treating all 7 as separate Rich Text implementation failures.
- 1 `selection`: Dashboard selected count expected 18, displayed 16.
Use the retained local Playwright traces, screenshots and `error-context.md` before deciding test defect vs product defect; do not strip assertions. Testing-1 owns runner; production fixes route to Dev.

**Additional explicit owner scope — Admin UI → Preview → Commit → anonymous Public E2E:** Full durable acceptance criteria: [Issue #34 comment 7315993604](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7315993604). Inspect current actual UI source and already present PHP/public tests first. Cover at least one representative real Chromium browser flow for (a) General publicly visible style/layout, (b) Custom Page/Rich Text content and unpublished visibility, and (c) Gallery/navigation public order or visibility. In each, use genuine Admin controls; observe live Preview, verify that anonymous Public remains on Committed before UI Commit, publish via the actual UI, then assert real anonymous Public route/DOM/**computed styles** or order after Commit. Keep disposable fixtures and avoid combinatorial project duplication. Extend existing canonical tests/helpers, don't create a parallel suite. Do not touch Testing-3's Public tests or Testing-1's runner/Feature scope. Commit/push test-owned changes and update this worker record with exact test names, evidence, and remaining gaps. Coordinate a later **single consolidated candidate** with Testing-1; the completed 45-case run is evidence of the original SHA only.

**Execution boundary:** The current user-run Chromium run is finished; there is no need to postpone source investigation until another run. This handoff is not a claim that the new E2E tests have been authored or passed.

## Testing-2 takeover and first runtime repair — 2026-12-01

- Accepted owner scope 7315993604 in own record and roster (lease 9). Uploaded 8edc4455 Chromium log independently read: 45 cases, 30 pass/15 fail, exit 1, all 10 Public pass and all four scroll-lock pass. Positive real preflight supersedes earlier runtime path blocker. `f2ed24c8` addresses source-confirmed selector/geometry/test-data issues for 13 failed cases plus navigation synchronization for one. Nine blocked modal cases (Page + 7 Rich Text + Exhibition Action) target zero-height semantic wrapper; now target actual fixed child window. Synthetic Chromium using modeled fixed geometry and relative Layout selector: 6/6 assertions passed. Gallery compact Clear, General 64rem workspace hidden Preview, Dashboard 18 checkboxes vs 16 unique keys, relative Layout/disclosure locators corrected; navigation waits DOM content and actual heading, not unrelated load. No Laravel rerun. Organizer click intercepted by html, then detached: unresolved actual interaction, preserve pointer assertion; need retained existing trace/error-context/screenshot. See #34 comment 7316205838.

## Admin-to-Public coverage matrix and new bounded cases

| Covered before | Missing before | New canonical Admin scenario |
| --- | --- | --- |
| GeneralAppearanceTest and PublicationCommitWorkflowTest verify Working/Committed and generated CSS; General browser checks Preview frame identity and saved form values | actual rendered CSS width in Preview and fresh anonymous Public before/after real Sidebar Commit | General Content width reaches rendered Preview first and anonymous Public only after sidebar Commit |
| CommittedPublicReadTest covers Home/custom content publication; Page Creation checks hidden Working and 404; Rich Text tests edit/storage/conflict | real UI-created Page and published text, separate draft non-leakage, authenticated Preview and fresh anonymous public HTTP/DOM after UI Commit | Custom Page and published Rich Text become Public only after sidebar Commit; private text never leaks |
| Gallery Ordering verifies Working DB order, exact audit/notification and unchanged Committed; Public browser verifies seeded Gallery rendering and viewer | same actual UI reorder and visually ordered decoded cards before/after UI Commit | Gallery Working reorder reaches Preview first and anonymous Public card order only after sidebar Commit |

- `tests/browser/e2e/admin/publication-chain.spec.mjs`: three Chromium cases only; no Public-owned test edits or product changes. Exact real UI controls and public DOM source inspected, isolated guard requires runner flags, loopback origin, disposable DB token/container, exact fixture manifest. Fresh anonymous browser context every observation; authenticated separate Preview and General actual iframe. Real Sidebar Commit awaits matching Livewire call, pending disabled, success and no danger, then new Public response/DOM. General width uses actual computed CSS; Gallery verifies real card title order, decode and vertical geometry; Custom Page verifies hidden route, published text and private draft absent. No direct mutation API/SQL or authenticated Public shortcut. Baseline synthetic pending seed is committed only inside this dedicated project via same UI.
- `playwright.config.mjs`: new narrowly matched e2e-chromium-publication project (3 instances), excluded only from regular e2e-chromium; all six existing projects retain their tests. This is REQUIRED isolation: BrowserProfilingSeeder intentionally creates Working-only media and removes a Working reference after its initial Commit; publishing within regular Chromium would invalidate privacy and order expectations. Testing-1 informed BEFORE change in #34 comment 7316205838: include seventh project with its own fresh seed in existing grouped campaign; no runner changes by Testing-2. Existing 49 Admin project instances + 3 = expected 52, source count only. Source parse checked, no runtime qualification of new cases. Do not mix projects on one seed; no separate operator commands or CI.
