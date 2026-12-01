# Docs Worker 3 — active

**Slot:** `docs-3`, lease **7** on the [Docs roster](../roster.md).

## Assignment

Support Docs Workers 1 and 2 through non-duplicative, bounded source-verified documentation reconciliation. Own the migration invariants and adjacent cutover plan; do not edit the data model or schema-evolution trace owned by Docs Worker 1, or navigation contracts owned by Docs Worker 2.

## Current state

- Reconciled `docs/migration/invariants.md` and `docs/migration/plan.md` against `dev@280b3e4bee1a42f1f2075f4106b8b71293e38070`: protected Home identity within four runtime types, Standard Gallery collection requirement, component-owned editor Page identity, Home Journal route, retained Markdown and current visual HTML references to one MediaAsset identity. Historical inline migration semantics preserved.
- Compared original August 29 Publication bootstrap and September 15 restorable version backfill with current `PublicationSnapshot`: both original and current lists contain 16 members, but the original contains CV/Home presentation and current contains Custom Page modules/Gallery Hero settings. Mutable backfill dependency remains source-confirmed; initial checkpoint is created by bootstrap. Corrected stale 15-table claim and broken schema-evolution section link; no observed PostgreSQL failure or repair asserted.
- Reviewed directly affected local links to existing Rich Text, data model, Public site and schema-evolution owners. No native link checker, migration execution, browser acceptance, Continuous Integration or branch transfer performed.

- Reconciled `docs/migration/plan.md` and `docs/operations/release.md` through `dev@76121aae352280c6d28fb7f58d9f022fd56b122b`, Org's recorded milestone decision, Issues #39/#40/#41/#42/#209/#214 and the actual manual workflow sources/transfer guard. Historical v0.4 closeout versus final integrated official release, v0.5 candidate GO versus subsequent editorial and platform cutover gates, two-pass Validation, filtered release export on current Main rather than foreign worker-bearing ancestry, explicit manual qualification/deployment and separate history sanitation are now consistent. No transfer or workflow invoked.

- Reconciled the upload/capacity slice in `docs/media.md` and its operational consumer `docs/operations/release.md` through `dev@f93688ced0ee8145f29c3e4a7819151883c875dd`: removed stale fixed per-type byte ceilings, differentiated 16 MiB resumable chunks and the separate Livewire 512 MiB temporary-file limit, documented authoritative quota/free-space admission, checksum-verified resume, serial client queue, canonical ingest and consumer-linkage failure boundary. Updated the release runtime worker contract for optional database media-rights jobs and the two scheduled maintenance commands (48-hour expired staging and 180-day database Contact retention). Source-only: no upload, scheduler, queue, migration or browser run. Narrow Media changes are outside Docs-1's current chronology/controls assignment.

- Reconciled release validation/restore and direct consumers `docs/operations/server-boundary.md` and `docs/migration/plan.md` against current `dev@f93688ced0ee8145f29c3e4a7819151883c875dd` boot, Apache, routes, smoke script, MediaIntegrityService and console commands. Exact HTTP marker versus embedded identity, legacy Matomo boot flag mismatch, bounded media verification, no mandatory-preview request regeneration and restored-target-before-migration sequencing are explicit. Canonical verification lives in Release; plan links rather than repeats. No actual marker, restore, media check, migration, or health run.

- **Open Dev/Testing handoff (source `dev@a4c3d7742177f2aa24fd35300f864eda392b7855`):** CV retirement drops both cv_entries tables, yet LegacyMigrationValidator, LegacyProfileTargetResolver and LegacyPublicCvImporter still depend on that table; importer also updates retired vita/exhibitions types. SiteSectionMigrationValidator references missing UNIQUE_TYPES and assumes every Gallery has a category and Gallery-only parent. Manifest Hero membership and exact counts are source-era comparisons, not current artist approval. Exact source evidence and the qualification boundary live in `docs/migration/invariants.md#validation-output`. No command executed or observed failure asserted; do not restore obsolete stores merely for validation.

- Reconciled historical Legacy inventory/public evidence through the same Dev baseline, preserving original source observations and 2/29 accounting while correcting fixed Home/Vita/Contact/SEO assumptions and recovery-critical media wording. Removed unnecessary private workstation-path reference.

- Reviewed #209 and current Publication snapshot/hash/actor and General/authentication sources. Added required transfer-matrix review to the existing plan: credentials versus historical user identity, General private recipient versus public content, Working/LIVE/history implications, matching originals/previews/rights, transient records, deterministic disposition and isolated rehearsal evidence. General is tracked and checkpoint creation incorporates actor ID; no data transformations approved or executed.

## Next

Bounded migration/Legacy/release reconciliation is complete as source documentation at the recorded baselines. Open legacy compatibility and historical backfill findings need Dev/Testing ownership if the current commands/replay are required; do not change app source or another worker's record. Recheck changes at exact integrated freeze; native qualification, transfer and deployment remain separate user-authorized gates. Coordinate further non-overlapping Docs tasks if needed.
