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

## Prior focused source repairs and isolation (superseded runtime gates)

- `64f54b5f`: exact Livewire method/field filters, canonical success and stale-write danger feedback, delayed/forged picker responses preserved. 10/10 mock-request checks; `c53b3034`/`05b799a3`: hidden Working state and separate anonymous 404, 7/7 modeled Chromium selector checks. No application qualification claimed.
- Browser preflight errors and inherited Preview flag separately investigated in [7315250787](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7315250787), independently 10/10 PHP guard outcomes and 6/6 synthetic path checks. Actual positive preflight in subsequent operator run supersedes these blockers. Testing-1 owns runner; production guard unchanged.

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

## Owner-supplied Organizer trace — confirmed product defect, 2026-12-01

- Exact original candidate `8edc4455` Chromium 1280×720. Read trace, screenshot and error-context. Snapshot after fill and immediately before click: organizer `aria-controls=catalog-options-1` (input and trigger) while body-teleported visible listbox `id=catalog-options-3`; recorded option click coordinate inside option bounds; html intercept and immediate detach; final partial input unchanged, no Journal Livewire POST. Shared `containsOption` resolves owner-scope ID, list binds independently under teleport/x-if. Identity defect confirmed, exact pointer-event chain not fully captured. Same component blob `9be78aa836bce8a6e1a6dea3467ee5fe1e6aa3c1` on tested and checked Dev SHA `ce6df28e`.
- Handoff [#34 comment 7316563054](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7316563054) to Org/Dev: stable unique shared owner identity, retain genuine Organizer/Venue clicks and batched synchronization, preserve keyboard/outside/modal lifecycle. No active relevant Dev owner; Org assignment needed. Do not copy raw trace/session data to Git. No product edits or forced click.
- Existing two `dialog-lifecycle.spec.mjs` scenarios strengthened with real DOM input/trigger/list ID equality and uniqueness, followed by unchanged actual pointer selections and close/reopen assertions. No added test count. Syntax checked; runtime awaits fixed Dev source and coordinated qualification. This resolves the last unclassified failure group, not the last failed test. All 15 old Admin failure cases classified; 14 source repairs await execution, one verified product defect requires Dev. Existing additional publication-chain tests also await execution.
