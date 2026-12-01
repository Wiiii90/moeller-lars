# PostgreSQL schema evolution, publication parity and migration history

**Source-only cross-check:** `dev@a4dbd85e0824` (1 December 2026), including [`PublicationSnapshot`](../../app/Domain/Publication/PublicationSnapshot.php), the historical Aug/Sept Publication migrations, [`PublicationVersionService`](../../app/Domain/Publication/PublicationVersionService.php), current Site Section/Artwork/Exhibition models, and the 1 December Artwork and Vernissage forward migrations. This is a **technical record of intended schema evolution**, not an executed `migrate:fresh`, `pg_catalog` inspection, deployment approval or proof that Production/Validation has applied these migrations.

The product's canonical owners are [Publication](publication.md), [Activity and Publication](../admin/activity-publication.md), [Structured Components](structured-components.md), [Exhibition Editorial](../content/exhibitions.md), [Media](../media.md) and the [Migration Invariants](../migration/invariants.md). The history here is deliberately not a replacement for their runtime/UX contracts.

## Authority: migration source is history; catalog is physical truth

| Evidence layer | Owner | Valid conclusion |
| --- | --- | --- |
| **Forward migrations** | `database/migrations/*.php` executed in exact filename order | What the application **intends to create/change**; a historical frozen list must not be retroactively rewritten to match a later model |
| **Actual PostgreSQL catalog** | `pg_catalog` of an **isolated fully migrated disposable DB**, with explicit schema parity checks | Current physical tables, views, FKs, indexes, constraints, triggers and installed migration status; not established by this Docs review |
| **Runtime Publication tracked set** | [`PublicationSnapshot::TABLES`](../../app/Domain/Publication/PublicationSnapshot.php) | **16 current Working/LIVE application tables**; never confuse their exact identity with all SQL tables or the original 16-table migration |
| **Eloquent API** | [Models and relations](eloquent-relations.md) | Current relations/casts and editorial assumptions, not proof of every JSON reference, SQL constraint or historical row compatibility |
| **History and compatibility** | [`PublicationVersionService`](../../app/Domain/Publication/PublicationVersionService.php) and historical migrations | Explicitly recognized source-era payload projections; no arbitrary schema adaptation or implicit restore eligibility |

No “15 current Publication tables” claim remains valid. The runtime set has 16 and its exact membership has changed since the original August 2026 16-table snapshot. The current [Publication architecture](publication.md#physical-and-logical-states) owns Working/LIVE semantics.

## Current 16-table Working/LIVE set

As recorded by `PublicationSnapshot::TABLES` at the reviewed source:

```text
artwork_categories    artworks           artwork_media       media_assets
media_variants         site_sections      custom_page_settings
custom_page_modules    journal_settings   journal_entry_media
gallery_hero_settings  exhibitions        exhibition_media
blog_posts             public_content_settings             redirects
```

The listed order belongs to snapshot hashing/capture. `PublicationSnapshot::RESTORE_TABLES` provides a **different, FK-compatible insertion order** for replacing Working or Committed rows. Current Commit deletes only changed/absent committed rows in reverse dependency order and inserts missing Working rows in forward order. **Restore, Reset and Revert rebuild Working** using their protected transaction path. Do not treat `TRUNCATE Working` and current row-difference `DELETE/INSERT Committed` as the same SQL strategy.

**Current versus historical names:** `gallery_hero_settings` is now a tracked application table; `custom_page_modules` remains in the tracked persistent set for compatibility even though the active Custom Page editor does not use a second module store. Retired standalone `home_presentation_settings` and `cv_entries` are **not** in the current tracked set. A preserved historical table row, migration class or PHP model name is not evidence that a deleted UI/store is once again active.

## Historical Publication migrations and the mutable-backfill dependency

**29 August 2026 — initial Publication:** [`2026_08_29_000001_add_staged_publication.php`](../../database/migrations/2026_08_29_000001_add_staged_publication.php) embeds its original **16-table `TRACKED_TABLES`** list locally, including `home_presentation_settings` and `cv_entries`. It creates the `committed` schema, copies the source-era Working table set, adds `publication_checkpoints`, checkpoint/Audit association and durable `publication_media_cleanups`. **Keep this list frozen**; historical migration semantics must not drift with current PHP code.

**15 September 2026 — restorable versions:** [`2026_09_15_000001_add_restorable_publication_versions.php`](../../database/migrations/2026_09_15_000001_add_restorable_publication_versions.php) creates source-era version rows/lineage, restores only the latest then-existing checkpoint as a restorable payload, and builds its schema/snapshot hash. **Source-level migration invariant violation still present:** its backfill loop and both `schemaHash()` and `snapshotHash()` call the *later mutable* `PublicationSnapshot::TABLES`. In a fresh migration run with current application code, that list has 16 members but **different members** from August's original 16. At 15 September `cv_entries` and the old Home table may still exist in the migration chronology, whereas newer tables may not yet exist or match their final shape. The mismatched membership affects both relation access and hash inputs. Preserve the source-era contract; do not silently substitute today's table list or alter checkpoint payloads on the Docs branch.

**Frozen-candidate execution outcome (1 December 2026):** Testing Worker 1 reported failure of the clean forward migration chain for `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283` at the September 15 migration: `committed.custom_page_modules` does not yet exist. This outcome is recorded in the [Data Model](../DATA-MODEL.md#database-documentation-and-evidence) and the Docs-1 handoff; Docs has inspected the corresponding source dependency but not the original execution log. This is a reported reproduced migration blocker, not just a hypothetical risk, and it prevents a fully migrated physical catalog of that candidate. Repair belongs to the authorized Dev owner, followed by isolated replay of the exact corrected revision and verification of source-era checkpoint membership and hashes. No repaired migration, installed final catalog, or historical restore has been verified.

**16 September 2026 — legacy CV retirement:** [`2026_09_16_235901_finalize_legacy_cv_retirement.php`](../../database/migrations/2026_09_16_235901_finalize_legacy_cv_retirement.php) migrates provable former CV content toward `custom_page_settings`, then drops `cv_entries` in both Working and Committed. It occurs **after** the September 15 historical version backfill. Modern reads must use the current structured page model; an old CV table is not a live editorial source.

**17 September 2026 — bounded shared payloads:** [`2026_09_17_000001_control_history_storage_growth.php`](../../database/migrations/2026_09_17_000001_control_history_storage_growth.php) introduces a manifest/content-addressed Publication payload representation. [`2026_09_17_000003_share_history_payload_store.php`](../../database/migrations/2026_09_17_000003_share_history_payload_store.php) shares `history_payloads` between Publication manifests and eligible Undo receipts. `publication_version_rows` evolves into a **SQL View** backed by the manifest/store with controlled mutability triggers; treat it as a projection, not an ordinary independent Eloquent table with automatic FK semantics.

```mermaid
flowchart LR
    W["Working public.* — current tracked set (16)"] -->|Explicit Commit| C["LIVE committed.* — current tracked set (16)"]
    C -->|Snapshot capture| P["publication_checkpoints"]
    P --> M["publication_version_row_manifests"]
    M --> S["history_payloads"]
    U["admin_action_receipts"] --> S
    M --> V["publication_version_rows — SQL view"]
    S --> V
```

This graph is a **logical relationship sketch**, not a claim that every arrow is a physical FK or that a historical checkpoint is restorable. `snapshot_available`, `schema_hash`, the canonical history hash, source-era payload projection and retained binary media remain separate eligibility checks. A Version entry can remain inspectable after its restore rows have been intentionally reclaimed.

**Source compatibility restrictions:** Current `PublicationVersionService` projects only *known* old Artwork/Exhibition date and structured Custom Page schema changes. An older checkpoint containing retired `home_presentation_settings` is not automatically restorable as a modern native Home/`gallery_hero_settings` Page: the current compatibility guard can reject it rather than inventing a lossy conversion. The old snapshot remains historical evidence.

## Source-era schema ownership: tables and editorial fields

| Historical introduction | Present interpretation and migration boundary |
| --- | --- |
| [`2026_08_15_000003_create_domain_tables.php`](../../database/migrations/2026_08_15_000003_create_domain_tables.php) | Core Artwork, Media, Exhibition, Blog, Redirect and Audit domain tables; source-era CHECKs and partial indexes are **not** proof the final installed DB retains the exact same values |
| [`2026_08_19_000002_create_site_sections.php`](../../database/migrations/2026_08_19_000002_create_site_sections.php) and [`2026_08_21_000013_add_configurable_site_pages.php`](../../database/migrations/2026_08_21_000013_add_configurable_site_pages.php) | Evolving Page hierarchy. The old `home`/`navigation_group`/`custom` storage names and former HomePresentation are historical; current native Page type and protected `is_home` identity belong to [SiteSection](../../app/Models/SiteSection.php) |
| [`2026_08_25_000001_create_journal_entry_media.php`](../../database/migrations/2026_08_25_000001_create_journal_entry_media.php) | Journal media uses an explicit Blog **or** Exhibition owner (exactly one), not a generic Eloquent polymorphic relation |
| [`2026_10_12_000001_make_public_navigation_follow_publication.php`](../../database/migrations/2026_10_12_000001_make_public_navigation_follow_publication.php) | Publication-aware public menu ordering, replacing earlier unique-position assumptions; actual current constraints still require `pg_catalog` |
| [`2026_10_13_000001_add_exhibition_postal_code.php`](../../database/migrations/2026_10_13_000001_add_exhibition_postal_code.php) | Structured Exhibition postcode in **both** Working and Committed |
| [`2026_10_13_000002_add_blog_gallery_presentation.php`](../../database/migrations/2026_10_13_000002_add_blog_gallery_presentation.php) | Blog Gallery presentation field; does **not** add a new Publication table |
| [`2026_10_15_180000_add_media_file_rights.php`](../../database/migrations/2026_10_15_180000_add_media_file_rights.php) | Four optional MediaAsset rights fields (`file_creator`, `file_rights_holder`, `rights_usage_terms`, `license_inquiry_url`) in Working and committed PostgreSQL; actual usage belongs to [Media Rights](../public/rights-privacy.md#b-rights-metadata-across-storage-public-files-and-seo) |
| [`2026_10_17_020000_create_media_rights_artifacts.php`](../../database/migrations/2026_10_17_020000_create_media_rights_artifacts.php) | Separate immutable rights artifact registry and revision selections; publication selection, optional preparation and actual delivery remain distinct opt-in gates, not a second media Asset or unconditional live bytes |
| [`2026_10_20_010000_separate_exhibition_organizer_and_vernissage.php`](../../database/migrations/2026_10_20_010000_separate_exhibition_organizer_and_vernissage.php) | Introduced independent `organizer` and *at that historical step* a `show_vernissage` flag. Only `legacy-public-vita` rows with proven old `organisation` provenance were reassigned. **The historical switch is no longer a current editorial visibility authority** |
| [`2026_10_21_030000_add_exhibition_field_visibility.php`](../../database/migrations/2026_10_21_030000_add_exhibition_field_visibility.php) | Seven public presentation flags on Exhibition fields, independent of stored address and Map; the current UI maps right-hand `Hide` checkboxes to inverse saved `show_*` flags |
| [`2026_10_20_160000_add_regional_format_preferences.php`](../../database/migrations/2026_10_20_160000_add_regional_format_preferences.php), [`2026_10_21_233000_add_public_number_format.php`](../../database/migrations/2026_10_21_233000_add_public_number_format.php) and [`2026_10_21_000001_add_admin_language.php`](../../database/migrations/2026_10_21_000001_add_admin_language.php) | Separate Admin language/region and public date/number preferences; regional presentation does not create second persisted date fields |
| [`2026_10_21_171200_add_journal_image_viewer_option.php`](../../database/migrations/2026_10_21_171200_add_journal_image_viewer_option.php) | Existing Journal viewer opt-in; actual media permissions remain canonical |

All rows describe source-owned migrations, **not** a successfully upgraded Validation/Production database. Later migrations may replace or retire source-era columns without deleting their migration history.

## Recent schema changes: canonical dates, Home, Layout and Artwork Description

**Native Home, not a second standalone store:** The current [`SiteSection`](../../app/Models/SiteSection.php) uses immutable `is_home` as the protected root Page identity, fixed route `/`, published state, no parent and independent `show_in_navigation` / `public_site_gate` choices. Depending on its type, it uses existing Gallery, Journal or Custom Page editors. Retired `home_presentation_settings`, the legacy Skip Home redirect settings and Under Construction template are historical migration/restore concepts, not current UI or an active data source. `gallery_hero_settings` and structured Custom Page Layout `areas` belong to the modern canonical model. Empty Space is a **normal JSON component** with validated `height`/`unit`, **not** a newly added SQL table or parallel Spacer store.

**Artwork work date:** The current model stores canonical partial source fields `year`, `month` and `day`, not the previously competing `work_year`/`work_date`/`date_precision` fields. Historical checkpoint data is projected only by the explicit compatibility path during restore, not by reinstalling an old UI precision model.

**Exhibition chronology and opening time:** Start/End are each a validated `YYYY`, `YYYY-MM` or exact `YYYY-MM-DD` string. There is one optional `vernissage_at` value, not separate time/date fields. [`2026_12_01_010000_allow_time_only_exhibition_vernissage.php`](../../database/migrations/2026_12_01_010000_allow_time_only_exhibition_vernissage.php) acquires the Publication advisory lock and **ACCESS EXCLUSIVE** table locks for this **migration only**, then changes `public.exhibitions.vernissage_at` and `committed.exhibitions.vernissage_at` from datetime to **text**. Its CHECK accepts NULL, a civil wall-clock time `HH:mm` or a timestamp-shaped string. Existing timestamp values are carried forward as JSON-formatted text; no date is invented for time-only values. The intentionally nonreversible `down()` throws instead of pretending a date-free time can become a timestamp. This migration-time exclusive lock is **not** evidence that the current routine Commit once again TRUNCATEs LIVE.

**Artwork narrative visibility:** [`2026_12_01_000040_add_artwork_description_visibility.php`](../../database/migrations/2026_12_01_000040_add_artwork_description_visibility.php) adds `description_enabled boolean NOT NULL DEFAULT true` in both PostgreSQL schemas. The default retains prior public text visibility; disabled presentation retains the original author-authored Rich Text while hiding the public narrative and derived meta description. Artwork Edit uses the shared Description PanelControl, not a new text column or editor. The migration is forward-only because erasing an artist's later visibility choices on rollback would be destructive.

**Exhibition detail snapshots:** Current selected Venue and Organizer directory records provide values for one editorial Exhibition snapshot. Venue address wins as a **whole**, with Organizer address used only when Venue has no address; Website separately favors Venue then Organizer. The persisted seven public `show_*` flags remain independent of directory records. Do not infer SQL foreign keys to the directory from a searchable name selection. [Exhibition Editorial](../content/exhibitions.md) owns the actual Create/Edit/Stage and publication semantics.

## Protected Validation content and isolated replay rules

Earlier legacy `v0.3/v0.4/v0.5` databases are **import provenance and repeatable fixtures**, not automatic substitutes for the artist-curated, reviewed Validation Working/LIVE content. A future Production cutover requires an **explicit freeze and independently approved restore plan**, preserving the artist's intentional editorial differences, canonical original media, Public/Committed relationships, recoverable History and versioned release identity. Do not overwrite that curated data with a fresh legacy import or treat local test copies as artist approval.

The [Migration Plan](../migration/plan.md#6-protected-validation-and-editorial-authority), [Migration Invariants](../migration/invariants.md#fresh-import-versus-protected-canonical-data) and [Server Boundary](../operations/server-boundary.md) own release safety. This Docs Worker has not used, reset, tested or migrated the protected Validation or Production database.

## Unverified source-to-runtime gates

1. **Historical self-containment repair and replay:** the frozen clean-chain failure is reported above. After authorized correction, execute the 29 August→15 September→16 September sequence in a disposable PostgreSQL; verify source-era table membership, exact backfilled rows and original hash inputs, then complete every subsequent migration. A green final catalog alone is insufficient if the backfill lost or rewrote historical content.
2. **Final catalog/parity:** run an explicitly isolated migrated DB and inspect `pg_catalog`, indexes/FKs, Check constraints, triggers, `publication_version_rows` View, the shared `history_payloads`, and public-versus-committed schema parity for all **16 current** tracked tables. No `migrate:fresh`, `db:wipe` or test seed on Validation/Production.
3. **Forward 1 December migration and History:** test both working/committed columns, existing full timestamps, time-only Vernissage `HH:mm`, 12/24-hour display, restore/hash compatibility, Artwork Description default true and hidden-text Public behavior. A PHP model test without executed PostgreSQL DDL is insufficient.
4. **Known historical restoration:** restore only source-era checkpoints that pass `schema_hash`/payload validation. Old HomePresentation data can remain inspectable yet intentionally un-restorable; avoid implicit data loss or inventing a parallel Home store.
5. **Committed reader and concurrency:** verify actual HTTP GET/HEAD scope, schema-aware router bindings and separate Preview access, concurrent Commit/Restore/Revert with advisory locks, shared Media Rights revisions and publication/cleanup rollback boundaries.
6. **Deployment and release:** only after explicit user-approved freeze/cutover may the operator validate configured secrets, disk ownership, media hashes, mail, SEO, CSP/TDM, browser and recovery. No database or generated catalog run was executed by this Docs session.

## Physical schema and ER qualification

**Preparation baseline:** `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283`. Reviewed current Publication table/restore lists, the existing catalog exporter, selected original DDL and History migrations, the Exhibition/CustomPageModule models and version/cleanup services. No installed PostgreSQL catalog, representative data or physical storage statistic was accessed. The following is the pre-cutover verification method, not an installed-schema result.

### Reproducible catalog evidence

Use the existing [PostgreSQL exporter](../../scripts/export-architecture-postgres.php) on the **same positively identified disposable, fully migrated PostgreSQL 17 database** used for the authorized frozen-candidate Testing qualification. Do not start a parallel test database or run migrations from Docs. Record the full frozen application SHA, exact PostgreSQL version, source migration filenames and applied status, isolation attestation, export timestamp and resulting artifact hashes. Keep credentials, DSN values, host paths and row contents out of Git. Require a quiescent schema during export; a read-only transaction does not itself guarantee a single repeatable-read catalog snapshot or prove the target is disposable.

The existing exporter accepts `--summary`, `--write` and `--check`, with explicit `ARCH_DOC_DB_DISPOSABLE=1` opt-in and separate `ARCH_DOC_DB_DSN`, `ARCH_DOC_DB_USER` and `ARCH_DOC_DB_PASSWORD` environment configuration. The opt-in is a guard, not independently verified isolation. `--summary` reports section counts; `--write` writes `docs/architecture/generated/postgresql-catalog.json` and `postgresql-fk-graph.mmd`; `--check` compares generated bytes against a new read. No such output is claimed or linked until it exists and is reviewed.

**Frozen-source handoff:** Testing Worker 1 records the owner-declared freeze at `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283`. The existing Testing Schema runner (source reviewed at `testing@28f8412f1d45d26ec23f957f0e385ed81306a7d7`, `tests/Support/RunPublicationConcurrency.ps1`) executes the forward migrations, migration status and exporter `--summary` inside a verified disposable cluster, then removes the cluster and runtime directory in `finally`. Its Linux mode mounts the application checkout read-only, whereas exporter `--write` targets the checkout's generated documentation directory. **A completed summary-only run cannot be reused for a later full catalog export.** Before the separately authorized execution, coordinate a supported full metadata capture in the same runner lifecycle (before teardown), with a reviewed writable evidence destination outside the tracked application tree and explicit preservation of sanitized metadata only. Testing owns any runner change; do not make the application checkout writable, preserve credentials/runtime files, prolong cluster lifetime implicitly or access another database to work around the handoff. No new runner, export path or execution is approved by this document. The reported frozen clean-chain failure presently blocks a final catalog/ER result; coordinate capture on the explicitly corrected candidate, not on the partial schema.

The exporter selects ordinary/partitioned tables and views/materialized views in `public` and `committed`, column definitions from `information_schema`, constraint/index definitions, ordinary view definitions and non-internal triggers. It does **not** export the migration ledger, server version, role/privilege coverage, full type modifiers, sequences, internal constraint-trigger state, index validity/use statistics or materialized-view definitions. The generated flowchart is a directed FK inventory, not cardinality analysis. Supplement missing metadata with bounded read-only catalog observations in the authorized qualification.

### Audit checklist

| Check | Required evidence and decision |
| --- | --- |
| Migration identity and relation inventory | Compare exact source migration list with applied migration status, including failed/absent steps; identify schema-qualified tables, views, partitions and relevant sequences. Classify framework/runtime, editorial, compatibility and history objects. |
| Columns and defaults | Verify installed names, ordinal positions, full types (length/precision, domains and collation where relevant), nullability, defaults, identity/generated expressions and sequence ownership. Inspect missing or surprising columns rather than guessing from fillable declarations. |
| Primary, foreign and unique keys | Use actual ordered constraint column sets and referenced columns, FK match and update/delete actions, uniqueness (including NULL treatment), deferred/validated state and constraint-supporting indexes. Check real insertion/deletion and orphan cases separately with Testing. |
| CHECKs and other integrity rules | Compare installed CHECK expressions and validation state with canonical product rules; identify exclusion constraints and conditional uniqueness if present. A CHECK may allow NULL; do not infer NOT NULL from its existence. |
| Index quality | Compare access method, ordered keys/expressions, collation/operator classes, uniqueness, predicates, included columns and valid/ready state. Trace constraint dependencies and representative query paths before identifying removal candidates. |
| Views and triggers | Inspect actual view definitions, dependencies, applicable write triggers, enabled state and underlying functions. In particular verify the version-row View, manifests, shared payload immutability and cleanup boundaries. |
| Working/LIVE structural parity | Compare the **16 exact tracked tables**, including column types/order/defaults/nullability and applicable keys/checks/indexes; normalize schema-qualified names and account for intentionally different sequence/default/write boundaries. Check FK targets and required isolation. Do not require all objects in both schemas to be identical; runtime and independent rights/history infrastructure have different roles. |
| Non-SQL references and actual data integrity | Review JSON component/area/Page/media IDs, Gallery Hero configuration, Rich Text tokens, History payload references, rights selections and domain-only eligibility separately. With authorized representative data, verify orphan/duplicate checks and approved Working/LIVE/history/reference preservation. |

The runtime `PublicationVersionService::schemaHash()` hashes selected **Working column metadata**, not the complete catalog, keys, index/trigger definitions or Committed parity. It cannot replace this audit. A clean migration on synthetic data also cannot establish upgrade compatibility or approved artist-data recovery; see the [migration plan](../migration/plan.md#6-protected-validation-and-editorial-authority).

### Physical ER presentation

The final reader-facing ER model belongs to the existing schema/model documentation, not a second manual. Retain the machine-readable catalog and its FK graph as supporting evidence only if useful. Organize the readable diagram into coherent domain views, derived from the same verified catalog:

| Domain view | Starting scope (source-derived, not installed inventory) |
| --- | --- |
| Site composition and editorial ownership | `site_sections`, `artwork_categories`, `custom_page_settings`, `journal_settings`, `gallery_hero_settings`, retained `custom_page_modules`, `blog_posts`, `exhibitions` |
| Artwork, reusable media and rights | `artworks`, `artwork_media`, `media_assets`, `media_variants`, `journal_entry_media`, retained `exhibition_media`, rights artifact registry/selections |
| Publication, audit and recovery | Working/LIVE pairs, checkpoints, audit associations, manifests, shared history payloads, Undo receipts, cleanup and user attribution; show the version-row View as a View, not a second base table |
| Runtime and supporting records | Authentication, Contact, notifications, catalog directories, jobs/cache/telemetry and remaining installed objects, grouped separately from the editorial ER view |

Use schema-qualified entity names, PK/FK/unique attributes and crow's-foot endpoint cardinalities/optionality **only where installed constraints support them**. For a mandatory non-null FK a child references exactly one parent; a nullable FK generally permits no parent. Composite FK nullability and MATCH rules require explicit examination. The parent-to-child minimum is normally zero unless another verified rule requires a child; the maximum is one only when the referencing column tuple is constrained unique over the applicable rows. Partial uniqueness is conditional, not universal. Eloquent `hasOne` alone does not establish one-to-one SQL cardinality. A join table's many-to-many meaning follows its verified keys and role/position constraints; do not hide those constraints behind a direct edge. Label domain-only or JSON relationships as logical and show them separately from physical FK edges. Diagram source SHA, catalog identity and verification state must match the installed schema being described.

At preparation time the historical Eloquent diagram remains source-declaration evidence and **no current physical ER cardinalities have been certified**. The final diagram must follow the actual export and supplemental catalog review after the freeze rather than inventing physical relationships now.

### Retained compatibility objects and index candidates

Source classification is a review queue, not permission to remove any object:

| Object | Confirmed source role / risk | Before removal consideration |
| --- | --- | --- |
| `exhibition_media` | Historical media uses were copied into `journal_entry_media` by the August 25 migration; legacy references were explicitly retained. Both remain in the current snapshot and restore sets. Current Exhibition media usages resolve through the Journal owner. | Inspect installed FKs, residual rows and every direct or retained checkpoint consumer; prove migration and restore compatibility, not just absence from the active UI. |
| `custom_page_modules` | Still Publication-tracked. The retained model declares Blog/Exhibition and Hero/Journal relationships and historical `module_id` resolution, while active composition uses Page references. | Account for actual module rows, nullable references and historical JSON/restore paths; classify before any forward conversion. |
| Exhibition `map_shape` | Historical compatibility field; absent from the current Exhibition fillable list, and the current map presentation service derives coordinates/URLs without reading it. | Verify actual column/default/constraints in both schemas and retained checkpoint payload shape; no column-drop recommendation based on UI absence. |
| `cv_entries` and retired Home settings | Known source-era stores, not current tracked tables. Legacy tooling still refers to obsolete CV structures; see [Migration Invariants](../migration/invariants.md#validation-output). | Confirm absence/presence on actual migrated schema and reconcile obsolete tooling; do not revive duplicate stores. |
| `history_payloads_fingerprint_index` / `history_payloads_fingerprint_unique` | Historical September 17 migrations create a nonunique fingerprint index, rename it and create a unique fingerprint index on the shared payload table. This is a concrete **potential overlapping-index candidate**, not proof both survive the final chain. The unique fingerprint index supports the content-addressed store and conflict handling. | Verify current installed definitions, constraint dependencies, valid/ready state and representative access plans. Never remove the uniqueness guarantee; do not propose removal of the nonunique index until equivalence and absence of distinct consumers are established. |
| Other old/unused indexes | Names, overlapping prefixes and zero scans alone do not prove redundancy; a freshly migrated database has no representative workload statistics. | Compare definitions and constraints, review real consumers and a suitably representative authorized observation window; any removal is an explicit reviewed forward change. |

The number of historical migrations is not a measure of table/index bloat. On an explicitly authorized representative isolated copy, read-only `pg_stat_user_tables` and `pg_stat_user_indexes` can establish estimates/counters (including live/dead tuples, maintenance/reset context and index scans); relation-size functions can report table/index/TOAST footprint. Interpret those alongside data volume, workload and statistics freshness. They are not direct measurements of page-level bloat. Do not install extensions, vacuum, reindex or run destructive measurements as part of this Docs task. If representative statistics are not available, record physical fragmentation/bloat as **unknown**.

### Qualification handoff

Testing owns actual fresh and incremental migration execution, relational/integrity/restore tests and exact failure reproduction. Docs owns the catalog review, evidence interpretation and physical ER presentation; the final documentation coordinator reviews the unified model and performs the separately authorized selective transfer. Record each check as source-reviewed, generated, executed/pass, executed/fail, skipped or blocked with its actual SHA and evidence. No protected Validation, Production, persistent Preview, CI or deployment is included in this preparation.
