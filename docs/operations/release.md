# Application release contract

This document defines the `moeller-lars` application artifact/runtime contract. Production/Validation topology and operator runbooks are owned by [`Wiiii90/server-platform`](https://github.com/Wiiii90/server-platform).

## CI workflows

Canonical verification/release workflow:

```text
.github/workflows/release.yml
```

**Manual execution only (user-approved, 2026-10-26):** `release.yml`, `runtime-image-smoke.yml` and `preview.yml` use only `workflow_dispatch`. The temporary/legacy `browser-profile.yml` and diagnostic helper were removed after the authorized Testing transfer (2 December 2026); no further diagnostic CI is authorized by that cleanup. Ordinary pushes to `dev` or `main` and pull requests no longer start their jobs. CI must be expressly requested by the user; a coding commit, merge approval, or documentation change does not authorize a workflow dispatch or run inspection. From the Actions interface, explicitly choose the intended branch or exact release source before starting a workflow. In `release.yml`, verification runs for the selected branch, while the immutable release image and associated status reporting remain additionally restricted to a **manual dispatch on `main`** and successful verification. This manual trigger change does not itself publish an image or promote to `main`. The disposable PostgreSQL service is marked with `MOELLER_LARS_DISPOSABLE_TEST_DATABASE=1` inside GitHub Actions.

Rapid protected-Validation browser workflow:

```text
.github/workflows/preview.yml
```

`preview.yml` builds/publishes an exact-SHA preview image without the full release suite. It does not publish release qualification and does not authorize Production use.

Canonical SHA tag:

```text
ghcr.io/wiiii90/moeller-lars:<40-character-git-sha>
```

Tag existence alone is not release evidence. A deployable release candidate requires exact source SHA, immutable OCI digest and successful canonical release verification for that source.

## Browser reconciliation versus release

The branch/review workflow is defined in [AGENTS.md](../../AGENTS.md). Browser review uses an exact dev candidate and the existing lightweight local preview image.

That loop is deliberately separate from release qualification:

1. source-review and integrate worker diffs into dev under the AGENTS contract;
2. run only the migrations required by that candidate against the persistent local preview database;
3. build/recreate the local preview once per coherent browser cycle;
4. collect browser/editorial acceptance;
5. repeat only when the accepted fix set changes.

A local container being healthy means only that the candidate boots. It is not browser acceptance, Validation acceptance or release qualification.

Do not trigger verification merely to inspect a CSS/Blade/editorial-workspace iteration. No ordinary `dev` push starts the verification workflow: only a separate, explicit user request authorizes a manual run.

## Accepted candidate promotion to `main`

**One-time mandatory pre-promotion reminder — public Git history:** Before the **next** user-approved transfer or push to protected `main`, the responsible release/Docs worker **must explicitly remind the user** that the formerly tracked public `docs/adr/ADR-0001-APPLICATION-STACK.md` and `docs/adr/ADR-0002-HOSTING-COST-BASELINE.md` are still present in prior Git commits (and, at the time this task was deferred, in the old `main` tip). The user intentionally deferred cleanup to this event. **Pause ordinary promotion until the user decides/authorizes the one-time repository-wide history cleanup.** This is not a routine documentation commit or Pull Request: coordinate worker freeze, private backup, complete inventory of reachable sensitive paths/content, Git-history filtering of all relevant branches/tags and relevant commit metadata, protection-aware controlled force updates, cleanup of stale refs/caches where GitHub permits, fresh clone/reconciliation instructions, and reinstatement/verification of all protections. A normal promotion Pull Request alone does **not** erase old commits. Never silently weaken branch protection, rewrite shared history, run verification or deploy without separate authorization. After the user confirms completion or explicitly cancels this one-time action, **delete this reminder paragraph**; do not make a new file or permanent special workflow.


When an exact integrated `dev` candidate has browser/product acceptance and the owner authorizes promotion:

1. Finish durable documentation, curated test/refactor integration and acceptance-issue/release-note reconciliation against the accepted Dev source. The historical v0.4 milestone closeout does not qualify a later candidate.
2. Complete the outstanding separately authorized history-sanitization gate above before promotion.
3. Build a reviewed **filtered release export on the current protected `main` base** with the accepted application, tests and permanent documentation; do not make worker-bearing Dev history a parent. The shared [branch integration boundary](../../.agents/README.md#branch-integration--prevent-temporary-files-from-escaping) governs exclusions. Preserve target-local policy rather than importing a foreign `AGENTS.md`.
4. Review the complete tree differences against the exact accepted Dev source, including every excluded branch-local path and intentional target-local difference. Run the existing guard in an authorized checkout: `php scripts/check-branch-transfer.php --base=<full-main-HEAD> --candidate=<full-export-SHA> --target=main`. Check the resulting tree and introduced history for worker/Org coordination data and other private material. The guard checks the introduced range, not all previously reachable history; it does not replace the separate history-sanitization gate.
5. Put the checked export on the temporary promotion branch `chore/promote-<short-dev-sha>-to-main` and open its protected-main Pull Request (PR). Never use permanent `dev` itself as the PR head. Review required protection checks and obtain any separate manual workflow authorization; a PR or merge does not start verification automatically.
6. Merge the reviewed promotion only after required gates pass. Verify the resulting main tree matches the reviewed export and permanent Dev still exists. Do not require worker-bearing Dev commits to become ancestors of main; preserve the accepted source SHA and actual export/main SHA as distinct provenance.
7. With separate explicit authorization, dispatch canonical `release.yml` on the intended main revision; confirm the run source and exact immutable image digest before using the artifact.
8. With separate explicit deployment authorization, update protected Validation from that final main release image, preserving editorial data. Verify release identity, health, migrations/media and remaining release-candidate checks.

The temporary promotion branch prevents automatic merged-PR head deletion from affecting permanent Dev. It must carry the filtered candidate rather than unrestricted Dev ancestry.

Do not rebuild the same release candidate from a different branch after promotion. A branch/SHA preview can be useful before `main`, but it is not the release-qualified artifact used for final candidate Validation.

## Fast protected Validation preview loop

When protected Validation is required:

1. work on the intended source branch and run risk-appropriate targeted checks;
2. push the exact branch/SHA;
3. run `scripts/validation-preview.ps1 <branch-or-sha>`;
4. the helper resolves exact SHA, dispatches/waits for `preview.yml`;
5. after success use the existing platform helper printed by that script;
6. perform browser acceptance against protected Validation.

The preview workflow is not release qualification. Once a candidate has been accepted and promoted to `main`, use the canonical verified `main` release image for release-candidate Validation instead of rebuilding it through `preview.yml`. Do not invent host commands/topology outside the existing platform contract.

Worker integration and branch deletion follow `AGENTS.md`. A protected Validation preview is a separate explicitly authorized operation.

## Verification gates

The canonical verification job covers, in order:

- Composer dependency installation and locked dependency security audit;
- frontend dependency installation, generated analytics map and Vite production build;
- Vite manifest contract verification;
- Pest Unit tests;
- Pest Integration tests;
- Pest Feature tests;
- Pest Migration tests;
- PHPStan/Larastan static analysis;
- Pint formatting verification;
- JavaScript tests through Node's built-in test runner.

For an expressly authorized **manual release verification on `main`**, combined PHP `app/` line coverage is measured with PCOV and reported as a percentage plus covered/coverable statements. There is no invented baseline or arbitrary threshold; this number excludes JS, Chromium and separate multi-process PostgreSQL/HTTP concurrency runs.

All verification steps are blocking. PHPStan has no `continue-on-error` escape hatch, and the project does not use a broad PHPStan baseline or ignore set to hide application debt. Test warnings and static-analysis failures are repaired at their source rather than suppressed to obtain a green workflow.

The **four current Pest layers** (Unit, Integration, Feature, Migration) are intentionally separate verification steps so failures are attributed to their owning layer. The job is fail-fast: if an earlier blocking step fails, later verification steps are skipped for that run and must be observed on the next green-through-that-point run.

Commands used in disposable CI (not a recipe for the persistent local browser database):

```sh
composer test:unit
composer test:integration
composer test:feature
composer test:migration
composer analyse
vendor/bin/pint --test
npm run test:js
npm run build
```

Any agent or worker that changes PHP must treat Pint as a pre-push gate, not as a CI-only check. Before committing/pushing the final PHP diff, run `vendor/bin/pint --test`. If it fails, run Pint to fix the affected PHP formatting, inspect that formatting diff, and rerun `vendor/bin/pint --test` before pushing. Do not use the remote CI run as the first place where PHP formatting is discovered.

`composer test` remains available for running all PHP tests together when a disposable test database context is already established. The durable layer ownership, placement rules and browser-testing direction are defined in [TESTING.md](testing.md).

The current [release workflow](../../.github/workflows/release.yml) also runs `composer audit --locked --no-interaction`. Its ordinary verify/coverage jobs do not constitute the positively identified dedicated Schema/catalog, concurrency, seeded browser/actual-device or representative artist-state recovery qualifications; dedicated concurrency cases require their own runner markers. Source-confirmed release issue at `dev@430bcd9746a253ce75b577a668c4508b81aed6f8`: the Vite manifest check expects separate `resources/css/admin/auth.css` and `resources/css/admin/table-flow.css` entries, but [vite.config.js](../../vite.config.js) declares the consolidated `resources/css/admin.css` entry. [Testing-1's closure handoff](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7334032510) identifies this mismatch; review the actual manifest and canonical consumer contract before release, not by reviving obsolete entrypoints or silently removing verification. The same handoff records `npm ci` reporting five vulnerabilities (three high, two critical) on the unchanged lockfile. Exact affected packages/advisories and exposure remain unverified; require authorized dependency triage before release, not speculative upgrades. No release run is claimed here.

Browser/product acceptance remains separate evidence.

## Runtime interface

- protocol: HTTP;
- internal application container port: `8080`;
- health endpoint: `GET /up`;
- platform ingress proxies privately to the application container;
- concrete Production host ports/network names/persistent paths are platform details.

The image boots from runtime environment injection. Application bootstrap must not depend on a pre-existing Vite manifest merely to discover packages/configuration.

## Local preview interface

The current project workflow may reuse the lightweight local browser preview documented in `AGENTS.md` and the current continuation prompt. The durable known interface is:

- browser URL `http://127.0.0.1:8001`;
- application image internal port `8080`;
- local preview build target `local-preview` in the root `Dockerfile`;
- opt-in Compose service `preview` and Windows helper `scripts/local-preview.ps1`.

Local container names/mount source paths are iteration details, not Production topology. The current follow-up prompt carries their exact transient values when needed.

The local browser database is persistent and is not a PHPUnit target. Feature/Pest
tests run only in the explicit disposable CI database context; local preview work
uses narrow static checks and browser review instead.

## Media/runtime envelope

The [Media upload and capacity contract](../media.md#upload-limits-and-capacity) owns the current admission rules and supported formats. Protected runtime must supply a valid measurable `MEDIA_STORAGE_QUOTA_BYTES` allowance for new resumable transfers and sufficient private staging/physical space. The resumable request body is bounded to 16 MiB per chunk; the separate Livewire temporary-file path has a 512 MiB per-file rule. Do not treat either transport constraint as the former per-type original-byte configuration or as a guarantee that a large file can be finalized. Verify the actual ingress request limits, processing envelope, canonical derivative generation and authoritative whole-site admission on the exact candidate. Consumer support may be narrower than the Storage format policy.

**Rights delivery is a separately authorized rollout**, not an automatic consequence of an application build. `MEDIA_RIGHTS_PREPARATION_ENABLED` and `MEDIA_RIGHTS_DELIVERY_ENABLED` default to false. Before enabling delivery, verify the optional schema migration, queued/offline preparation and worker isolation, the single current `public-v2` libvips thumbnail contract, with verified explicit legacy conversion where required, full-quality rights artifact integrity, and `MediaRightsPublicationSelections` readiness for **every** publicly eligible Working image under the existing Publication preflight. Review history/Undo retention, operator backups, image rights/metadata and public HTTP/cache behavior with isolated execution before Validation or Production. This is a release gate, not a new second media or publication subsystem. See [canonical rights implementation](../public/rights-privacy.md#b-rights-metadata-across-storage-public-files-and-seo).

## Release notes and Dashboard announcements

The [root Changelog index](../../CHANGELOG.md) links technical release-note Markdown stored once under `resources/release-notes/versions/`; artist-facing pre-release/milestone Announcements live under `resources/release-notes/announcements/`. The existing Dashboard feed reads these code-owned files using a versioned `config/dashboard-feed.php` manifest and a shared safe Markdown renderer, **not** a second database text copy. Notification/Contact rows are separate Inbox data. Exact previous-to-candidate Git ranges and accepted issues inform the editorially reviewed final shipped behavior, not every intermediate correction. Major milestone Announcements link to their Changelog; patches require version notes but do not automatically require an Announcement. Historical v0.1–v0.3 milestone *completion dates* do **not** assert Production deployments or annotated Git release tags.

Before **approving** a candidate, review the release version/date/SHA, manifest entry, actual notes and artist-facing Announcement, then verify the in-Dashboard link. Current source tests for manifest/file consistency are **authored, not executed here**, and a code-owned note becoming visible on Validation is not itself a Production release. No CI/cron release-note generator is specified by this document.

## Current media/appearance schema qualification for cutover

The [migration plan](../migration/plan.md#forward-migration-qualification) owns the exact-candidate forward compatibility gate and protected editorial data boundary. Review the [schema evolution trace](../architecture/schema-evolution.md) for historical/source evidence, including optional rights artifacts and Gallery/Appearance changes. No source-only review establishes deployed migration state or authorizes a rehearsal on protected Validation.

## Database migrations

- database: PostgreSQL;
- forward migration command: `php artisan migrate --force`;
- migration execution is a deliberate deployment/preview step, not an implicit app-container startup side effect;
- migration failure blocks activation of that candidate.

The original 1 December frozen Dev failed the historical Publication backfill. The accepted repair and additional checkpoint-restore fixes were transferred to `dev@430bcd9746a253ce75b577a668c4508b81aed6f8` on 2 December. Known residual tests were resolved across pinned Testing revisions, including the last WebKit case; the transfer is not a fresh all-green integrated run. See the [schema evolution trace](../architecture/schema-evolution.md#historical-publication-migrations-and-the-mutable-backfill-dependency) for exact revisions and evidence. No release approval, physical catalog or protected-environment migration follows from those results; the actual integrated candidate must be qualified.

Data migrations may be intentionally forward-only. Rollback can require restoring the matching recoverable database/media state rather than `migrate:rollback`.

Current pre-cutover reconciliation includes forward canonicalization of Journal Rich Text media and Exhibition presentation/restore state. Admin authentication also requires the forward user-table migration that provides Filament app-authentication secret/recovery-code storage. See [MIGRATION-INVARIANTS.md](../migration/invariants.md) for migration/reconciliation rules and [Admin authentication](../admin/authentication.md) for the auth contract.

## Persistent state

Authoritative non-reproducible state:

- PostgreSQL application data;
- canonical private MediaAsset originals.

For the initial Production cutover, the approved and frozen **artist-curated protected Validation content plus matching originals** are the intended data source. Restore/reconstruct them independently into Production after explicit environment-specific sanitation and verify. Ordinary Validation preview deployments must not reset editorial work; old Legacy remains provenance rather than a new mandatory final import. See [MIGRATION-PLAN.md](../migration/plan.md#6-protected-validation-and-editorial-authority) and [#209](https://github.com/Wiiii90/moeller-lars/issues/209).

Recovery-critical generated state is distinct from disposable caches. Preserve the canonical required image thumbnails, video posters and any selected/retained rights artifacts with their matching registry, Publication and recovery state, or establish an explicitly verified recovery method that reproduces the required identity and bytes. A new arbitrary derivative is not interchangeable with an immutable referenced revision. Laravel caches/views and other disposable runtime caches can be rebuilt. See the [Media contract](../media.md) for the current variant and cleanup rules.

The platform chooses actual Production/Validation mount paths.

## Required runtime configuration

Production requires normal Laravel/application values including APP_ENV/APP_KEY/APP_URL, PostgreSQL, secure session/cookies, media disk/quota/type limits, mail transport/sender, Contact recipient fallback and Matomo configuration where enabled.

Admin password recovery uses the normal Laravel mail interface. Production/Validation must inject the actual SMTP/runtime values (`MAIL_MAILER`, scheme/host/port, credentials where required, EHLO domain where required, and sender identity) through platform configuration. `.env.example` is the variable-name/default reference only and local development intentionally defaults to the log mailer. Concrete mail-server topology/credentials belong to `server-platform`, not this repository.

Real secrets never belong in Git. See [ADMIN-AUTHENTICATION.md](../admin/authentication.md).

## Matomo

Tracking and Reporting are independent:

```text
MATOMO_TRACKING_ENABLED
MATOMO_REPORTING_ENABLED
```

Validation may keep tracking disabled while using a restricted read-only Reporting identity. Reporting failure must not become a dependency for public rendering or ordinary admin editing.

## Administrator provisioning

No legacy admin credential is migrated/seeded and public admin registration is not enabled.

```sh
php artisan admin:provision
```

Password input remains interactive/hidden and is not accepted as a command-line argument. Newly provisioned administrators can use the panel without MFA enrollment and may enable TOTP/recovery codes later from the Account dialog. Provisioning, account password changes and password reset share the canonical policy in [Admin authentication](../admin/authentication.md). Password recovery is email-based and sends a reset link, never an existing password.

## Workers and scheduling

**Source checked at `dev@f93688ced0ee8145f29c3e4a7819151883c875dd` (not a deployed-runtime check).** Contact delivery and administrator password-reset mail are synchronous; scheduled Blog visibility derives from persisted timestamps and does not require a separate publish job.

**Optional media-rights queue.** Rights preparation is disabled by default. When authorized and enabled, `PrepareMediaRightsImage` and `PrepareMediaRightsBatch` explicitly use the Laravel database connection and `media-rights` queue. Image preparation runs after successful ingest/commit or relevant rights changes; batch preparation is bounded to 20 image IDs per pass. The local Preview helper starts the existing dedicated worker using the same application image and its matching database/private media volume. Its configured retry interval is 240 seconds, beyond the image job's 180-second timeout (three attempts). Do not equate starting the worker with enabling preparation, enabling public delivery or confirming a prepared revision. The [rights contract](../public/rights-privacy.md#b-rights-metadata-across-storage-public-files-and-seo) owns artifact/Publication semantics. Before any authorized enabled rollout, verify platform worker supervision, isolation, compatible timeout/retry behavior, failed-job recovery and actual queue completion.

**Daily maintenance.** [Console declarations](../../routes/console.php) register two daily tasks with overlap prevention and single-server execution:

- `media:uploads:prune` reclaims private upload sessions expired after 48 hours, not canonical media originals.
- `contact:purge --apply` deletes database Contact messages older than 180 days through `ContactMessageRetentionService`; the manual command without `--apply` only previews eligibility. Mailboxes and off-site backups are separate retention boundaries.

These declarations do not start an application scheduler by themselves. Actual periodic execution depends on the platform invoking Laravel's scheduler; verify it and its lock/cache prerequisites in the authorized target environment. Do not run these destructive maintenance commands against protected data as a Docs or test check. Confirm retention behavior independently for database messages, mail and backups before claiming the privacy policy is operational.

## Validation checks

The [source-based application-runtime analysis](../architecture/application-runtime-boundaries.md#release-marker-location-versus-public-url) distinguishes the SHA marker **inside the built image** from a publicly reachable `/app-release.json` URL: the Dockerfile currently writes `/app-release.json` outside Apache's public DocumentRoot and defines no corresponding Laravel route. HTTP delivery may be platform-owned and requires evidence from the actual ingress. Likewise, the [Matomo boot-guard flag difference](../architecture/application-runtime-boundaries.md#matomo-boot-validation-versus-current-feature-flags) remains a source observation, not an executed failure. Neither observation relaxes the following acceptance requirements.

For an exact deployed candidate:

1. Record the approved source identity, actual immutable image digest and the deployed release marker; verify that the expected 40-character Git SHA is returned by `/app-release.json` through the intended ingress. Do not equate image metadata with the HTTP response. A missing/mismatched marker requires a platform/application boundary investigation, not silent acceptance.
2. Confirm `/up` and inspect the database migration state. Apply only the required forward migrations through the separately authorized deployment procedure against the explicitly identified target database; verify the resulting state before activation.
3. Run `php artisan media:verify` and classify the reported per-asset failures. In current source the command walks the application MediaAsset catalog, checks recorded size, SHA-256 checksum and content MIME of originals/variants, and requires usable previews for available images/videos. It emits JSON with `ok`, `checked` and `failures`, returning a nonzero exit on failure. Missing logically deleted or stale files can be permitted by the integrity checker; a green result alone does not establish that every retained LIVE/History reference, selected rights artifact or uncatalogued physical file is accounted for. Verify those boundaries separately for recovery.
4. Reconcile frozen Legacy provenance when it is part of the gate, distinguishing approved artist changes from unexplained discrepancies. The [legacy tooling compatibility findings](../migration/invariants.md#validation-output) block relying on the existing `legacy:validate <manifest>` against the current migrated schema until Dev/Testing reconcile and qualify it in isolation. Do not run it as a blanket required command on protected artist data or substitute it for the #209 approved-target reconciliation.
5. Run the existing [release smoke script](../../scripts/release-smoke.sh). Its scope is migration-status command execution and successful HTTP responses for `/up` and `/`; it does not assert release-marker identity, that every migration is applied, media integrity or complete browser behavior.
6. Verify current tracking/reporting configuration independently, including the actual startup/response behavior where the current Matomo flags and legacy boot guard differ.
7. Perform required public/admin browser acceptance, and the actual runtime checks for storage admission, required maintenance, Contact delivery, Analytics and optional rights rollout applicable to the candidate.
8. When authentication/mail configuration changed, exercise administrator login, Account dialog, strict password policy/generator, optional multi-factor authentication (MFA) enable/challenge/disable and password-reset delivery in the target environment without logging secrets or reset URLs. The initial Production candidate additionally requires the full [#39](https://github.com/Wiiii90/moeller-lars/issues/39) authentication/runtime proof irrespective of whether the last code diff touched those files.

**Evidence boundary:** Source cross-check through `dev@f93688ced0ee8145f29c3e4a7819151883c875dd`; no deployed marker, health, migration, media, smoke or browser result was produced by this review. Continuous Integration (CI), migrations and health are distinct evidence; none alone is complete product acceptance.

## Restore verification

After platform restore orchestration attaches a consistent recoverable database/media point to an isolated target:

1. Keep the target out of public service and verify its identity and isolation.
2. Attach the exact compatible application release; inspect migration state before any separately approved forward migration.
3. Verify originals, canonical required thumbnails/video posters and retained/selected rights artifacts against their registry and checkpoint identity; run media verification and check LIVE/Working/history references separately.
4. Run the application smoke and relevant functional/runtime checks, including the approved editorial/data reconciliation when preparing the cutover target.
5. A missing mandatory preview or selected immutable artifact blocks activation until recovered from matching backup or an explicitly reviewed recovery procedure. No public-request regeneration or retired one-time thumbnail conversion service is an accepted fallback.

Preserve a recoverable pre-change state and the evidence of this isolated restoration before activating the target.

## Rollback

`server-platform` owns rollback and prior known-good artifacts.

- if data remains compatible, prior image may be reactivated;
- if schema/data changed incompatibly, rollback requires corresponding recoverable state.

The application never rewrites the legacy application or automatically reruns source import during startup/rollback.

## Production authorization

CI success, local preview success, image publication and Validation success do **not** authorize Production mutation.

Production deployment/cutover remains an explicit operator/project action under [MIGRATION-PLAN.md](../migration/plan.md).

## CI evidence and release qualification

Automated workflows are one technical evidence source, not permission to publish a release. A reported outcome must identify the exact run and revision and distinguish completed checks from pending or skipped checks. Direct `dev` development does not authorize agents to run, monitor or inspect GitHub Actions; the user may supply a run-specific failure report for a separately assigned diagnosis. Validation, release promotion and Production mutation remain distinct, explicitly authorized actions.
