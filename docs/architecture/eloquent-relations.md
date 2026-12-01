# Eloquent relationships: current declarations versus historical generated catalog

**Current source cross-check:** `dev@1a4395e7d460c94b46fa727ed1a7e81aec3d592e` (1 December 2026), read-only, of the Model classes named below. This is a **selected, source-verified relationship map**, not an exhaustive fresh model count, executed SQL-schema introspection, Eloquent hydration test or proof of application-visible records. For the logical entity/ownership contract start at the [Data Model](../DATA-MODEL.md#database-documentation-and-evidence). The actual PostgreSQL catalog, foreign keys, CHECKs, indexes and publication schema symmetry require [Schema Evolution](schema-evolution.md) and a separately authorized disposable database inspection. The physical ER model for the frozen cutover candidate is a different evidence product: the existing [PostgreSQL exporter](../../scripts/export-architecture-postgres.php) emits the catalog and a directed FK graph, whose arrows alone do not claim cardinality. A verified physical relationship view must derive optionality, uniqueness and composite-key semantics from actual constraints and columns, and distinguish non-FK application references. Do not repurpose this October source-method graph as that model.

**Dated generator provenance:** [`generated/eloquent-relationships.json`](generated/eloquent-relationships.json) and [`generated/eloquent-relationships.mmd`](generated/eloquent-relationships.mmd) were last generated from **`docs@8c9bd0a0f0fca46b1aa5637049372726d6970c4c` on 19 October 2026** using PHP 8.3.33: **26 model paths, 48 typed relation edges**. The previously executed five tokenizer self-test fixtures, `--write` and `--check` checked source lines **at that checkout only**. Some classes and active application roles have changed since then. These figures are intentionally **historical**; neither generated file has been regenerated in this Docs pass or relabeled as a current all-model inventory.

## Explicit current Site Section, Artwork and Media relations

These are **Eloquent declaration** statements: the concrete method type and its target Model, not independently tested SQL constraints.

| Current Model | Source-confirmed Eloquent relationships | Domain distinction |
| --- | --- | --- |
| [`SiteSection`](../../app/Models/SiteSection.php) | `parent(): belongsTo(self)`, `children(): hasMany(self)`, `artworkCategory(): belongsTo(ArtworkCategory)`, `customPageSetting(): hasOne(CustomPageSetting)`, `journalSetting(): hasOne(JournalSetting)` | One canonical Page/hierarchy, including protected Home `is_home`. A component's Layout area is **not** another Page parent |
| [`ArtworkCategory`](../../app/Models/ArtworkCategory.php) | `siteSection(): hasOne(SiteSection)`; `artworks(): hasMany(Artwork)` | Native Gallery Page; Gallery Hero configuration has its own Model rather than a second Artwork table |
| [`Artwork`](../../app/Models/Artwork.php) | `category(): belongsTo(ArtworkCategory)`; `artworkMedia(): hasMany(ArtworkMedia)`; `mediaAssets(): belongsToMany(MediaAsset)` through `artwork_media` | Actual primary/secondary media usage and published readiness need explicit domain checks; a pivot alone is not public eligibility |
| [`ArtworkMedia`](../../app/Models/ArtworkMedia.php) | `artwork(): belongsTo(Artwork)`; `mediaAsset(): belongsTo(MediaAsset)` | Ordered use with primary/edit options, not ownership of archived original bytes |
| [`MediaAsset`](../../app/Models/MediaAsset.php) | `variants(): hasMany(MediaVariant)`; `siteIdentitySettings(): hasMany(PublicContentSetting)` via favicon; `journalEntryMedia(): hasMany(JournalEntryMedia)`; `artworks(): belongsToMany(Artwork)` through `artwork_media`; **`cvEntries(): hasMany(CvEntry)` (legacy only)** | No current `cv_entries` table; the retained PHP relation is a **historical compatibility edge**, not an active Storage usage/cleanup permission |
| [`MediaVariant`](../../app/Models/MediaVariant.php) | `mediaAsset(): belongsTo(MediaAsset)` | Canonical available image thumbnail or video poster has separate size/file integrity; the FK does not prove a valid file |
| [`BlogPost`](../../app/Models/BlogPost.php) | `siteSection(): belongsTo(SiteSection)`; `mediaUsages(): hasMany(JournalEntryMedia)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Embedded older module relation retained for stored history, not a second current Journal editor |
| [`Exhibition`](../../app/Models/Exhibition.php) | `siteSection(): belongsTo(SiteSection)`; `mediaUsages(): hasMany(JournalEntryMedia)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Current Venue/Organizer directory and Vernissage/Hide fields are independent editorial snapshots, not Eloquent directory FKs |
| [`JournalEntryMedia`](../../app/Models/JournalEntryMedia.php) | `blogPost(): belongsTo(BlogPost)`; `exhibition(): belongsTo(Exhibition)`; `mediaAsset(): belongsTo(MediaAsset)` | The same row belongs to exactly **one** Blog or Exhibition context through domain/SQL eligibility; this is not a polymorphic Model |
| [`JournalSetting`](../../app/Models/JournalSetting.php) | `siteSection(): belongsTo(SiteSection)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Native Journal Page uses Site Section; legacy modules are compatibility |
| [`CustomPageSetting`](../../app/Models/CustomPageSetting.php) | `siteSection(): belongsTo(SiteSection)`; **`modules(): hasMany(CustomPageModule)`** | Active components are a validated **ordered JSON Layout document**, not Eloquent child records |
| [`GalleryHeroSetting`](../../app/Models/GalleryHeroSetting.php) | `siteSection(): belongsTo(SiteSection)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Active Hero is a real Gallery/Hero Page setting, while the module relation is retained for legacy compatibility |
| [`CustomPageModule`](../../app/Models/CustomPageModule.php) | `customPageSetting(): belongsTo(CustomPageSetting)`, `artworkCategory(): belongsTo(ArtworkCategory)`, `posts(): hasMany(BlogPost)`, `exhibitions(): hasMany(Exhibition)`, `heroSetting(): hasOne(GalleryHeroSetting)`, `journalSetting(): hasOne(JournalSetting)` | **Tracked by Publication** for retained history; not the active Custom Page's component/Page linking API. Current embedded Gallery/Hero/Journal component identity uses validated `page_id` to a real child Site Section |

An important asymmetry: a `GalleryHeroSetting::siteSection()` declaration exists, but the reviewed `SiteSection` class does not declare a matching `galleryHeroSetting()` Eloquent method. Do not invent a reciprocal method in a generated graph; consumers may use service queries rather than a reverse Eloquent relation.

```mermaid
flowchart LR
    Page["SiteSection — current native Page"] -->|parent / children| Page
    Page -->|artworkCategory| Gallery["ArtworkCategory"]
    Page -->|customPageSetting| Custom["CustomPageSetting"]
    Page -->|journalSetting| Journal["JournalSetting"]
    Hero["GalleryHeroSetting"] -->|siteSection| Page
    Artwork["Artwork"] -->|category| Gallery
    Artwork -->|artworkMedia| Usage["ArtworkMedia"]
    Usage -->|mediaAsset| Asset["MediaAsset"]
    Asset -->|variants| Variant["MediaVariant"]
    Blog["BlogPost"] -->|siteSection| Page
    Exhibition["Exhibition"] -->|siteSection| Page
    Blog -->|mediaUsages| JournalUsage["JournalEntryMedia"]
    Exhibition -->|mediaUsages| JournalUsage
    JournalUsage -->|mediaAsset| Asset
```

This is an **illustrative subset of explicit current Model methods**, not a physical ERD or a total graph of the live database. For component-owned child Pages, Layout area IDs, Media Right selections or Rich Text media tokens, use [Structured Components](structured-components.md) and [Media reference/cleanup](media-reference-and-cleanup.md). No generated duplicate child hierarchy is permitted.

## Deprecated Model names and retained source-era edges

- **`HomePresentationSetting`**: the historical October relationship JSON includes its `siteSection` and `skipTargetSection` methods, but **the class is absent on current `dev`**. Home is a protected root `SiteSection` at `/` with native Gallery/Journal/Custom Page template. Do not recreate a HomePresenter or consider this Eloquent relation an active foreign key.
- **`CvEntry`**: a small legacy Model still exists with `imageMediaAsset(): belongsTo(MediaAsset)`, and `MediaAsset::cvEntries()` still exists in PHP. Its `cv_entries` SQL table was **retired from Working and Committed** by the 16 September 2026 forward migration. This means a valid reflection/extractor result may still list the *PHP* edge, but current feature code must not query it as an active Data/Media source.
- **`CustomPageModule`**: unlike the removed Home class, this Model **and its relations remain** and `custom_page_modules` is a current tracked table. The active editor's `COMPONENT_TYPES` and `page_id` relationships nevertheless use the native structured `CustomPageSetting` + real child Site Section paths. Keeping the historical table does not authorize parallel module editor/store creation.
- **`MediaRightsArtifact`**: current Model exists but declares **no explicit Eloquent Relation-returning method** in the inspected source. Version selection, immutable file artifacts and cleanup use domain/SQL checks, not an imaginary Model association generated from a column name.
- **`PublicationVersionRow`/`history_payloads`**: SQL history manifests, content-addressed shared payloads and the `publication_version_rows` database View are **not** automatically included by a Model-only Eloquent extractor. Their physical/procedural representation is covered in [Schema Evolution](schema-evolution.md#historical-publication-migrations-and-the-mutable-backfill-dependency).

## Admin, Activity, Undo and Commit: selected current Eloquent edges

| Current Model | Explicit relationship methods |
| --- | --- |
| [`User`](../../app/Models/User.php) | `auditEvents(): hasMany(AuditEvent)` via `admin_user_id` |
| [`AuditEvent`](../../app/Models/AuditEvent.php) | `adminUser(): belongsTo(User)`; `activityOrderingEvent(): hasOne(AdminActivityOrderingEvent)`; `publicationCheckpointEvent(): hasOne(PublicationCheckpointEvent)` |
| [`AdminActionReceipt`](../../app/Models/AdminActionReceipt.php) | `auditEvent(): belongsTo(AuditEvent)`; `adminUser(): belongsTo(User)` |
| [`AdminActivityOrderingEvent`](../../app/Models/AdminActivityOrderingEvent.php) | `auditEvent(): belongsTo(AuditEvent)`; `projection(): belongsTo(AdminActivityOrderingProjection)` |
| [`AdminNotification`](../../app/Models/AdminNotification.php) | `user(): belongsTo(User)`; `auditEvent(): belongsTo(AuditEvent)`; `publicationCheckpoint(): belongsTo(PublicationCheckpoint)` |
| [`PublicationCheckpoint`](../../app/Models/PublicationCheckpoint.php) | `adminUser(): belongsTo(User)`; `auditEventLinks(): hasMany(PublicationCheckpointEvent)`; `parent(): belongsTo(self)`; `source(): belongsTo(self)` |
| [`PublicationCheckpointEvent`](../../app/Models/PublicationCheckpointEvent.php) | `checkpoint(): belongsTo(PublicationCheckpoint)`; `auditEvent(): belongsTo(AuditEvent)` |
| [`AdminActivityOrderingProjection`](../../app/Models/AdminActivityOrderingProjection.php), [`ContactMessage`](../../app/Models/ContactMessage.php), [`DailyMetric`](../../app/Models/DailyMetric.php), [`ArtworkMaterialPreset`](../../app/Models/ArtworkMaterialPreset.php), [`Redirect`](../../app/Models/Redirect.php) | No explicit parameterless Eloquent relationship method of the currently inspected target family |

```mermaid
flowchart LR
    User -->|auditEvents| Audit["AuditEvent"]
    Receipt["AdminActionReceipt"] -->|auditEvent| Audit
    Notification["AdminNotification"] -->|auditEvent| Audit
    Ordering["AdminActivityOrderingEvent"] -->|auditEvent| Audit
    Ordering -->|projection| Projection["AdminActivityOrderingProjection"]
    CheckpointAudit["PublicationCheckpointEvent"] -->|auditEvent| Audit
    CheckpointAudit -->|checkpoint| Commit["PublicationCheckpoint"]
    Commit -->|parent / source| Commit
    Commit -->|adminUser| User
    Notification -->|publicationCheckpoint| Commit
```

A `PublicationCheckpoint::parent()` or `source()` self-relation is **lineage metadata**, not the physical act of restoring Working or committing LIVE. Likewise an `AuditEvent` or `AdminNotification` Model relationship does not guarantee every event is Undo-eligible, still has a retained receipt, or has produced a visible toast. [Activity Undo](activity-undo-lifecycle.md) and [Publication](publication.md) remain the behavior owners.

## Generator scope, verification and no-renaming rule

The historical [`generate-architecture-eloquent.php`](../../scripts/generate-architecture-eloquent.php) uses token inspection for public parameterless methods with typed Eloquent relation results, including multiline declarations and `self::class`. It cannot infer dynamic Model targets, arbitrary SQL joins, JSON component references, transformed relation methods with unsupported syntax, service-mediated authorization or row-level data. Older separate [`generate-architecture-relations.php`](../../scripts/generate-architecture-relations.php) emitted a broader structure graph but was likewise source-bound.

The **26/48** historical JSON, Mermaid and PHP line references remain unchanged for provenance. A current comprehensive count demands a separately authorized **frozen-source** generator run with `--write`/`--check` and targeted native/php reflection tests. Since this Docs worker has not executed those, this current source-selected relationship table must **not** be mislabeled as a newly generated exhaustive catalog or a verified SQL ERD.

Even if a future generator detects the retained `MediaAsset::cvEntries()` method or a historical `CustomPageModule` table, the correct downstream action is to **classify** that edge, not to revive the retired SQL table or duplicate a current editor. Conversely, a model with no declared Eloquent relationship can still be connected through explicit Domain services, SQL constraints, audited ownership or content-addressed manifests.
