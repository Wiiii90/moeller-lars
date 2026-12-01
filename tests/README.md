# Test suites — canonical testing branch

**Active preparatory phase:** The 2026-11-09 stabilization exception has ended. `dev` is active and owns application behavior; Testing owns the canonical test suite and fixtures on `testing`, based on pinned Dev source snapshots. A snapshot sync is not a passed test. The next complete qualification requires a user-declared Dev freeze, positively isolated execution, registered Testing Worker review and explicit selective-transfer approval. No application fixes on Testing without new explicit authorization.

Tests protect observable domain/product behavior and durable invariants, not repair history or implementation spellings. **`testing` is the authoritative curated suite**; `dev` carries ongoing application features but Dev workers no longer create or maintain tests. The current production changes are periodically merged into `testing` while preserving canonical test deletions and refactors. Only an explicitly authorized, isolated qualification and user-directed promotion puts the curated suite back on `dev` before cutover; `main` is a separate release step.

## Source reconciliation and final gate

Review the cumulative `dev` source changes since the last accepted integration, including framework/library changes, shared components, migrations and test configuration. Reconsider and consolidate the whole affected suite rather than adding branch-specific regressions. Preparatory reconciliation may run in parallel with Dev.

Final Codex/native qualification requires **a user-declared Dev freeze**, a verified exact candidate, a positively isolated disposable database/filesystem, owner-reviewed results and explicit approval before selective transfer. While Dev is active, correct obsolete tests and fixtures only on Testing; send confirmed application defects to the owning Dev worker. New Dev commits require source reconciliation and proportionate follow-up checks at the appropriate gate. Never infer browser/user acceptance from authored test code.

## Layers

| Layer | Location | Purpose |
| --- | --- | --- |
| Unit | `tests/Unit` | Pure deterministic behavior |
| Integration | `tests/Integration` | Domain services, PostgreSQL, files/media, adapters and concurrency |
| Feature | `tests/Feature/Admin`, `tests/Feature/Public` | Livewire/Filament and HTTP behavior, persisted outcomes |
| Migration | `tests/Migration` | Compatibility/cutover guarantees with retirement conditions |
| JavaScript | `tests/js` | Node-based frontend logic |
| Browser | `tests/browser/component`, `e2e`, `profiling` | Chromium components, real HTTP/browser flows, WebKit desktop/mobile smoke tests and Chromium profiling |

PHP discovery is defined by `phpunit.xml` and `tests/Pest.php`. Playwright uses `playwright.config.mjs`. There is **no separate Architecture suite**.

## Commands

```sh
composer test:unit
composer test:integration
composer test:feature
composer test:migration
npm run test:js
npm run test:browser:component
npm run test:browser:e2e
npm run test:browser:profile
npm run test:browser
npx playwright test --config=playwright.config.mjs --project=e2e-webkit-desktop --project=e2e-webkit-mobile
composer analyse
composer lint
```

**Database safety:** Only run Integration/Feature/Migration or seeded browser tests in a positively verified disposable PostgreSQL environment with isolated application storage, cache, sessions, media and PHP temporary directories. `Tests\\TestCase` and `LocalPreviewDatabaseGuard` must not be bypassed. The persistent local preview database is never a test target; CI environment flags alone are not proof of isolation.

The WebKit desktop/mobile projects reuse the existing Gallery ordering, media delivery, mobile menu and desktop public navigation tests. Playwright WebKit is **not** proof that native Safari passed on macOS or iOS. That requires a separate real-device acceptance check with versions and observed results recorded.

Two special PostgreSQL-17/tmpfs concurrency suites need their dedicated Windows PowerShell isolation runners, from an authorized `dev` or `testing` checkout:

```powershell
& .\tests\Support\RunPublicationConcurrency.ps1 --compact
& .\tests\Support\RunPublicSessionConcurrency.ps1 --compact
```

These runners are **not** executed by ordinary `composer test:integration` or the standard CI PHP suites; their prerequisites are explicit and fail closed. The Public Session runner exercises two real HTTP processes, a shared database session and Livewire navigation.

## Frozen database and pre-cutover qualification

The frozen application candidate must pass the physical PostgreSQL 17 gate in addition to the ordinary test suites. **Only after the project owner declares the exact Dev freeze and separately authorizes execution**, verify source parity (including migration/configuration/dependency files and the intentional test-only support exceptions). Use the existing isolated runner; no second database test framework.

```powershell
& .\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Schema -Linux
& .\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Migration -Linux --compact
& .\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Integration -Linux --filter "physical tracked table identities|September backfilled checkpoint|protected Home identity" --compact
```

- **Clean installation:** Schema mode starts the same independently disposable PostgreSQL 17 cluster, checks effective application connection, empty schema and isolated paths, runs the full forward chain and records migration status and the existing read-only catalog exporter's summary. A failure stops that database-dependent run; never fabricate the final schema or skip a historical migration. Independent pure/JavaScript/component checks remain executable if separately authorized.
- **Physical schema:** `DatabaseInvariantTest.php` and `PublicationFoundationTest.php` verify tracked Working/Committed shape, primary keys, validated constraints, usable indexes, core reference integrity and rejected invalid writes. The schemas have distinct roles; a copied LIVE relation need not possess identical foreign-key objects. Review actual column defaults, nullability, unique/check/index definitions, cross-schema references and obsolete stores using the Docs-owned catalog inventory (`scripts/export-architecture-postgres.php`), not an Eloquent-only diagram. Catalog counts do not constitute a full inventory or proof of absent bloat.
- **Historical compatibility:** the Migration suite and `PublicationVersionHistoryTest.php` exercise original checkpoint payloads and hashes, Artwork description, Vernissage, component identity, old Home/CV stores and forward-only transitions. Distinguish an intact historical checkpoint from one the current runtime can safely restore. Investigate the September backfill against the schema and table list valid on that date.
- **Publication lifecycle:** existing Workflow, Restore, VersionHistory, SharedHistoryPayloadStore, media retention and dedicated concurrency owners verify actual row parity, insertion/deletion, Commit/Revert/Restore, immutable history, view/manifest triggers, rollback and consistent parallel reads. Run focused failures before the complete authorized qualification. Record actual pass/fail/skip/block evidence per suite and exact candidate.
- **Representative forward upgrade:** separate from a clean synthetic database. Requires an explicitly approved, independently recoverable and matching database/original-media backup, and a separately verified disposable copy of curated Validation data. Rehearse forward migrations on the copy, compare row and reference counts, original media checksums/retention, Working/Committed/history and approved editorial deltas. Report missing backup/data/access, unresolved legacy orphans, index/constraint problems, and unknown bloat/unused-index measurements as pending release gates (#38/#209); no automatic cleanup, index removal or history mutation. The persistent Preview, Validation and Production environments are never qualification targets.

Docs Worker 3 owns the read-only physical inventory/ER diagram; Testing owns execution evidence and defect escalation to Dev. A summary or synthetic run does not replace the representative rehearsal. Keep evidence outside tracked application files; do not export credentials, data dumps, private runtime topology or artist content into Git.

## Coverage and CI

The number of passing tests or PHPUnit assertions is **not a code-coverage percentage**. For a PHP `app/` line-coverage measurement use Pest with an enabled PCOV/Xdebug coverage driver and an isolated database. The canonical `release.yml` workflow measures and reports a combined PHP line-coverage baseline on pull requests to `main` and on `main`; there is currently **no percentage threshold**. JavaScript and browser tests are not included in that PHP number.

During preparatory Testing work, source and test code can be reconciled without triggering GitHub Actions or a final qualification run. The user separately authorizes an isolated final test campaign after freezing `dev`; the curated tests, permitted support, and approved stabilization changes are later transferred into `dev` with explicit approval. `main` promotion is independent.

## Regression policy

1. Identify the violated visible/domain invariant.
2. Test the narrowest meaningful behavior, including failure/no-op boundaries.
3. Verify database/HTTP/browser outcomes rather than source-string matches.
4. Compare actual source changes and both Git trees; delete superseded assertions, orphaned fixtures, repair-era scaffolding and files accidentally resurrected by rename detection.
5. Do not silently skip required fixtures or weaken assertions to obtain green results.
6. Distinguish source review, actual test runs, browser review and user acceptance.

Canonical strategy: [docs/operations/testing.md](../docs/operations/testing.md).

The three real Admin-to-Public Commit scenarios run exclusively in `e2e-chromium-publication`, with a fresh disposable seed separate from the six other browser projects. Browser qualification requires exactly one literal `--project=<configured-project>` per invocation (except `-PreflightOnly`). The Full campaign runs all seven separately; never publish the deliberate Working-only privacy fixtures in the baseline Public test database.

For an explicitly approved candidate, from the existing clean `testing` worktree, use the one-command campaign coordinator (`RunQualificationCampaign.ps1`). Supply the exact approved 40-character local commit with `-Candidate` and `-Scope FeatureRepair` for the previous affected Feature group, or `-Scope Full` for the final full gate. The coordinator does not update branches, install dependencies, create a database itself, invoke CI, or deploy. It calls the existing isolated runners and records the exact SHA, lock-file hashes, per-stage exit codes, console and underlying runner logs, Playwright results and profiling evidence under the single ignored checkout-relative `artifacts/qualification/` evidence root, one campaign directory with one subdirectory per stage. Independent stages continue after failures; a failed build blocks browser stages. Review every result, warnings, skips and actual installed dependency/build parity before claiming acceptance.

For a short isolation-only check (no migrations, seeding or test cases), use `-QualificationSuite Browser -PreflightOnly` with the existing runner. It checks the Browser container's actual www-data PHP environment, exact runtime marker, independent cluster and disabled persistent/destructive flags; successful proof still does not qualify Browser tests. Every qualification container explicitly overrides inherited Preview mode; do not modify the preview image or host environment files.

For individual authorized local Windows qualification stages, use the existing PostgreSQL runner's explicit suite mode:

```powershell
& .\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Unit -Linux --compact --fail-on-warning
& .\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Migration -Linux --compact --fail-on-warning
& .\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Integration -Linux --exclude-group=concurrency --compact --fail-on-warning
& .\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Feature -Linux --compact --fail-on-warning
& .\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Analyse -Linux
```

Each invocation owns a fresh PostgreSQL cluster and runtime directory. Relative Laravel cache
paths resolve inside that runtime on Windows. The runner checks the effective Laravel connection,
cluster identifier, empty schema and runtime paths before enabling the existing disposable
database guard flags and launching Pest. For Pest qualification modes, the runner and
`Tests\TestCase` share the verified, empty runtime `.env.testing` through
`MOELLER_LARS_QUALIFICATION_RUNTIME`; all settings come from the process environment.
An absent, non-empty or out-of-runtime placeholder fails closed. Never create a
project-root `.env` or `.env.testing` for this runner or suppress bootstrap warnings.
Existing root environment files are never moved or deleted. Linux qualification masks
regular root `.env` / `.env.testing` files with the disposable empty file using
read-only container bind mounts. The effective preflight rejects any nonempty,
nonregular or unreadable root environment file before Laravel boots; native
qualification still requires both root files to be absent. A terminating runner
error exits nonzero; do not interpret a prior native command's exit code as success.
The isolated runners write qualification logs and browser artifacts under
`artifacts/qualification/`, not scattered host temporary log paths. A direct run
owns one new directory; a campaign child uses its existing stage directory.
The campaign evidence directory is not used as general-purpose temporary storage.
Keep the structured browser result and failure-only traces/screenshots, not a second
HTML report tree. Move fresh profiling evidence into the same run directory.
Browser line progress remains visible; the runner shows a bounded 16-line tail.
Disposable runtime files and owned containers are removed by the existing guarded
cleanup on both success and failure. Evidence is retained until reviewed; the
responsible worker must explicitly arrange deletion of reviewed obsolete run
directories and report abandoned runtime separately. Do not silently leave
unlimited old reports, purge unknown files, delete unreviewed failure evidence,
or clean an active campaign. Normal dependencies/build output and persistent data
are not disposable qualification evidence. No extra logging wrapper is needed.
Pass multiple explicit test files or affected directories in one invocation to reuse
the positively isolated cluster; add `--fail-on-warning` for warning-free qualification.


For media-dependent suites, append `-Linux` after the suite name or use it
as the first argument for the dedicated Publication runner. The runner uses
the locally built runtime image with libvips, ExifTool and FFmpeg, mounts the
checkout read-only, and verifies the new database through the application's
effective connection before starting a regular Pest suite.

Run seeded browser projects with `npm run build` followed by
`.\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Browser`.
Browser mode starts Apache on a loopback port and seeds media as Apache's
worker user. Install Chromium and WebKit for the locked Playwright version.
