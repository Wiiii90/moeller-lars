# Migration and cutover plan

The v0.3 and v0.4 milestone closeouts are historical acceptance evidence, not proof of a release-qualified artifact or Production deployment. The owner accepted the historical v0.4 foundation on 19 November 2026 and subsequently chose a new official v0.4 release boundary on a current, fully integrated Dev candidate. The earlier Testing handoff must not be presented as qualification of that later source. v0.5 ends with exact Production-candidate GO/NO-GO and reproducible target data; editorial approval, actual traffic cutover and stabilization are separate later gates. The [release contract](../operations/release.md) owns promotion, workflow dispatch and artifact qualification.

Production/Validation placement, backups, deployment and rollback are owned by [`Wiiii90/server-platform`](https://github.com/Wiiii90/server-platform).

## 1. Source boundary

Original legacy provenance inputs (not the final artist-edited composition) are **read-only evidence**:

- legacy Artwork/category tables and ordering;
- reviewed Vita/CV source + portrait;
- legacy public media required by the artist-site target;
- legacy route/presentation evidence used for comparison.

The legacy `/workshop` application/database remains outside the artist-site content target. Never commit source DB dumps, Production media, credentials or secret-bearing configuration.

## 2. Canonical target

Normalization:

- legacy artwork categories → **Gallery** persistence + Gallery Site Nodes;
- legacy Home → the protected **Home Page** (`is_home`) using the current typed SiteSection model;
- application-owned Blog editorial model → **Journal / Blog**; this is target-schema evolution, not a legacy-source mapping;
- legacy Exhibitions → **Journal / Exhibitions**;
- legacy CV/Vita placement/content → **Custom Page/CV composition** + retained provenance;
- legacy Contact content/placement → reusable **Contact component**;
- original media → canonical `MediaAsset` originals with checksum/provenance.

Historical persistence names are not restored as runtime compatibility aliases.

After the initial Legacy import, the **artist-curated, protected Validation database and matching canonical original media** form the intended future v0.5 Production *content candidate* once explicitly approved and frozen. A repeat Legacy import is not the required final content source; compatible historical rehearsal remains useful provenance evidence. The existing [legacy commands have current-schema compatibility blockers](invariants.md#validation-output); do not assume a clean current-schema replay is runnable until those are reconciled. See [cutover issue #209](https://github.com/Wiiii90/moeller-lars/issues/209).

## 3. Vita/CV/Exhibitions source accounting

Reviewed Vita source contains 31 normalized rows:

- 2 Biography/CV rows;
- 29 Exhibition rows;
- total accounting 31/31;
- portrait/profile provenance explicit;
- Exhibition content not duplicated in CV after normalization.

Existing protected canonical data is transformed through forward migrations/reconciliation. Do not rerun source import into non-empty canonical data to apply later domain/schema changes. The 31-row Legacy inventory is **source accounting**: artist-approved changes to Biography/Exhibition content on Validation may change final counts or presentation, but every source row and reviewed difference remains traceable.

## 4. Forward canonicalization after initial import

Current protected-state evolution includes deliberate forward migrations beyond the original import.

### Journal Rich Text media canonicalization

The historical Journal inline-role/token migration converted legacy embedded-image usage to source-era Markdown `media:<id>` references. It is forward-only and rejects unresolved/ambiguous/orphaned legacy evidence rather than silently dropping it. Current visual Rich Text stores image identity as numeric HTML `data-id`; retained Markdown remains readable. Both represent the same MediaAsset identity through `RichTextMediaReference`.

After canonicalization:

- Blog body and Exhibition description use central Rich Text media references;
- structured Journal media roles are Cover/Gallery only;
- legacy inline role/token runtime is gone.

### Exhibition postal address cutover

A forward migration adds optional `exhibitions.postal_code` to both tracked
`public` and `committed` schemas. Local source records are deliberately not
rewritten as part of this schema migration: use the explicit read-only
`exhibitions:normalize-addresses` preview, then `--apply` for unambiguous
legacy strings only. Old publication checkpoints keep their original schema
fingerprints and cannot be considered restorable without an explicitly
reviewed compatible schema migration; do not falsify historical hashes or
silently reset local audit/publication histories.

### Exhibition presentation/restore canonicalization

A later forward migration establishes the explicit Exhibition presentation contract:

- `gallery_enabled`;
- `map_enabled`;
- the historical `map_shape` (`wide`/`square`) column, now ignored by runtime/editorial code and retained only for Publication snapshot schema compatibility until a coordinated future schema cutover;
- deterministic handling of historical archived rows missing `archived_from_state`;
- conservative normalization of address values where `location_text` only duplicated structured city/country information.

Historical archived rows with missing previous state infer:

- `published_at` present → previous state `published`;
- otherwise → `draft`.

Runtime restore still validates current publication readiness and safely falls back to Draft when a historical record cannot currently satisfy Published readiness.

### Publication migration stabilization

The August bootstrap and the repaired September restorable-version migration now freeze their original tracked membership locally. The original and current sets each contain 16 different members in part; the original runtime-dependent backfill caused the frozen clean migration failure and is corrected at `dev@430bcd9746a253ce75b577a668c4508b81aed6f8`. The [schema evolution trace](../architecture/schema-evolution.md#historical-publication-migrations-and-the-mutable-backfill-dependency) owns the exact failure/evidence boundary and the [migration invariants](invariants.md#historical-migration-self-containment) own the self-containment rule. Positive isolated Testing replay and targeted restore evidence exist; the full provenance-bound physical catalog, actual integrated-candidate qualification and representative artist-data rehearsal remain separate. Later changes to tracked schema/state are expressed by later forward migrations.

`blog_settings` was not legacy-site evidence. It was an application-owned table from the original dedicated Blog settings model. Its canonical Blog/Journal values were already normalized into `site_sections` / `journal_settings`, it was removed from runtime/Publication authority, and its obsolete `RESTRICT` foreign key was detached before a forward migration retired the table. Historical migrations still mention it only to reconstruct that schema evolution.

Likewise, canonical Exhibition Cover/Gallery usage lives in `journal_entry_media`. The older `exhibition_media` table has no runtime model or writer and is retained only while the current Publication snapshot schema still needs that historical table shape. Its eventual physical drop is a Publication-schema cutover, not a normal runtime cleanup.

The detailed rules are in [Migration invariants](invariants.md).

## 5. Journal template retention

The active Journal template is presentation/editorial state, not a destructive data conversion.

Switching Blog ↔ Exhibitions:

- retains BlogPost rows;
- retains Exhibition rows;
- does not convert entries between models;
- does not delete inactive-template content;
- reactivates retained content when switched back.

Media reference/deletion accounting therefore includes both retained entry worlds for a Journal SiteSection even while only one template is public/active.

## 6. Protected Validation and editorial authority

Protected Validation PostgreSQL and canonical `MediaAsset` originals are durable **authoritative pre-release editorial work** following the original import. The artist can intentionally edit Gallery ordering, content, pages, media assignments, navigation, identity and settings there. Ordinary `dev`/Validation deployments must preserve this content and evolve its schema through **forward migrations**, not reset the database from old Legacy.

Validation remains strictly separate from Production writable infrastructure: PostgreSQL, original media, secrets, authenticated/non-public ingress and mail/analytics runtime. The **local development/test database** is not a cutover source. Read-only Matomo Reporting on Validation is a separate operational choice while browser tracking remains disabled.

Legacy snapshots still establish provenance; later Legacy changes must be compared as reviewed deltas, not silently applied over deliberate artist changes. A compatible isolated Legacy replay stays useful for migration rehearsal but is **not** mandatory for Production's final editorial presentation.

**v0.5 data gate:** freeze the precise artist-approved Validation database and matching original-media corpus as one consistent, recoverable candidate. Reconstruct a **new isolated Production database and media set**, never repurpose the running Validation database. A reviewed content-versus-runtime transfer/sanitization matrix must exclude or transform environment-specific secrets, sessions, tokens, mail settings and test-only material while preserving intended Working/LIVE, Publication history, references, asset identity/checksums and required recovery evidence. Validate the complete resulting snapshot and rollback before any traffic cutover. The application-side obligation is described here; platform restore/backup mechanics belong to [server-platform](https://github.com/Wiiii90/server-platform). Neither schema compatibility nor curator approval is a claim of performed PostgreSQL recovery.

### Required transfer-matrix review

[#209](https://github.com/Wiiii90/moeller-lars/issues/209) requires an explicitly reviewed matrix before deriving Production, not a generic database dump or blanket table exclusion list. The following application-side categories are the minimum review scope, **not approved deletion/transformation commands**. Resolve each row for the exact frozen candidate, record its disposition, deterministic transformation (if any), reference and restore impact, and verification evidence:

| State | Required disposition and verification |
| --- | --- |
| Editorial Working/LIVE rows and media identity | Preserve approved content, IDs/references, navigation/order and both publication states. Verify logical equality except for documented, approved transformations. |
| Canonical originals, required previews and selected/retained rights revisions | Capture matching file inventory, hashes and registry/checkpoint relationships; verify recovery and no unresolved missing references. Do not copy incomplete upload staging as editorial assets. |
| Publication checkpoints, version payloads, lineage, Activity and Undo | Review retained history, restoration eligibility, references and privacy before any exclusion. Do not rewrite hashes, silently sever lineage or drop all history merely to obtain a clean target. |
| User identities and authentication state | Re-provision intended Production administrator access through the supported contract; do not carry over reusable Validation credentials, multi-factor authentication secrets/recovery codes, sessions or reset/remember tokens by default. Review historical actor identity and referential impact separately from access credentials. Preserve durable actor IDs where needed; never delete users by assuming nullable audit/checkpoint FKs make deletion safe. |
| Artist-maintained editor directories and personal settings | Material, Organizer and Venue directories are outside Publication tracking but may contain curated editorial work. Review these separately from transient metrics/queues and from saved Exhibition/Artwork strings. Keep or transform account preferences only according to the approved disposition. See the [supporting database dictionary](../architecture/schema-evolution.md#source-derived-data-dictionary-history-admin-and-runtime). |
| General and environment-dependent delivery/analytics configuration | Preserve approved public identity, legal content and settings. Classify private delivery recipients and environment-dependent configuration explicitly; verify their Working/LIVE and historical-payload impact before transforming. Inject actual runtime credentials through the platform. |
| Contact messages and other Validation-only transient data | Classify intended retained data versus test-only records under the reviewed privacy/retention policy; separately review queues, staging manifests, sessions and caches rather than migrating in-flight runtime work. |

**Source-confirmed sanitation hazards (`dev@a4c3d7742177f2aa24fd35300f864eda392b7855`):** `PublicationSnapshot::TABLES` includes `public_content_settings`; its General record contains the private `contact_recipient_email` as well as approved public fields. Sanitizing only the current Working row can therefore leave different Committed/history values; existing version payloads are subject to historical integrity rules. The initial Publication checkpoint migration gives `admin_user_id` a nullable foreign key with null-on-delete, while `PublicationVersionService` incorporates actor ID into its checkpoint hash at creation. Deleting/re-keying users can alter retained attribution and the inputs represented by recorded identity. Further source inspection at the frozen `dev@ddb3f691` establishes a concrete additional hazard: the original audit actor FK uses SET NULL, while [the immutable audit trigger](../../database/migrations/2026_08_16_000002_enforce_audit_event_immutability.php) rejects every UPDATE or DELETE on audit rows. Referential SET NULL is itself an UPDATE, so deleting an actor with retained audit events is expected to fail with the active trigger; actual installed behavior is not executed here. Do not disable immutability or re-key audit records as a workaround. These are reasons to review the exact credential-versus-identity and configuration transformations with Dev/Testing, not to manufacture replacement history hashes or infer a safe deletion procedure. No actual sanitation or restoration was performed.

For the actual rehearsal, use the exact approved freeze and matching database/media backup. Compare all 16 tracked tables in **each** schema with deterministic ID-ordered counts and row/hash evidence, retaining domain timestamps and distinguishing approved Working drafts from LIVE; do not force Working/LIVE equality by deleting artist changes. `PublicationVersionService::verifyCheckpointReadOnly()` validates original checkpoint eligibility/hash and projected Working differences, but its explicit Committed comparison is limited to `artworks` for current LIVE. Independently compare all 16 Committed tables and retained checkpoint/rights roots. Classify supported restorable versus inspect-only checkpoints with reasons; the recognized historical projection tests are not a universal restore guarantee. Independently inventory and verify the full retained Working/LIVE/history/rights file-reference union (not only the current Working `media:verify` result); compare expected SHA-256, size and identities, and rehearse actual staging/restore/rollback on the authorized disposable copy. The [Testing-3 cutover handoff](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7334051725) confirms these obligations and the absence of an accessible full source-pinned catalog. No data capture, migration or protected operation is authorized by this checklist.

Record the original Legacy snapshot and later reviewed deltas separately from the approved Validation freeze. A frozen evidence record identifies the exact application SHA and migration/schema identity, immutable image digest when qualified, capture time, source/target counts, file hashes and reviewed exceptions. Demonstrate at least one isolated snapshot-to-clean-target, verification and restore/rollback rehearsal before final candidate approval. Changes after the freeze require reviewed deltas or a new freeze; do not correct Production by untracked manual row edits.



## 7. Application acceptance and candidate promotion

The historical v0.4 acceptance and [milestone communication](https://github.com/Wiiii90/moeller-lars/issues/214) must be reconciled to the exact final integrated Dev source and actual qualification evidence. The original application-source freeze precedes qualification; the owner later selects the exact final integrated candidate after reviewed Testing, Docs and applicable Refactor transfers. These are distinct identities and evidence gates. A healthy preview, closed issue, prior test run or older milestone does not qualify a later source.

The approved two-pass Validation sequence separates the preparatory Dev preview from the final release artifact. Preserve the protected editorial dataset in both. The final official v0.4 candidate follows the [accepted candidate promotion contract](../operations/release.md#accepted-candidate-promotion-to-main), including the outstanding history-sanitization gate and filtered release export, followed by separately authorized manual release verification on `main` and final Validation of that exact image. Do not equate the accepted Dev source SHA with the independently constructed release commit SHA; establish reviewed release-tree equivalence and record both.

The v0.5 candidate gate ([#39](https://github.com/Wiiii90/moeller-lars/issues/39)) follows that v0.4 release boundary and aggregates the exact v0.5 application identity, runtime/security checks, recovery proof and verified [#209](https://github.com/Wiiii90/moeller-lars/issues/209) dataset. A GO does not authorize Production traffic or replace the separate editorial decision.

Detailed admin UI expectations are in [Admin UI contract](../admin/ui.md).

## 8. Release-candidate validation

For the exact accepted candidate, complete repository verification and immutable image qualification, then update protected Validation only under its separate authorization and data-preservation contract. Follow the [canonical release validation checks](../operations/release.md#validation-checks) for deployed identity, migration state, media/provenance, smoke, authentication and runtime/browser evidence. Classify blockers before [#39](https://github.com/Wiiii90/moeller-lars/issues/39) consideration; a green validator or Continuous Integration (CI) run is not editorial approval.

## 9. Representative browser acceptance

### Public

- Home, Galleries, Artwork detail/viewer;
- Custom Pages including CV/Contact composition;
- Blog/Exhibitions Journals;
- responsive navigation and representative migrated content;
- media delivery/variants and viewer interaction.

### Admin

- Dashboard;
- Pages typed tree/navigation;
- protected Home Page identity and native typed editorial controls;
- Gallery/Artwork contact sheet/editing/ordering/dialog flows;
- Journal Blog/Exhibitions including template switch, restore, ordering, Exhibition Gallery/Map/editor flow;
- Custom/CV/Contact hierarchy and bulk/ordering flows;
- Storage search/upload/preview/reference/capacity/reclaim behavior;
- General settings persistence;
- Analytics degraded/real data behavior;
- Activity and shared dialog behavior.

## 10. Pre-cutover gate

Before Production traffic changes, obtain the exact-candidate application GO ([#39](https://github.com/Wiiii90/moeller-lars/issues/39)) and subsequent editorial approval ([#40](https://github.com/Wiiii90/moeller-lars/issues/40)) for the same application/image/data identity. These are separate from the platform's explicit authorization and readiness for traffic cutover.

Required evidence includes:

- final SHA/image/digest recorded;
- canonical application verification and browser/editorial acceptance complete for approved scope;
- migration/media reconciliation green;
- fresh recoverable Production backup exists;
- restore/rollback procedure proven/current;
- intended Production DB/media state reconstructed and verified from the **frozen, approved Validation content plus matching originals**, after controlled environment sanitation;
- monitoring/health checks green;
- required mail/Matomo/DNS/TLS dependencies ready;
- no unresolved high-severity blocker.

Cutover is explicit platform/operator action and never triggered merely by merging application code.

## 11. Cutover

At application-contract level, [#41](https://github.com/Wiiii90/moeller-lars/issues/41) verifies the approved candidate while the platform owns the actual traffic switch and rollback:

1. Preserve the pre-change recoverable state.
2. Attach the **independently restored and verified** Production database/media derived from the approved Validation snapshot to the intended isolated, non-serving target.
3. Attach the exact approved immutable image; inspect the target's migration state and apply only required forward migrations under the authorized platform gate. Never migrate an unrelated database and then replace it with an unverified dataset.
4. Verify release identity, health, resulting database/media state and the application smoke/functional checks under the [release contract](../operations/release.md#validation-checks).
5. Switch/confirm public traffic only after the separate application and platform approvals and checks succeed.
6. Retain rollback capability through stabilization.

The application never mutates/reimports the legacy application automatically.

## 12. Post-cutover and retirement

After cutover, [#42](https://github.com/Wiiii90/moeller-lars/issues/42) owns application stabilization evidence before legacy retirement:

- monitor public/admin/contact/analytics health;
- verify backups include new authoritative PostgreSQL/media state;
- resolve Production findings through normal releases;
- retire legacy runtime/data only after explicit retirement acceptance and recovery requirements are satisfied.

After explicit legacy retirement, true migration-only legacy evidence may be archived/removed in a dedicated cleanup once its recovery/reconciliation purpose has ended. Superseded application-owned schema such as the former `blog_settings` table is retired independently through normal forward migrations and is not gated on legacy-site retirement.

## Forward migration qualification

The [schema evolution trace](../architecture/schema-evolution.md) describes the source-era migrations and current tracked-table membership; the [migration invariants](invariants.md) define protected editorial data and historical replay boundaries. At the exact candidate freeze, inspect all intervening forward migrations, including optional rights artifacts and Gallery/Appearance changes, against a disposable restored copy of the authoritative dataset, Working/Committed schema parity and retained Publication history. Source review is not evidence that a migration has run on Validation. Do not use protected Validation as a migration trial or reset it from Legacy.
