# Eloquent relationship declarations

**Current source inventory:** `dev@430bcd9746a253ce75b577a668c4508b81aed6f8` (2 December 2026). The non-truncated Git tree and all 30 PHP model files under `app/Models` were inspected for direct, explicitly typed Eloquent relationship declarations. The reviewed declarations comprise 58 methods in 22 classes; eight model classes declare none. These are authored source observations, not the output of the native extractor, framework-inherited/dynamic method inventory, SQL-schema introspection, Eloquent hydration test or proof of application-visible records. For the logical entity/ownership contract start at the [Data Model](../DATA-MODEL.md#database-documentation-and-evidence). The actual PostgreSQL catalog, foreign keys, CHECKs, indexes and publication schema symmetry require [Schema Evolution](schema-evolution.md) and a separately authorized disposable database inspection. The physical ER model for the integrated source is a different evidence product: the existing [PostgreSQL exporter](../../scripts/export-architecture-postgres.php) emits the catalog and a directed FK graph, whose arrows alone do not claim cardinality. A verified physical relationship view must derive optionality, uniqueness and composite-key semantics from actual constraints and columns, and distinguish non-FK application references. Do not repurpose an Eloquent method graph as the installed SQL model.

**Current machine-readable inventory:** [JSON](generated/eloquent-relationships.json) and [aggregate Mermaid graph](generated/eloquent-relationships.mmd) now represent the exact integrated `dev@430bcd9746a253ce75b577a668c4508b81aed6f8` source. All 30 model paths were verified against the complete Git tree. The 11 changed Models were re-inspected after the Testing integration; all 58 direct method edges remain unchanged, and changed source-line anchors were refreshed. Unchanged model blobs retain the earlier reviewed declarations. The output follows the existing generator's field order, sort order and Mermaid layout. This is a source-based reconstruction, not an executed native PHP tokenizer or renderer check; use the existing generator on the coherent authorized checkout for final byte verification. The October 19 original (26 paths, 48 edges) and its then-executed tokenizer self-tests remain historical evidence at [the old JSON revision](https://github.com/Wiiii90/moeller-lars/blob/5e2e8ac3da2438f00b998674f2e21817582623ab/docs/architecture/generated/eloquent-relationships.json).

## Editorial model declarations

These are **Eloquent declaration** statements: the concrete method type and its target Model, not independently tested SQL constraints.

| Current Model | Source-confirmed Eloquent relationships | Domain distinction |
| --- | --- | --- |
| [`SiteSection`](../../app/Models/SiteSection.php) | `parent(): belongsTo(self)`, `children(): hasMany(self)`, `artworkCategory(): belongsTo(ArtworkCategory)`, `customPageSetting(): hasOne(CustomPageSetting)`, `journalSetting(): hasOne(JournalSetting)` | One canonical Page/hierarchy, including protected Home `is_home`. A component's Layout area is **not** another Page parent |
| [`ArtworkCategory`](../../app/Models/ArtworkCategory.php) | `siteSection(): hasOne(SiteSection)`; `artworks(): hasMany(Artwork)` | Native Gallery Page; Gallery Hero configuration has its own Model rather than a second Artwork table |
| [`Artwork`](../../app/Models/Artwork.php) | `category(): belongsTo(ArtworkCategory)`; `artworkMedia(): hasMany(ArtworkMedia)`; `mediaAssets(): belongsToMany(MediaAsset)` through `artwork_media` | Actual primary/secondary media usage and published readiness need explicit domain checks; a pivot alone is not public eligibility |
| [`ArtworkMedia`](../../app/Models/ArtworkMedia.php) | `artwork(): belongsTo(Artwork)`; `mediaAsset(): belongsTo(MediaAsset)` | Ordered use with primary/edit options, not ownership of archived original bytes |
| [`MediaAsset`](../../app/Models/MediaAsset.php) | `variants(): hasMany(MediaVariant)`; `siteIdentitySettings(): hasMany(PublicContentSetting)` via favicon; `journalEntryMedia(): hasMany(JournalEntryMedia)`; `artworks(): belongsToMany(Artwork)` through `artwork_media`; **`cvEntries(): hasMany(CvEntry)` (legacy only)** | No current `cv_entries` table; the retained PHP relation is a **historical compatibility edge**, not an active Storage usage/cleanup permission |
| [`MediaVariant`](../../app/Models/MediaVariant.php) | `mediaAsset(): belongsTo(MediaAsset)` | Canonical available image thumbnail or video poster has separate size/file integrity; the relation does not prove a valid file |
| [`PublicContentSetting`](../../app/Models/PublicContentSetting.php) | `faviconMediaAsset(): belongsTo(MediaAsset)` | General owns the optional favicon reference, not a second media store |
| [`BlogPost`](../../app/Models/BlogPost.php) | `siteSection(): belongsTo(SiteSection)`; `mediaUsages(): hasMany(JournalEntryMedia)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Embedded older module relation retained for stored history, not a second current Journal editor |
| [`Exhibition`](../../app/Models/Exhibition.php) | `siteSection(): belongsTo(SiteSection)`; `mediaUsages(): hasMany(JournalEntryMedia)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Current Venue/Organizer directory and Vernissage/Hide fields are independent editorial snapshots, not Eloquent directory FKs |
| [`JournalEntryMedia`](../../app/Models/JournalEntryMedia.php) | `blogPost(): belongsTo(BlogPost)`; `exhibition(): belongsTo(Exhibition)`; `mediaAsset(): belongsTo(MediaAsset)` | The same row belongs to exactly **one** Blog or Exhibition context through domain/SQL eligibility; this is not a polymorphic Model |
| [`JournalSetting`](../../app/Models/JournalSetting.php) | `siteSection(): belongsTo(SiteSection)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Native Journal Page uses Site Section; legacy modules are compatibility |
| [`CustomPageSetting`](../../app/Models/CustomPageSetting.php) | `siteSection(): belongsTo(SiteSection)`; **`modules(): hasMany(CustomPageModule)`** | Active components are a validated **ordered JSON Layout document**, not Eloquent child records |
| [`GalleryHeroSetting`](../../app/Models/GalleryHeroSetting.php) | `siteSection(): belongsTo(SiteSection)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Active Hero is a real Gallery/Hero Page setting, while the module relation is retained for legacy compatibility |
| [`CustomPageModule`](../../app/Models/CustomPageModule.php) | `customPageSetting(): belongsTo(CustomPageSetting)`, `artworkCategory(): belongsTo(ArtworkCategory)`, `posts(): hasMany(BlogPost)`, `exhibitions(): hasMany(Exhibition)`, `heroSetting(): hasOne(GalleryHeroSetting)`, `journalSetting(): hasOne(JournalSetting)` | **Tracked by Publication** for retained history; not the active Custom Page's component/Page linking API. Current embedded Gallery/Hero/Journal component identity uses validated `page_id` to a real child Site Section |
| [`CvEntry`](../../app/Models/CvEntry.php) | `imageMediaAsset(): belongsTo(MediaAsset)` | Retained declaration referring to the retired CV store; not a current active persistence relationship |

An important asymmetry: a `GalleryHeroSetting::siteSection()` declaration exists, but the reviewed `SiteSection` class does not declare a matching `galleryHeroSetting()` Eloquent method. Do not invent a reciprocal method in a generated graph; consumers may use service queries rather than a reverse Eloquent relation.

The following directed method graph shows native Page/content and media references. An arrow originates at the class declaring the method; multiple labels on one arrow denote separate methods, not multiple physical foreign keys. For readable cardinality and ownership views use the [logical ER model](../DATA-MODEL.md#logical-entity-relationships).

```mermaid
flowchart LR
    Page["SiteSection"] -->|parent / children| Page
    Page -->|artworkCategory| Category["ArtworkCategory"]
    Category -->|siteSection| Page
    Page -->|customPageSetting| Custom["CustomPageSetting"]
    Custom -->|siteSection| Page
    Page -->|journalSetting| Journal["JournalSetting"]
    Journal -->|siteSection| Page
    Hero["GalleryHeroSetting"] -->|siteSection| Page
    Category -->|artworks| Artwork["Artwork"]
    Artwork -->|category| Category
    Blog["BlogPost"] -->|siteSection| Page
    Exhibition["Exhibition"] -->|siteSection| Page
```

```mermaid
flowchart LR
    Artwork -->|artworkMedia| ArtworkUse["ArtworkMedia"]
    ArtworkUse -->|artwork| Artwork
    ArtworkUse -->|mediaAsset| Asset["MediaAsset"]
    Artwork -->|mediaAssets| Asset
    Asset -->|artworks| Artwork
    Asset -->|variants| Variant["MediaVariant"]
    Variant -->|mediaAsset| Asset
    Blog["BlogPost"] -->|mediaUsages| JournalUse["JournalEntryMedia"]
    Exhibition -->|mediaUsages| JournalUse
    JournalUse -->|blogPost| Blog
    JournalUse -->|exhibition| Exhibition
    JournalUse -->|mediaAsset| Asset
    Asset -->|journalEntryMedia| JournalUse
    General["PublicContentSetting"] -->|faviconMediaAsset| Asset
    Asset -->|siteIdentitySettings| General
```

The two native graphs omit the explicitly retained legacy module/CV declarations, shown separately below. Component-owned child Page IDs, Layout area IDs, Media Rights selections and Rich Text media tokens are application-managed references; use [Structured Components](structured-components.md) and [Media reference/cleanup](media-reference-and-cleanup.md). No generated duplicate child hierarchy is permitted.

## Deprecated Model names and retained source-era edges

- **`HomePresentationSetting`**: the historical October relationship JSON (linked above) included its `siteSection` and `skipTargetSection` methods, but **the class is absent on current `dev`**. Home is a protected root `SiteSection` at `/` with native Gallery/Journal/Custom Page template. Do not recreate a HomePresenter or consider this Eloquent relation an active foreign key.
- **`CvEntry`**: a small legacy Model still exists with `imageMediaAsset(): belongsTo(MediaAsset)`, and `MediaAsset::cvEntries()` still exists in PHP. Its `cv_entries` SQL table was **retired from Working and Committed** by the 16 September 2026 forward migration. This means a valid reflection/extractor result may still list the *PHP* edge, but current feature code must not query it as an active Data/Media source.
- **`CustomPageModule`**: unlike the removed Home class, this Model **and its relations remain** and `custom_page_modules` is a current tracked table. The active editor's `COMPONENT_TYPES` and `page_id` relationships nevertheless use the native structured `CustomPageSetting` + real child Site Section paths. Keeping the historical table does not authorize parallel module editor/store creation.
- **`MediaRightsArtifact`**: current Model exists but declares **no explicit Eloquent Relation-returning method** in the inspected source. Version selection, immutable file artifacts and cleanup use domain/SQL checks, not an imaginary Model association generated from a column name.
- **`PublicationVersionRow`/`history_payloads`**: SQL history manifests, content-addressed shared payloads and the `publication_version_rows` database View are **not** automatically included by a Model-only Eloquent extractor. Their physical/procedural representation is covered in [Schema Evolution](schema-evolution.md#historical-publication-migrations-and-the-mutable-backfill-dependency).

### Retained compatibility declaration graph

```mermaid
flowchart LR
    Custom["CustomPageSetting"] -. modules .-> Module["CustomPageModule"]
    Module -. customPageSetting .-> Custom
    Module -. artworkCategory .-> Category["ArtworkCategory"]
    Module -. posts .-> Blog["BlogPost"]
    Blog -. customPageModule .-> Module
    Module -. exhibitions .-> Exhibition
    Exhibition -. customPageModule .-> Module
    Module -. heroSetting .-> Hero["GalleryHeroSetting"]
    Hero -. customPageModule .-> Module
    Module -. journalSetting .-> Journal["JournalSetting"]
    Journal -. customPageModule .-> Module
    Asset["MediaAsset"] -. cvEntries .-> CV["CvEntry (retired SQL store)"]
    CV -. imageMediaAsset .-> Asset
```

The module relations remain actual declared methods over compatibility objects; the CV declarations refer to a retired SQL table. The diagram does not recommend using these as native editor paths. HomePresentationSetting is absent and therefore has no current declaration edge.

## Admin, Activity, Undo and Commit declarations

| Current Model | Explicit relationship methods |
| --- | --- |
| [`User`](../../app/Models/User.php) | `auditEvents(): hasMany(AuditEvent)` via `admin_user_id` |
| [`AuditEvent`](../../app/Models/AuditEvent.php) | `adminUser(): belongsTo(User)`; `activityOrderingEvent(): hasOne(AdminActivityOrderingEvent)`; `publicationCheckpointEvent(): hasOne(PublicationCheckpointEvent)` |
| [`AdminActionReceipt`](../../app/Models/AdminActionReceipt.php) | `auditEvent(): belongsTo(AuditEvent)`; `adminUser(): belongsTo(User)` |
| [`AdminActivityOrderingEvent`](../../app/Models/AdminActivityOrderingEvent.php) | `auditEvent(): belongsTo(AuditEvent)`; `projection(): belongsTo(AdminActivityOrderingProjection)` |
| [`AdminNotification`](../../app/Models/AdminNotification.php) | `user(): belongsTo(User)`; `auditEvent(): belongsTo(AuditEvent)`; `publicationCheckpoint(): belongsTo(PublicationCheckpoint)` |
| [`PublicationCheckpoint`](../../app/Models/PublicationCheckpoint.php) | `adminUser(): belongsTo(User)`; `auditEventLinks(): hasMany(PublicationCheckpointEvent)`; `parent(): belongsTo(self)`; `source(): belongsTo(self)` |
| [`PublicationCheckpointEvent`](../../app/Models/PublicationCheckpointEvent.php) | `checkpoint(): belongsTo(PublicationCheckpoint)`; `auditEvent(): belongsTo(AuditEvent)` |
| [`AdminActivityOrderingProjection`](../../app/Models/AdminActivityOrderingProjection.php), [`ContactMessage`](../../app/Models/ContactMessage.php), [`DailyMetric`](../../app/Models/DailyMetric.php), [`ArtworkMaterialPreset`](../../app/Models/ArtworkMaterialPreset.php), [`ExhibitionOrganizerPreset`](../../app/Models/ExhibitionOrganizerPreset.php), [`ExhibitionVenuePreset`](../../app/Models/ExhibitionVenuePreset.php), [`MediaRightsArtifact`](../../app/Models/MediaRightsArtifact.php), [`Redirect`](../../app/Models/Redirect.php) | No directly declared typed Eloquent relationship methods in the inspected model files |

```mermaid
flowchart LR
    User -->|auditEvents| Audit["AuditEvent"]
    Audit -->|adminUser| User
    Receipt["AdminActionReceipt"] -->|auditEvent| Audit
    Receipt -->|adminUser| User
    Notification["AdminNotification"] -->|user| User
    Notification -->|auditEvent| Audit
    Notification -->|publicationCheckpoint| Commit["PublicationCheckpoint"]
    Audit -->|activityOrderingEvent| Ordering["AdminActivityOrderingEvent"]
    Ordering -->|auditEvent| Audit
    Ordering -->|projection| Projection["AdminActivityOrderingProjection"]
    Audit -->|publicationCheckpointEvent| CheckpointAudit["PublicationCheckpointEvent"]
    CheckpointAudit -->|auditEvent| Audit
    CheckpointAudit -->|checkpoint| Commit
    Commit -->|auditEventLinks| CheckpointAudit
    Commit -->|parent / source| Commit
    Commit -->|adminUser| User
```

A `PublicationCheckpoint::parent()` or `source()` self-relation is **lineage metadata**, not the physical act of restoring Working or committing LIVE. Likewise an `AuditEvent` or `AdminNotification` Model relationship does not guarantee every event is Undo-eligible, still has a retained receipt, or has produced a visible toast. [Activity Undo](activity-undo-lifecycle.md) and [Publication](publication.md) remain the behavior owners.

## Generator scope, verification and no-renaming rule

The historical [`generate-architecture-eloquent.php`](../../scripts/generate-architecture-eloquent.php) uses token inspection for public parameterless methods with typed Eloquent relation results, including multiline declarations and `self::class`. It cannot infer dynamic Model targets, arbitrary SQL joins, JSON component references, transformed relation methods with unsupported syntax, service-mediated authorization or row-level data. Older separate [`generate-architecture-relations.php`](../../scripts/generate-architecture-relations.php) emitted a broader structure graph but was likewise source-bound.

The current 30/58 JSON and aggregate Mermaid have been reconstructed from the integrated source, with the old 26/48 artifacts kept in Git history. Verify both outputs using the existing native generator in the separately authorized coherent checkout (`--self-test`, `--check`); if needed regenerate with `--write` after reviewing input parity. A different result is an investigation requirement, not permission to relabel an unverified output. No native generator, Mermaid render or reflection test has been executed by this Docs worker. The authored graphs do not establish physical SQL cardinality.

Even if a future generator detects the retained `MediaAsset::cvEntries()` method or a historical `CustomPageModule` table, the correct downstream action is to **classify** that edge, not to revive the retired SQL table or duplicate a current editor. Conversely, a model with no declared Eloquent relationship can still be connected through explicit Domain services, SQL constraints, audited ownership or content-addressed manifests.
