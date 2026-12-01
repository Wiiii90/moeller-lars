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

**15 September 2026 — restorable versions:** [`2026_09_15_000001_add_restorable_publication_versions.php`](../../database/migrations/2026_09_15_000001_add_restorable_publication_versions.php) creates source-era version rows/lineage, restores only the latest then-existing checkpoint as a restorable payload, and builds its schema/snapshot hash. **Source-level migration invariant violation still present:** its backfill loop and both `schemaHash()` and `snapshotHash()` call the *later mutable* `PublicationSnapshot::TABLES`. In a fresh migration run with current application code, that list has 16 members but **different members** from August's original 16. At 15 September `cv_entries` and the old Home table may still exist in the migration chronology, whereas newer tables may not yet exist or match their final shape. A mismatch can affect a fresh backfill or schema/hash calculation; the static dependency alone does **not** prove which exact SQL exception or restore mismatch a real `migrate:fresh` will produce. Do not silently substitute today's 16 list into that historical backfill or “repair” it on the Docs branch.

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

1. **Historical self-containment negative:** execute the 29 August→15 September→16 September version/retirement sequence under a disposable fully isolated PostgreSQL with current application code. Assert which source-era tables exist at each backfill step and whether the mutable `PublicationSnapshot::TABLES` dependency fails a query or produces incomplete/wrong hash/history. Any correction belongs to an explicitly authorized forward migration/replay plan on `dev`, **not** a silent change to immutable historical checksums here.
2. **Final catalog/parity:** run an explicitly isolated migrated DB and inspect `pg_catalog`, indexes/FKs, Check constraints, triggers, `publication_version_rows` View, the shared `history_payloads`, and public-versus-committed schema parity for all **16 current** tracked tables. No `migrate:fresh`, `db:wipe` or test seed on Validation/Production.
3. **Forward 1 December migration and History:** test both working/committed columns, existing full timestamps, time-only Vernissage `HH:mm`, 12/24-hour display, restore/hash compatibility, Artwork Description default true and hidden-text Public behavior. A PHP model test without executed PostgreSQL DDL is insufficient.
4. **Known historical restoration:** restore only source-era checkpoints that pass `schema_hash`/payload validation. Old HomePresentation data can remain inspectable yet intentionally un-restorable; avoid implicit data loss or inventing a parallel Home store.
5. **Committed reader and concurrency:** verify actual HTTP GET/HEAD scope, schema-aware router bindings and separate Preview access, concurrent Commit/Restore/Revert with advisory locks, shared Media Rights revisions and publication/cleanup rollback boundaries.
6. **Deployment and release:** only after explicit user-approved freeze/cutover may the operator validate configured secrets, disk ownership, media hashes, mail, SEO, CSP/TDM, browser and recovery. No database or generated catalog run was executed by this Docs session.

For a reproducible future read-only schema inventory, [`export-architecture-postgres.php`](../../scripts/export-architecture-postgres.php) requires a separately approved **disposable, fully migrated** PostgreSQL target; a file's presence is not evidence of such an export.
