# Eloquent relationship declarations

**Current source inventory:** `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46` (2 December 2026). The non-truncated Git tree and all 29 PHP model files under `app/Models` were inspected for direct, explicitly typed Eloquent relationship declarations. The reviewed declarations comprise 56 methods in 21 classes; eight model classes declare none. These are authored source observations, not the output of the native extractor, framework-inherited/dynamic method inventory, SQL-schema introspection, Eloquent hydration test or proof of application-visible records. For the logical entity/ownership contract start at the [Data Model](../DATA-MODEL.md#database-documentation-and-evidence). The separate [physical ER views](schema-evolution.md#physical-er-presentation) derive all 49 actual installed foreign keys, optionality and uniqueness from the isolated catalog projection at `997f7af4`, reconfirmed against the 3 December catalog at `f7c84251`, not from Eloquent. The [PostgreSQL exporter](../../scripts/export-architecture-postgres.php) emits a catalog and a directed FK graph; its arrows alone do not claim cardinality. Full raw-column/check/index and schema symmetry review remain separate. Do not repurpose an Eloquent method graph as the installed SQL model.

**Current machine-readable inventory:** [JSON](generated/eloquent-relationships.json) and [aggregate Mermaid graph](generated/eloquent-relationships.mmd) now represent the exact integrated `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46` source. All 29 model paths were verified against the complete Git tree. Compared the full previous integrated and current source trees: CvEntry was removed; MediaAsset and CustomPageSetting changed. Re-inspected both surviving changed Models and removed the two retired CV edges, updating the four surviving MediaAsset declaration line anchors. CustomPageSetting's two anchors remain unchanged; unchanged blobs retain their earlier verified declarations. The output follows the existing generator's field order, sort order and Mermaid layout. This is a source-based reconstruction, not an executed native PHP tokenizer or renderer check; use the existing generator on the coherent authorized checkout for final byte verification. The October 19 original (26 paths, 48 edges) and its then-executed tokenizer self-tests remain historical evidence at [the old JSON revision](https://github.com/Wiiii90/moeller-lars/blob/5e2e8ac3da2438f00b998674f2e21817582623ab/docs/architecture/generated/eloquent-relationships.json).

## Editorial model declarations

These are **Eloquent declaration** statements: the concrete method type and its target Model, not independently tested SQL constraints.

| Current Model | Source-confirmed Eloquent relationships | Domain distinction |
| --- | --- | --- |
| [`SiteSection`](../../app/Models/SiteSection.php) | `parent(): belongsTo(self)`, `children(): hasMany(self)`, `artworkCategory(): belongsTo(ArtworkCategory)`, `customPageSetting(): hasOne(CustomPageSetting)`, `journalSetting(): hasOne(JournalSetting)` | One canonical Page/hierarchy, including protected Home `is_home`. A component's Layout area is **not** another Page parent |
| [`ArtworkCategory`](../../app/Models/ArtworkCategory.php) | `siteSection(): hasOne(SiteSection)`; `artworks(): hasMany(Artwork)` | Native Gallery Page; Gallery Hero configuration has its own Model rather than a second Artwork table |
| [`Artwork`](../../app/Models/Artwork.php) | `category(): belongsTo(ArtworkCategory)`; `artworkMedia(): hasMany(ArtworkMedia)`; `mediaAssets(): belongsToMany(MediaAsset)` through `artwork_media` | Actual primary/secondary media usage and published readiness need explicit domain checks; a pivot alone is not public eligibility |
| [`ArtworkMedia`](../../app/Models/ArtworkMedia.php) | `artwork(): belongsTo(Artwork)`; `mediaAsset(): belongsTo(MediaAsset)` | Ordered use with primary/edit options, not ownership of archived original bytes |
| [`MediaAsset`](../../app/Models/MediaAsset.php) | `variants(): hasMany(MediaVariant)`; `siteIdentitySettings(): hasMany(PublicContentSetting)` via favicon; `journalEntryMedia(): hasMany(JournalEntryMedia)`; `artworks(): belongsToMany(Artwork)` through `artwork_media` | The retired CV relation is removed; current references are listed here and in the domain reference catalog |
| [`MediaVariant`](../../app/Models/MediaVariant.php) | `mediaAsset(): belongsTo(MediaAsset)` | Canonical available image thumbnail or video poster has separate size/file integrity; the relation does not prove a valid file |
| [`PublicContentSetting`](../../app/Models/PublicContentSetting.php) | `faviconMediaAsset(): belongsTo(MediaAsset)` | General owns the optional favicon reference, not a second media store |
| [`BlogPost`](../../app/Models/BlogPost.php) | `siteSection(): belongsTo(SiteSection)`; `mediaUsages(): hasMany(JournalEntryMedia)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Embedded older module relation retained for stored history, not a second current Journal editor |
| [`Exhibition`](../../app/Models/Exhibition.php) | `siteSection(): belongsTo(SiteSection)`; `mediaUsages(): hasMany(JournalEntryMedia)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Current Venue/Organizer directory and Vernissage/Hide fields are independent editorial snapshots, not Eloquent directory FKs |
| [`JournalEntryMedia`](../../app/Models/JournalEntryMedia.php) | `blogPost(): belongsTo(BlogPost)`; `exhibition(): belongsTo(Exhibition)`; `mediaAsset(): belongsTo(MediaAsset)` | The same row belongs to exactly **one** Blog or Exhibition context through domain/SQL eligibility; this is not a polymorphic Model |
| [`JournalSetting`](../../app/Models/JournalSetting.php) | `siteSection(): belongsTo(SiteSection)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Native Journal Page uses Site Section; legacy modules are compatibility |
| [`CustomPageSetting`](../../app/Models/CustomPageSetting.php) | `siteSection(): belongsTo(SiteSection)`; **`modules(): hasMany(CustomPageModule)`** | Active components are a validated **ordered JSON Layout document**, not Eloquent child records |
| [`GalleryHeroSetting`](../../app/Models/GalleryHeroSetting.php) | `siteSection(): belongsTo(SiteSection)`; **`customPageModule(): belongsTo(CustomPageModule)`** | Active Hero is a real Gallery/Hero Page setting, while the module relation is retained for legacy compatibility |
| [`CustomPageModule`](../../app/Models/CustomPageModule.php) | `customPageSetting(): belongsTo(CustomPageSetting)`, `artworkCategory(): belongsTo(ArtworkCategory)`, `posts(): hasMany(BlogPost)`, `exhibitions(): hasMany(Exhibition)`, `heroSetting(): hasOne(GalleryHeroSetting)`, `journalSetting(): hasOne(JournalSetting)` | **Tracked by Publication** for retained history; not the active Custom Page's component/Page linking API. Current embedded Gallery/Hero/Journal component identity uses validated `page_id` to a real child Site Section |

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

The two focused logical graphs omit the explicitly retained legacy module declarations, shown separately below; the retired CV model and edges are absent. Component-owned child Page IDs, Layout area IDs, Media Rights selections and Rich Text media tokens are application-managed references; use [Structured Components](structured-components.md) and [Media reference/cleanup](media-reference-and-cleanup.md). No generated duplicate child hierarchy is permitted.

## Deprecated Model names and retained source-era edges

- **`HomePresentationSetting`**: the historical October relationship JSON (linked above) included its `siteSection` and `skipTargetSection` methods, but **the class is absent on current `dev`**. Home is a protected root `SiteSection` at `/` with native Gallery/Journal/Custom Page template. Do not recreate a HomePresenter or consider this Eloquent relation an active foreign key.
- **`CvEntry`**: the SQL table was retired from both schemas on 16 September; the obsolete Model and inverse MediaAsset declaration are now removed at the integrated baseline. The 31-row source provenance remains in [the historical inventory](../migration/legacy-vita-rows.json), not a current Model edge.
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
```

The module relations remain declared methods over compatibility objects; the diagram does not recommend them as native editor paths. Neither HomePresentationSetting nor CvEntry exists on this baseline, so neither has a current declaration edge.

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

The current 29/56 JSON and aggregate Mermaid were reconstructed from the integrated source, with the old 26/48 artifacts kept in Git history. The [operator's native preflight](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7348641144) reported 29 models/56 relations; the [subsequent candidate campaign](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7352223527) reported all ten Docs checks passed at `997f7af4`. Preserve the current Dev generated artifacts and recheck affected inputs after integration, not the older Docs-branch copies. No native generator, Mermaid render or reflection test has been executed by this Docs worker. The authored graphs do not establish physical SQL cardinality.

Classify the remaining `CustomPageModule` edges as compatibility declarations rather than reviving a retired store or duplicate current editor. A reintroduced CV relation would be a regression against the current source contract. Conversely, a model with no declared Eloquent relationship can still be connected through explicit Domain services, SQL constraints, audited ownership or content-addressed manifests.
