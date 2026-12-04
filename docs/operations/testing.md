# Testing

**Ownership:** Dev workers implement application changes and report required scenarios; they **do not routinely author, modify, remove or reorganize tests on `dev`**. The `testing` branch owns **canonical test architecture, fixtures, regression cleanup and final suite curation**. A `refactor` worker may revise the existing tests **on its own branch** when necessary to keep a behavior-preserving structural correction accurate, and may identify/consolidate redundant tests in the touched area; Testing subsequently reviews these changes for integration. Refactor does not establish a parallel permanent test suite. Importing curated, reviewed tests into `dev` is a distinct authorized transfer. Source inspection or running existing safely isolated checks does not transfer test authorship to Dev.

This is the current durable test strategy for `moeller-lars`. The suite protects observable product/domain/security behavior, persistence, publication and selected browser interaction. It must not preserve obsolete test taxonomies, source spellings or repair-round history.

## Development batches and final Testing gate

The user may run many implementation workers concurrently. A Test worker periodically checks the **cumulative diff** from the exact last integrated `dev` baseline to the newest `dev` revision and inspects the **current resulting code**, not only commit messages or the latest change. This is sufficient without Dev-authored tests, provided the source, interface changes, migrations, shared consumers and untested scenarios are all understood.

Before editing test cases, map the affected behavior to the **existing test owners and layers**. Where a framework or shared domain architecture changed, rethink the suite's organization and fixtures *before* adding tests. Consolidate duplicates, remove obsolete regression-only or purely cosmetic markup tests, maintain meaningful scenarios, and do not introduce a second test runner or parallel test taxonomy.

Testing workers may keep their test branch aligned in advance while `dev` remains active. **Do not claim final coverage or acceptance during preparatory sync.** At a **user-declared Dev freeze**, verify complete source parity with the precise frozen Dev commit (apart from approved testing-owned paths), check that Dev did not advance again, and perform only the separately authorized isolated native qualification. No Codex for Testing. Fix/restructure failed **test code** on Testing; repair actual application defects on Testing only under specific stabilization authority, otherwise route them through Org. Repeat source parity and relevant checks after accepted corrections. Report exact suites executed, failures, skipped checks, source commit and the integration-ready state. Only then may reviewed Test results be selectively transferred; all branch-local worker records and unapproved scaffolding stay behind.

## Layers and ownership

| Layer | Location | Purpose |
| --- | --- | --- |
| Unit | `tests/Unit` | Pure deterministic rules, no database by default |
| Integration | `tests/Integration` | Domain services across PostgreSQL, files/media, adapters and explicit concurrency |
| Feature | `tests/Feature/Admin` and `tests/Feature/Public` | Filament/Livewire actions, HTTP, authorization, state, audit and feedback |
| Migration | `tests/Migration` | Compatibility and cutover guarantees, each with a retirement condition |
| JavaScript | `tests/js` | Node-based production frontend logic |
| Browser | `tests/browser/component`, `e2e`, `profiling` | Chromium components, separately seeded Chromium/WebKit desktop/mobile E2E, dedicated Admin-to-Public publication, and representative profiling evidence |

The former separate Architecture suite is retired. Structural contracts belong in meaningful behavior tests; source-string matching is not proof of working software. `tests/Pest.php` and `phpunit.xml` own PHP discovery; `playwright.config.mjs` owns browser projects. **The suite currently integrated into `dev` is the documentation baseline.** The separately curated `testing` branch returns improvements to `dev` through an authorized integration; update this document and the [evidence matrix](../architecture/completion-criteria.md) after that integration, not by routinely treating unmerged Testing changes as accepted. A source/branch comparison is not a passing-test result.

## Running and discovering tests

```sh
composer test:unit
composer test:integration
composer test:feature
composer test:migration
composer test                  # standard PHP suites; disposable DB only
composer test:suites
composer test:groups
composer test:list
npm run test:js
npm run test:browser:component
npm run test:browser:e2e
npm run test:browser:profile
npm run test:browser
composer analyse
composer lint
```

The underlying suite commands above are not standalone safe database commands. Use the existing guarded runners with positive independent PostgreSQL isolation. Do not combine browser projects against a single seeded database. Special real-process PostgreSQL concurrency cases do not execute in an ordinary Pest or Continuous Integration (CI) run; they require the verified Windows PowerShell runners in the authorized checkout:

```powershell
& .\tests\Support\RunPublicationConcurrency.ps1 --compact
& .\tests\Support\RunPublicSessionConcurrency.ps1 --compact
```

These provision isolated PostgreSQL-17/tmpfs instances and verified paths. The public-session tests use independent HTTP workers with the same database session and Livewire navigation. Their actual separate result must be reported rather than claimed as ordinary CI coverage.

## Consolidated exact-candidate campaign

Source reviewed at `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46` and corrective runner integration `dev@3aa227d236f2191211e565a6fce1535f3ada3987` (2 December 2026). [tests/README.md](../../tests/README.md) defines preparation and the supported runner interface. The full campaign is Windows-host PowerShell (the Public Session runner requires Windows), in an explicitly approved isolated `dev` or `testing` checkout at the exact full SHA. Prepare the locked dependencies and browser binaries only after authorized trusted audit/lock resolution. Do not create root .env or .env.testing, reset an unrelated dirty checkout, use the persistent Preview database, or bypass a guard.

```powershell
& .\tests\Support\RunQualificationCampaign.ps1 -Candidate <approved-full-SHA> -Scope Full
```

This is the single coordinated execution interface, not authorization to launch it. [Qualification source verification](../../tests/Support/qualification-source.mjs) rejects SHA drift, staged changes, untracked source and structural/mode changes; the only allowed tracked content differences are published Filament assets matching actual prepared vendor files by hash. It records source, both lock hashes and published asset identity before stages and checks the same evidence throughout. Frontend evidence is pinned after a successful build/manifest check.

| Stage family | Scope and dependencies |
| --- | --- |
| PHP runner argument regression | Pure PowerShell test of the actual typed argument builder and invocation with stubs; failure blocks the shared isolated PHP/Browser runner stages. |
| Locked security audits | Both PHP and JavaScript including dev/build dependencies; failure or registry unavailability blocks dependency-executing stages. |
| Frontend and media base | JavaScript tests, production build and canonical manifest/output evidence; separately build the canonical Docker PHP/media base. |
| PHP and physical Schema | Unit, Integration excluding dedicated concurrency, Migration, Schema, Feature, Publication concurrency and PHPStan on the base, each isolated; strict warnings/empty/skipped/risky/incomplete gates for Pest. |
| Independent concurrency and style | Dedicated real Public Session runner and Pint. |
| Browser | Seven separate project invocations with retries zero: component-chromium, e2e-chromium, e2e-webkit-desktop, e2e-webkit-mobile, e2e-chromium-mobile, profiling-chromium, e2e-chromium-publication. Browser stages depend on successful frontend and base build; use fresh disposable seeds, never publish baseline privacy fixtures. WebKit emulation is not native Safari acceptance. |
| Source-only documentation | Links, route manifest and eight native architecture generator checks: inventory, relations, eloquent, import-diagrams, call-graph, lifecycles, ui-surfaces and working-operations. These run independently of dependency audit/database outcomes, use --check only and expose stale artifacts; Docs must reconcile and regenerate useful outputs before final freeze. Actual diagram render review remains separate. |

The [campaign implementation](../../tests/Support/RunQualificationCampaign.ps1) creates an owned `artifacts/qualification/campaign-<id>` evidence directory. Retain the manifest (exact candidate, start/finish, per-stage status/exit, lock hashes), source/frontend evidence, both audit logs, fresh structured Pest XML and Playwright JSON, profiling data, and positive isolated-runtime cleanup evidence. Schema success requires the full `postgresql-catalog.json` copied before teardown; preserve it with actual PostgreSQL version, applied migration state, isolation/identity evidence and source SHA for Docs-3. A green summary or logical Eloquent graph does not establish physical relationships. A missing required report or cleanup marker fails its stage; distinguish blocked stages from executed failures and skips. The audit-failure manifest records the blocking reason; stages not executed after that failure are not passes. Never retain credentials, private artist data or broad dumps in Git.

**Native corrective follow-up:** the original [campaign at 997f7af4](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7352223527) passed 21/32 stages, with four ordinary PHP suites blocked by scalar argument handling. The corrected shared runner uses typed arrays, the pure argument regression, a narrow disposable Pest mutation cache mount, bounded progress and retained exception diagnostics. Its native results remain pending. A separately approved targeted follow-up may use the existing isolated runner for selected suites/projects and preserve earlier exact-source evidence, with the candidate/source and frontend output checks, strict flags, fresh structured results and owned cleanup. A selected run is not a Full campaign; review affected dependencies and report retained versus fresh evidence separately.

The campaign is not the main-only coverage measurement, real production-image smoke, ingress/SMTP/Matomo check, representative artist-state recovery or actual device/editorial acceptance. See [Release](release.md) and [Runtime](../architecture/application-runtime-boundaries.md). No runtime stage or native Docs check was run by this review.

## Database and file safety

Never use the persistent local browser database or protected Validation/Production state for test execution. `Tests\TestCase` invokes `LocalPreviewDatabaseGuard`. Database-backed tests require positive verification of an independent disposable database, empty initial schema, PostgreSQL instance/version/identity, and isolated session/cache/storage/media/view and PHP temp paths. A CI env flag or process exit code is not isolation proof. Never weaken the guard to get a green result.

Standard Pest suites typically use in-memory sessions; that does not exercise races in a real database-backed session. The dedicated Public Session runner does. Browser E2E uses a seeded disposable application and PostgreSQL database, separate from persistent Preview.

## Durable regression rules

Choose the narrowest layer that demonstrates the actual failure and success/no-op boundaries. Prioritize persisted outcomes, HTTP requests, Filament/Livewire actions, authentication and permission revocation, publication consistency, append-only audit, media integrity, concurrency and error behavior. Remove duplicate incident scaffolding and tests that only pin filenames, CSS selectors or implementation details.

Authenticated admin mutations need meaningful verification from the domain result through persistence, append-only Activity/audit, one durable notification and one immediate header event per successful change, and no false success on no-op or failure. Close/reopen and browser-visible field state are separate acceptance evidence.

For performance, use request fan-out, idle behavior, payload budgets and console errors as stable structural contracts. Stopwatch timings on shared runners are diagnostic until repeated measured limits have been accepted. Browser profiling uses `artifacts/performance` and Playwright traces. Neither it nor a passing PHP test suite is a substitute for real browser/product acceptance.

## PHP line coverage

**Passing test count and assertion count are not a percentage of source covered.** With PCOV or Xdebug enabled, Pest measures the PHP `app/` source declared in `phpunit.xml`:

```sh
vendor/bin/pest --coverage-clover=coverage.xml
```

The existing `release.yml` workflow reports the combined PHP `app/` line-coverage baseline only on a separately user-authorized **manual run on `main`**, using the coverage-only PCOV derivative of the canonical PHP/media image and a verified disposable cluster. The qualification runner requests Clover directly, with a coverage-only 2 GiB PHP memory limit; the release workflow retains redacted diagnostics and available reports even when coverage fails. It prints covered/coverable statements and a percentage. No arbitrary coverage threshold is imposed before that first actual run. The calculation excludes JavaScript, Chromium and dedicated concurrent HTTP/database runners; it cannot be interpreted as end-to-end product coverage.

## CI, gates and retirement

The three permanent delivery workflows are `release.yml`, `preview.yml` and `runtime-image-smoke.yml`. Release verification also runs on pull requests targeting protected `main`; image publication and measured coverage remain main-only manual release operations. The other workflows remain manual-only. Release verification checks both locked dependency graphs, actual prepared source and canonical frontend output identity, the four isolated Pest suites, PHPStan, Pint and JS; main-only coverage excludes dedicated concurrency. The temporary `browser-profile.yml` workflow was removed. Runtime-image smoke builds the Preview and exact Release targets and tests the real production boot, separate migration and marker/readiness on owned disposable resources. The full campaign, seven browser projects, native Docs checks and dedicated concurrency remain separate from ordinary release verification.

During ordinary `dev` work, development agents do not automatically trigger, inspect or troubleshoot GitHub Actions. **Continuous Integration (CI) is not forbidden**: it may be used when the user explicitly requests that activity, including a pre-merge or release gate. Avoid indefinite CI polling and large multi-minute log retrieval that exhausts the chat; check bounded run summaries and specific failed steps instead. No paid Codex Testing operation or broad rerun is implied; the separately approved consolidated native qualification is the final execution gate. Updating CI source does not itself authorize CI execution. Release qualification and `main` promotion remain separate, explicitly authorized tasks described by `docs/operations/release.md`.

Migration/legacy tests are retained only until their documented cutover retirement condition. Remove obsolete Architecture/SitePages suite descriptions, obsolete runbooks, redundant regressions and replaced assertions. Keep the active `testing` curation aligned to the common architecture rather than establishing two incompatible permanent systems.
