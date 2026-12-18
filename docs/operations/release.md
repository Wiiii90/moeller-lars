# Application release contract

This document defines the `moeller-lars` application artifact/runtime contract. Production/Validation topology and operator runbooks are owned by [`Wiiii90/server-platform`](https://github.com/Wiiii90/server-platform).

## CI workflows

Canonical verification/release workflow:

```text
.github/workflows/release.yml
```

**Release PR verification exception (owner-approved, 2026-12-03):** `release.yml` automatically verifies pull requests targeting `main`; this is the required `verify` merge check. All ordinary pushes, including to `dev` and `main`, remain non-triggering. `runtime-image-smoke.yml` and `preview.yml` remain manual-only. Manual dispatches still require explicit user authorization and selection of the intended source. Opening or updating a promotion PR requires authorization for its automatic verification. Immutable release-image publication and `release/image` status remain restricted to manual dispatch on `main` and successful verification. The temporary diagnostic workflows remain removed. Verification uses isolated disposable test environments; no deployment is implied.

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

## Production staging

After verifying the qualified application image for the exact `main` revision, pin its immutable digest for both the application and migration services in the deployment repository. Use its existing **Stage production release** workflow on the reviewed platform revision with `action=stage`. Staging is not activation: verify the staged revision and keep production activation and migration under the approved operator procedure.

If the connected GitHub tools cannot dispatch the workflow, give the operator the existing workflow and exact selections. Do not substitute a manually copied release archive, an application or platform checkout on the production host, or changes made directly to its live stack.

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

For ordinary releases the source is accepted `dev`; for v0.4.1 it is the
separately approved, frozen `hotfix/v0.4.1` candidate based on released v0.4.0.
The following gates apply only after browser/product acceptance and explicit
promotion approval. For the hotfix, substitute the accepted maintenance head
where these steps refer to the Dev source, exclude branch-local preview locks
and coordination from the release export, and reconcile accepted changes back
into `dev` separately. Do not copy Validation data over established Production
as part of an ordinary patch upgrade.

1. Finish durable documentation, curated test/refactor integration and acceptance-issue/release-note reconciliation against the accepted Dev source. The historical v0.4 milestone closeout does not qualify a later candidate.
2. Build a reviewed **filtered release export on the current protected `main` base** with the accepted application, tests and permanent documentation; do not make worker-bearing Dev history a parent. The shared [branch integration boundary](../../.agents/README.md#branch-integration--prevent-temporary-files-from-escaping) governs exclusions. Preserve target-local policy rather than importing a foreign `AGENTS.md`.
3. Review the complete tree differences against the exact accepted Dev source, including every excluded branch-local path and intentional target-local difference. Run the existing guard in an authorized checkout: `php scripts/check-branch-transfer.php --base=<full-main-HEAD> --candidate=<full-export-SHA> --target=main`. Check the resulting tree and introduced history for worker/Org coordination data and other private material. The guard checks the introduced range, not all previously reachable history.
4. Put the checked export on the temporary promotion branch `chore/promote-<short-dev-sha>-to-main` and open its protected-main Pull Request (PR). Never use permanent `dev` itself as the PR head. Review required protection checks. Opening or updating the authorized promotion PR starts the required automatic `verify` check; merging does not trigger image publication.
5. Merge the reviewed promotion only after required gates pass. Verify the resulting main tree matches the reviewed export and permanent Dev still exists. Do not require worker-bearing Dev commits to become ancestors of main; preserve the accepted source SHA and actual export/main SHA as distinct provenance.
6. With separate explicit authorization, dispatch canonical `release.yml` on the intended main revision; confirm the run source and exact immutable image digest before using the artifact.
7. With separate explicit deployment authorization, update protected Validation from that final main release image, preserving editorial data. Verify release identity, health, migrations/media and remaining release-candidate checks.

The temporary promotion branch prevents automatic merged-PR head deletion from affecting permanent Dev. It must carry the filtered candidate rather than unrestricted Dev ancestry.

Do not rebuild the same release candidate from a different branch after promotion. A branch/SHA preview can be useful before `main`, but it is not the release-qualified artifact used for final candidate Validation.

## Fast protected Validation preview loop

When protected Validation is required:

1. work on the intended source branch and run risk-appropriate targeted checks;
2. push the exact branch/SHA;
2. run `scripts/validation-preview.ps1 <branch-or-sha>`;
3. the helper resolves exact SHA, dispatches/waits for `preview.yml`;
4. after success use the existing platform helper printed by that script;
5. perform browser acceptance against protected Validation.

The preview workflow is not release qualification. Once a candidate has been accepted and promoted to `main`, use the canonical verified `main` release image for release-candidate Validation instead of rebuilding it through `preview.yml`. Do not invent host commands/topology outside the existing platform contract.

Worker integration and branch deletion follow `AGENTS.md`. A protected Validation preview is a separate explicitly authorized operation.

## Verification gates

**Integrated source:** `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46` (2 December 2026); subsequent dependency-only correction `dev@12db94d9b706ec6f37a7e7df958a4a9b2b36441c` and paired framework/security integration `dev@470106201c25073858c3d3ae4862635296c0fa75`. [Org's R01/R08 assignment](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7346785711) and the [registry-connected dependency report](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7346403601) separate source integration, actual audit results and still-unqualified final source.

The [release workflow](../../.github/workflows/release.yml) has these blocking verification stages:

1. Set up PHP 8.3 and Node 22. Audit **both locked graphs**, including development/build dependencies, before installation: `composer audit --locked --no-interaction --format=json` and `npm audit --package-lock-only --include=dev --audit-level=info --json`. A failed or unavailable audit is not acceptance.
2. Install PHP dependencies with the project's hooks, install the exact frontend lock with `npm ci --ignore-scripts --no-audit`, build the canonical Docker `php-base-build` media/PHP base, then `npm run build`.
3. [Source verifier](../../tests/Support/qualification-source.mjs) records the exact SHA, lock hashes and published Filament asset hashes against prepared vendor bytes; [manifest verifier](../../scripts/check-vite-manifest.mjs) requires the eight current Vite entry keys (`resources/css/admin.css`, `resources/js/app.js`, `admin-viz.js`, `admin-password-tools.js`, `artist-rich-image.js`, `artist-rich-spacing.js`, `artist-rich-social-icon.js`, and `artist-rich-video.js` under `resources/js/`). It validates nonempty entry files, referenced chunks/assets inside the build root, and the generated Analytics world map; it records their hashes. The obsolete split CSS manifest entries are no longer required.
4. Use the existing `RunPublicationConcurrency.ps1` Linux isolated qualification runner for Unit, Integration (excluding the dedicated concurrency group), Feature and Migration separately. Each uses independently verified disposable PostgreSQL 17 and private runtime paths. Warnings, empty suites, skipped/risky/incomplete tests are blocking. The same runner's Analyse mode performs PHPStan. Pint and JavaScript tests follow.
5. On `main` only, build the coverage-only PCOV derivative of the canonical PHP/media base and measure PHP line coverage in its own verified cluster using the Linux Coverage suite (excludes dedicated concurrency). Only the coverage process receives a 2 GiB PHP memory limit. Generate the Clover report directly, without Pest's redundant serialized coverage report. Retain the redacted qualification log, JUnit and Clover report when present, including on failure. Report covered/coverable executable statements and percentage, without inventing a threshold.
6. Recompute the source and frontend evidence and compare byte-for-byte before accepting the verification job.

The release-image job requires successful verification and the `main` ref; it publishes the exact Git SHA image with provenance/SBOM, recording its immutable digest. The separate `release/image` status describes verification and image publication, not deployment. Ordinary pushes do not trigger workflows unless they update an open PR targeting `main`; that PR is automatically verified, including documentation-only changes. All blocking steps are fail-fast; later stages not reached are not passing results. The [Testing strategy](testing.md) and [suite contract](../../tests/README.md) own the full isolated campaign, actual discovery, dedicated concurrency, seven separately seeded browser projects, physical catalog and native Docs checks. None of these is replaced by ordinary release verification or main-only coverage.

**Dependency security and installation evidence (R01):** the [first registry-connected report](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7346403601) reduced npm from five affected package records to zero and Composer from 51 to 25 records. The [final native verification](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7348149938) at staging commit `c0303906fe409bcd5681be3616b8fe036a4823ec` resolved Filament 5.12.1, Livewire 4.4.9 and their necessary transitive dependencies, retaining Laravel 13.40.0. Both complete locked audits reported zero findings (including development packages); strict Composer validation, platform checks, clean installation with hooks, asset publication, repeated byte-identical guarded patches, frontend build and targeted JavaScript tests (8/8) passed. The intermediate missing-vendor test invocation was superseded by the successful post-install run. Org integrated the exact three patches, four regression paths and Composer lock at `dev@470106201c25073858c3d3ae4862635296c0fa75`; the complete tree matched the verified staging tree except the branch-local Org file. Dependency remediation and install evidence are complete for those exact bytes; the actual final candidate audit, Pest and browser interactions remain part of the approved isolated full qualification. Retain all guards and the canonical hooks; no advisory waivers, relaxed security policy or presumed runtime acceptance.

PHP changes retain the project's Pint pre-push rule. No new diagnostic workflow, per-fix CI or dependency execution is implied by this contract.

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
- migration failure blocks activation of that candidate;
- production Apache boot validates effective runtime configuration and refuses pending migrations using `migrate:status --pending=1`; the separate migration CLI container bypasses web-only schema/cache/Storage warmup after required environment validation.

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

Reporting is independent of browser collection. Keep
`MATOMO_TRACKING_ENABLED` off until the consent-aware release, privacy
disclosures and runtime behavior are accepted. When configured, the browser
tracker requires an explicit, revocable versioned visitor choice; there is
no consent-bypass flag. Use a distinct `MATOMO_EVENT_SITE_ID` for browser
interactions, separate from the human and technical log-import sites.
`MATOMO_REPORTING_ENABLED` can be used without browser tracking and requires
read-only reporting credentials for the configured sites. See the [analytics
contract](analytics.md) for configuration, collection and data boundaries.

[The runtime preflight](../../app/Console/Commands/CheckRuntimeConfiguration.php)
validates enabled configuration without contacting Matomo, exposing secret
values or treating boot as visitor consent. Disabled integrations do not
require configuration. Browser tracking, when requested, validates HTTPS
and a distinct event site; reporting-only runs do not require an event
site. The v0.4.1 release-image smoke checks invalid enabled configurations
and a healthy boot with both integrations disabled. Keep actual remote
reporting, consent behavior and target-runtime verification separate from
the local configuration check.

## Administrator provisioning

No legacy admin credential is migrated/seeded and public admin registration is not enabled.

```sh
php artisan admin:provision
```

Password input remains interactive/hidden and is not accepted as a command-line argument. Newly provisioned administrators can use the panel without MFA enrollment and may enable TOTP/recovery codes later from the Account dialog. Provisioning, account password changes and password reset share the canonical policy in [Admin authentication](../admin/authentication.md). Password recovery is email-based and sends a reset link, never an existing password.

## Workers and scheduling

**Source checked at `dev@f93688ced0ee8145f29c3e4a7819151883c875dd` (not a deployed-runtime check).** Contact delivery and administrator password-reset mail are synchronous; scheduled Blog visibility derives from persisted timestamps and does not require a separate publish job.

**Optional media-rights queue.** Rights preparation is disabled by default. When authorized and enabled, `PrepareMediaRightsImage` and `PrepareMediaRightsBatch` explicitly use the Laravel database connection and `media-rights` queue. Image preparation runs after successful ingest/commit or relevant rights changes; batch preparation is bounded to 20 image IDs per pass. The local Preview helper starts the existing dedicated worker using the same application image and its matching database/private media volume. Its configured retry interval is 240 seconds, beyond the image job's 180-second timeout (three attempts). Do not equate starting the worker with enabling preparation, enabling public delivery or confirming a prepared revision. The [rights contract](../public/rights-privacy.md#b-rights-metadata-across-storage-public-files-and-seo) owns artifact/Publication semantics. Before any authorized enabled rollout, verify platform worker supervision, isolation, compatible timeout/retry behavior, failed-job recovery and actual queue completion.

**Daily maintenance.** [Console declarations](../../routes/console.php) own the two cutoff-based maintenance commands. The server platform owns the single persistent daily trigger and serializes their execution:

- `media:uploads:prune` reclaims private upload sessions expired after 48 hours, not canonical media originals.
- `contact:purge --apply` deletes database Contact messages older than 180 days through `ContactMessageRetentionService`; the manual command without `--apply` only previews eligibility. Mailboxes and off-site backups are separate retention boundaries.

The platform service must invoke both commands directly and record successful completion only after both exit successfully. **Activate the compatible server-platform daily maintenance contract before deploying this application release.** It is compatible with the previous application image; an older platform that invokes `schedule:run` cannot dispatch these tasks after the application removes the duplicate registrations. For v0.4.1, the compatible platform change is `server-platform@33c7301b7e5b5ce7fa62c7b8ae762cc91881e498` or its reviewed successor. Its presence in a source branch is not deployment evidence. Coordinate rollback in the reverse order, subject to database compatibility. Verify the service journal, persistent calendar timer and success freshness in the authorized target environment. Do not run destructive maintenance commands against protected data as a Docs or test check. Confirm retention behavior independently for database messages, mail and backups before claiming the privacy policy is operational.

## Validation checks

The [runtime marker contract](../architecture/application-runtime-boundaries.md#release-marker-location-versus-public-url) now includes the exact Apache alias and no-store JSON response. Production boot and the independently approved release smoke test the application side; actual ingress, digest, isolated upgrade, media recovery, SMTP and editorial acceptance still require target evidence.

For an exact deployed candidate:

1. Record the approved source identity, actual immutable image digest and the deployed release marker; verify that the expected 40-character Git SHA is returned by `/app-release.json` through the intended ingress. Do not equate image metadata with the HTTP response. A missing/mismatched marker requires a platform/application boundary investigation, not silent acceptance.
2. Confirm `/up` and inspect the database migration state. Apply only the required forward migrations through the separately authorized deployment procedure against the explicitly identified target database; verify the resulting state before activation.
3. Run `php artisan media:verify` and classify the reported per-asset failures. In current source the command walks the application MediaAsset catalog, checks recorded size, SHA-256 checksum and content MIME of originals/variants, and requires usable previews for available images/videos. It emits JSON with `ok`, `checked` and `failures`, returning a nonzero exit on failure. Missing logically deleted or stale files can be permitted by the integrity checker; a green result alone does not establish that every retained LIVE/History reference, selected rights artifact or uncatalogued physical file is accounted for. Verify those boundaries separately for recovery.
4. Reconcile retained historical provenance and approved artist dispositions under [Migration Invariants](../migration/invariants.md). Retired legacy CV/profile import and validator entrypoints are not a current cutover gate; use the supported current-schema read-only evidence and independently frozen baseline, never a new import into curated data.
5. In the approved application runtime run [release smoke](../../scripts/release-smoke.sh) with the intended ingress base URL and independently approved full SHA: `sh scripts/release-smoke.sh <ingress-base-url> <approved-full-SHA>`. It requires the PHP actor, no pending migrations, valid enabled integration configuration and a configured/measurable Storage quota; compares HTTP 200 marker JSON to the SHA and checks HTTP 200 `/up` and `/`. This refreshes the capacity cache; it is not read-only backup/recovery verification, actual mail delivery, full media integrity or browser acceptance.
6. Verify current tracking approval, reporting configuration and independent readiness, including fail-closed boot for invalid enabled settings and non-blocking optional HTTP behavior. No configuration check alone proves remote analytics connectivity or privacy acceptance.
7. Perform required public/admin browser acceptance, and the actual runtime checks for storage admission, required maintenance, Contact delivery, Analytics and optional rights rollout applicable to the candidate.
8. When authentication/mail configuration changed, exercise administrator login, Account dialog, strict password policy/generator, optional multi-factor authentication (MFA) enable/challenge/disable and password-reset delivery in the target environment without logging secrets or reset URLs. The initial Production candidate additionally requires the full [#39](https://github.com/Wiiii90/moeller-lars/issues/39) authentication/runtime proof irrespective of whether the last code diff touched those files.

**Evidence boundary:** Source cross-check through `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46`; no deployed marker, health, migration, media, smoke or browser result was produced by this review. Continuous Integration (CI), migrations and health are distinct evidence; none alone is complete product acceptance.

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
