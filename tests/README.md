# Test suites — canonical testing branch

Testing curates the canonical test suite and fixtures on `testing`; `dev` contains the last owner-approved integrated application and test source. Protect observable behavior and durable invariants, not repair history or implementation spellings. Test ownership stays with Testing; Dev workers do not maintain a second suite. Source integration is a reviewed selective transfer, never an unfiltered history merge or implicit release authorization.

## Source reconciliation and final gate

Review cumulative relevant changes since the last accepted integration, including shared components, dependencies, migrations and configuration. Consolidate the existing affected tests before adding cases. The owner defines freeze, exact candidate, execution scope and transfer approval. No Codex for Testing, no automatic CI, no broad rerun solely to reproduce previously passing cases, no protected-data operations. Repair application defects on testing only under specific stabilization authority; refer out-of-scope defects to Org. Keep actual test evidence tied to the executed source and verify the integrated tree separately. A transferred source tree is not a newly executed qualification; final integrated verification, native-device/manual acceptance, representative artist-data recovery and main/image release remain distinct gates.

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
composer analyse
composer lint
```

These are underlying suite entrypoints, not authorization or standalone safe database commands. Use the guarded runners below for qualification; do not run the all-project browser command or combine projects against one seeded database.

**Database safety:** Only run Integration/Feature/Migration or seeded browser tests in a positively verified disposable PostgreSQL environment with isolated application storage, cache, sessions, media and PHP temporary directories. `Tests\\TestCase` and `LocalPreviewDatabaseGuard` must not be bypassed. The persistent local preview database is never a test target; CI environment flags alone are not proof of isolation.

The configured WebKit projects reuse canonical scenarios: Gallery ordering, artwork/media delivery, public navigation/menu and desktop Rich Text editing; Chromium mobile covers its configured Gallery and artwork-fit scenarios. Playwright WebKit is **not** proof that native Safari passed on macOS or iOS. That requires a separate real-device acceptance check with versions and observed results recorded.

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

- **Clean installation:** Schema mode starts the same independently disposable PostgreSQL 17 cluster, checks effective application connection, empty schema and isolated paths, runs the full forward chain and records migration status and retains the existing read-only exporter's full `postgresql-catalog.json` in the owned qualification evidence directory before destroying the disposable runtime. Retain the source SHA, migration state, actual PostgreSQL version, isolation proof and matching catalog together; a reported successful migration or catalog summary is not verified physical ER evidence. A failure stops that database-dependent run; never fabricate the final schema or skip a historical migration. Independent pure/JavaScript/component checks remain executable if separately authorized.
- **Physical schema:** `DatabaseInvariantTest.php` and `PublicationFoundationTest.php` verify tracked Working/Committed shape, primary keys, validated constraints, usable indexes, core reference integrity and rejected invalid writes. The schemas have distinct roles; a copied LIVE relation need not possess identical foreign-key objects. Review actual column defaults, nullability, unique/check/index definitions, cross-schema references and obsolete stores using the Docs-owned catalog inventory (`scripts/export-architecture-postgres.php`), not an Eloquent-only diagram. Catalog counts do not constitute a full inventory or proof of absent bloat.
- **Historical compatibility:** the Migration suite and `PublicationVersionHistoryTest.php` exercise original checkpoint payloads and hashes, Artwork description, Vernissage, component identity, old Home/CV stores and forward-only transitions. Distinguish an intact historical checkpoint from one the current runtime can safely restore. The September backfill uses its historical table set, not the current publication table list. Historical Exhibition date/override projections preserve original payloads and hashes; missing flags follow the migration backfill and explicit flags stay unchanged. Reject unrecognized schema differences, including histories without evidence of a supported transformation.
- **Publication lifecycle:** existing Workflow, Restore, VersionHistory, SharedHistoryPayloadStore, media retention and dedicated concurrency owners verify actual row parity, insertion/deletion, Commit/Revert/Restore, immutable history, view/manifest triggers, rollback and consistent parallel reads. Run focused failures before the complete authorized qualification. Record actual pass/fail/skip/block evidence per suite and exact candidate.
- **Representative forward upgrade:** separate from a clean synthetic database. Requires an explicitly approved, independently recoverable and matching database/original-media backup, and a separately verified disposable copy of curated Validation data. Record the approved freeze, exact application and schema identities and matching original-media inventory. Rehearse forward migrations on the copy; compare counts, canonical identities, row contents, ordering and references for every table in `PublicationSnapshot::TABLES` in both Working and Committed. Preserve approved drafts and deliberate editorial changes from Legacy; do not force Working to equal Committed or rerun the legacy importer into the curated dataset. Use the existing `media:verify --retained` verifier and the read-only `cutover:verify <expected-isolated-database> --frozen-copy` evidence command as documented in [the cutover integrity contract](../docs/migration/cutover-integrity.md). They reuse canonical media verification, stored content references, SiteSection ownership, and checkpoint projections. The latter records all 16 tables in each schema, preserved history/actor fingerprints, per-table Working and LIVE differences, and retained original/variant/rights bytes; it requires a fresh PostgreSQL read-only transaction and the expected database identity. Retain the report privately, compare it with the independently frozen baseline and approved transformations, and perform an actual restore/rollback trial on a separate disposable copy. Evidence does not authorize or perform the rehearsal. Preserve checkpoint payloads, hashes, audit actor references and rights history; classify restorable and intentionally inspect-only history. A checkpoint with no affected rows may lack evidence of a supported transformation: verify actual source-era checkpoint populations instead of weakening the compatibility gate. Review the content/runtime transfer matrix against real constraints and provision fresh authorized Production credentials without deleting referenced audit identities or retaining reusable Validation authentication. Report missing backup/data/access, unresolved legacy orphans, index/constraint problems, and unknown bloat/unused-index measurements as pending release gates (#38/#209); no automatic cleanup, index removal or history mutation. The persistent Preview, Validation and Production environments are never qualification targets.

The database documentation owner reviews the read-only physical inventory and ER diagram; Testing owns execution evidence and defect escalation to Dev. Preserve the full sanitized catalog before runtime cleanup and link the exact matching application snapshot. A synthetic schema/restore pass is not the representative rehearsal. The canonical release workflow does not replace the dedicated Schema, real multi-process concurrency or browser/device acceptance gates. Platform backup/restore orchestration and access remain separately authorized. Keep evidence outside tracked application files; do not export credentials, data dumps, private runtime topology or artist content into Git.

## Coverage and CI

A passing test or assertion count is **not code coverage**. PHP `app/` line coverage requires an enabled PCOV/Xdebug driver, a verified disposable database and the measured Clover report. The retained `release.yml` reports a PHP baseline on main; no percentage threshold is configured. Browser and JavaScript tests and the separately run concurrency scenarios are not included in that PHP number.

Permanent delivery workflows are `release.yml`, `preview.yml` and `runtime-image-smoke.yml`. Release verification also runs automatically on pull requests targeting protected main. Ordinary pushes do not trigger it; release-image publication and measured coverage are main-only manual operations. The other workflows remain manual-only. The temporary diagnostic browser workflow is removed. Ordinary release verification is not the independent full qualification campaign; its ordinary Pest Integration and measured Coverage modes explicitly exclude dedicated concurrency scenarios, and it does not run the seeded browser projects. The permanent release gate audits both locked graphs (including development/build tools), rejects unresolved advisories or unavailable audits, uses the canonical PHP/media base and independent verified PostgreSQL runtimes, checks six manifest entries and all referenced outputs, and retains exact source/lock/generated-asset identity. Main-only coverage uses a PCOV-only derivative of the canonical PHP/media base, a coverage-only 2 GiB memory limit and a direct Clover report; available redacted diagnostics are retained even on failure. A green ordinary release gate is not proof of the separately required full campaign or native device and representative data gates. Never auto-upgrade locks from a generic audit count. No new CI or release execution without explicit approval.

## Regression policy

1. Identify the violated visible/domain invariant.
2. Test the narrowest meaningful behavior, including failure/no-op boundaries.
3. Verify database/HTTP/browser outcomes rather than source-string matches.
4. Compare actual source changes and both Git trees; delete superseded assertions, orphaned fixtures, repair-era scaffolding and files accidentally resurrected by rename detection.
5. Do not silently skip required fixtures or weaken assertions to obtain green results.
6. Distinguish source review, actual test runs, browser review and user acceptance.

Canonical strategy: [docs/operations/testing.md](../docs/operations/testing.md).

The three real Admin-to-Public Commit scenarios run exclusively in `e2e-chromium-publication`, with a fresh disposable seed separate from the six other browser projects. Browser qualification requires exactly one literal `--project=<configured-project>` per invocation (except `-PreflightOnly`). The Full campaign runs all seven separately; never publish the deliberate Working-only privacy fixtures in the baseline Public test database.

For an explicitly approved exact candidate, use the existing Windows campaign coordinator from an isolated dev/testing checkout without root .env or .env.testing. Prepare dependencies using the exact reviewed locks and installed Playwright browser binaries. Do not repair or reset a dirty worktree. The source verifier permits only published Filament output identical to the prepared vendor package; all other source, staged, mode and untracked changes fail. The campaign retains exact source SHA, lock and published-asset hashes, manifest and generated output hashes, both locked machine-readable audit results, per-stage exit codes, Pest JUnit, actual browser discovery and results, profiling, physical catalog and owned cleanup evidence in artifacts/qualification.

```powershell
& .\tests\Support\RunQualificationCampaign.ps1 -Candidate <approved-full-SHA> -Scope Full
```

This is the single full qualification scope: both audits, JavaScript, frontend build and manifest, canonical media base, Unit, Integration (excluding dedicated concurrency), Migration, Schema/catalog, Feature, Publication and Public Session concurrency, PHPStan/Pint, all seven separately seeded Playwright projects, native documentation-link/route checks and all eight existing source architecture generator checks (`--check`, not `--write`). Audits must pass before project dependency execution. Failed prerequisites block only dependent stages; source identity drift stops the campaign. Native generator checks fail on stale artifacts; Docs owners regenerate and review them before candidate freeze, and retain actual render evidence separately. The existing production image smoke contract is `docker build --target release --build-arg APP_GIT_SHA=<approved-full-SHA> -t moeller-lars-release-smoke .` followed, in an approved Docker-capable Bash environment, by `bash scripts/smoke-release-image.sh moeller-lars-release-smoke <approved-full-SHA>`. It owns only a temporary isolated network/database and containers; it checks real production entrypoint, explicit migration, negative boot cases, immutable HTTP marker and Storage readiness. It is not a deployment or real public ingress/mail/Matomo check. Production runtime/image/ingress, measured main coverage, real-device/manual acceptance and actual artist-data recovery require their own authorized evidence on the accepted candidate. No new diagnostic CI, automatic branch updates, dependency changes or deployment. Use an existing individual runner for explicitly approved targeted checks; there is no historical FeatureRepair mode.

For a short isolation-only check (no migrations, seeding or test cases), use `-QualificationSuite Browser -PreflightOnly` with the existing runner. It checks the Browser container's actual www-data PHP environment, exact runtime marker, independent cluster and disabled persistent/destructive flags; successful proof still does not qualify Browser tests. Every qualification container explicitly overrides inherited Preview mode; do not modify the preview image or host environment files.

For individual authorized qualification stages, use the existing PostgreSQL runner's explicit suite mode on a supported host. The full campaign currently requires an approved isolated worktree and the Windows-path Public Session runner; Linux container mode refers to the PHP actor, not automatic support for every host:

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

Prepare the locked frontend build and configured browser binaries for an approved candidate. Run exactly one seeded browser project per invocation, for example:

```powershell
& .\tests\Support\RunPublicationConcurrency.ps1 -QualificationSuite Browser --project=e2e-webkit-desktop --retries=0
```

Browser mode starts canonical Apache on a loopback port and seeds media as Apache's worker user. A targeted selection must match the intended real Playwright discovery, including the exact test titles/project; retain structured attempts, errors and independent cleanup evidence. Do not run every project on one seed.
