# Data model

This document is the canonical **logical application data model**: domain entities, ownership, persisted editorial meaning and lifecycle boundaries. Forward migrations define intended schema evolution; only an inspected, fully migrated PostgreSQL catalog establishes the installed columns, indexes and constraints.

PostgreSQL is authoritative for editorial state. Canonical uploaded originals are authoritative binary data.

## Database documentation and evidence

| Question | Authoritative documentation |
| --- | --- |
| What does each entity represent, and who owns its data? | This Data Model |
| What relationships does the application declare? | [Eloquent relationships](architecture/eloquent-relations.md) — source-reviewed direct Model declarations and separately versioned generated evidence |
| What does the migration chain intend to create, retain or retire? | [Schema evolution](architecture/schema-evolution.md) — [source-derived column/key dictionary](architecture/schema-evolution.md#source-derived-data-dictionary-editorial-identity-and-integrity), physical-schema qualification, compatibility and migration provenance |
| Which data are Working, LIVE or historical, and how do transitions occur? | [Publication](architecture/publication.md) — tracked-table semantics, transactions, recovery and media retention |
| What must be preserved and independently verified before cutover? | [Migration plan](migration/plan.md) and [release verification](operations/release.md) |

**Physical ER model status:** The [actual isolated PostgreSQL catalog projection](architecture/schema-evolution.md#observed-physical-catalog-summary) for `dev@f7c84251b5d0cbc9ce9333a45af4cdf04095469b` establishes 65 tables (49 public, 16 committed), one public view and 49 foreign keys (all public-to-public, none in Committed or across schemas). The [physical entity-relationship views](architecture/schema-evolution.md#physical-er-presentation) cover every relation and FK with actual optionality, uniqueness and delete action; the new raw catalog confirms that the projection is unchanged. The two Blog state checks in each schema now permit an empty body while retaining title and timestamp requirements. The [historical backfill repair](architecture/schema-evolution.md#historical-publication-migrations-and-the-mutable-backfill-dependency) and earlier restore evidence remain separately pinned. The [cutover evidence contract](migration/cutover-integrity.md) covers independent Working/Committed fingerprints and retained history/media. The logical views below are not physical constraints; complete unrelated catalog detail, native rendering, actual artist-state recovery and release qualification remain distinct.

The physical catalog must be bound to the exact application source and successful migration evidence. JSON component IDs, Rich Text media references and service-managed relationships are distinct from SQL-enforced foreign keys; diagram labels must make this distinction. An inventory of historical tables/columns or unused-looking indexes is not proof of database bloat or permission to remove them. Source-era compatibility, actual constraints, retained checkpoints and representative read-only measurements must be evaluated before any schema cleanup.

## Logical entity relationships

These domain-scoped ER views describe the intended **current application model** at `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46`. Attributes identify representative persisted data and references; they are not an exhaustive column catalog. Cardinalities express native editorial ownership, including optional/draft content, not independently verified PostgreSQL constraints or all retained historical rows. The [physical schema qualification](architecture/schema-evolution.md#physical-schema-and-er-qualification) separately owns installed keys, nullability, constraints and full catalog evidence. Each Working/LIVE editorial view is logically duplicated in the tracked schemas; the diagrams do not imply cross-schema foreign keys.

### Native Page and content model

```mermaid
erDiagram
    SITE_SECTION |o..o{ SITE_SECTION : "parent of"
    SITE_SECTION ||..o| CUSTOM_PAGE_SETTING : "native components"
    SITE_SECTION ||..o| JOURNAL_SETTING : "Journal defaults"
    SITE_SECTION ||..o| GALLERY_HERO_SETTING : "Hero configuration"
    SITE_SECTION |o..o| ARTWORK_CATEGORY : "Standard collection"
    ARTWORK_CATEGORY |o..o{ ARTWORK : "assigned works"
    SITE_SECTION ||..o{ BLOG_POST : "native Journal posts"
    SITE_SECTION ||..o{ EXHIBITION : "native Journal exhibitions"
    SITE_SECTION {
        integer id
        integer parent_id
        string type
        string template
        boolean is_home
        string state
    }
    CUSTOM_PAGE_SETTING {
        integer id
        integer site_section_id
        json blocks
    }
    JOURNAL_SETTING {
        integer id
        integer site_section_id
        boolean default_video_controls_enabled
    }
    GALLERY_HERO_SETTING {
        integer id
        integer site_section_id
    }
    ARTWORK_CATEGORY {
        integer id
        string slug
        string state
    }
    ARTWORK {
        integer id
        integer artwork_category_id
        string title
        string state
    }
    BLOG_POST {
        integer id
        integer site_section_id
        string title
        text body
        string state
    }
    EXHIBITION {
        integer id
        integer site_section_id
        string title
        string starts_on
        string ends_on
    }
```

The optional settings/collection relationships represent mutually typed owners, not arbitrary independently attachable settings. Standard Gallery has one matching collection; Hero Artworks has its own settings. The Journal may retain both entry families but selects only one active template. Native entries belong to their actual Journal Page; retained module-owned rows are a distinct historical compatibility case, not an exception permitting new arbitrary orphan entries. The Page hierarchy is bounded and Home is a protected root identity. Embedded Page references (`blocks[].page_id`) and Layout-area IDs (`blocks[].layout_area_id`) are domain-validated JSON references, not additional relational entities or implied SQL FKs; see the [Page type/template diagram](#page-types-templates-and-content-ownership) and [Structured Components](architecture/structured-components.md).

### Reusable media and usage model

```mermaid
erDiagram
    ARTWORK ||..o{ ARTWORK_MEDIA : "ordered use"
    MEDIA_ASSET ||..o{ ARTWORK_MEDIA : "reused original"
    MEDIA_ASSET ||..o{ MEDIA_VARIANT : "derived bytes"
    BLOG_POST |o..o{ JOURNAL_ENTRY_MEDIA : "Blog owner"
    EXHIBITION |o..o{ JOURNAL_ENTRY_MEDIA : "Exhibition owner"
    MEDIA_ASSET ||..o{ JOURNAL_ENTRY_MEDIA : "reused original"
    MEDIA_ASSET |o..o{ PUBLIC_CONTENT_SETTING : "favicon"
    ARTWORK {
        integer id
    }
    ARTWORK_MEDIA {
        integer id
        integer artwork_id
        integer media_asset_id
        string role
        integer position
    }
    MEDIA_ASSET {
        integer id
        string storage_key
        string mime_type
        string sha256
        string state
    }
    MEDIA_VARIANT {
        integer id
        integer media_asset_id
        string variant_kind
        string storage_key
        string state
    }
    BLOG_POST {
        integer id
    }
    EXHIBITION {
        integer id
    }
    JOURNAL_ENTRY_MEDIA {
        integer id
        integer blog_post_id
        integer exhibition_id
        integer media_asset_id
        string role
        integer position
        boolean video_controls_enabled
    }
    PUBLIC_CONTENT_SETTING {
        integer id
        integer favicon_media_asset_id
    }
```

Each Journal usage has **exactly one** Blog or Exhibition owner (exclusive OR), not two independent optional associations that permit no owner. Cover uniqueness and role/position rules qualify the collection relationship. The Artwork primary-media/readiness rule applies to publication, not every draft row. Available images/videos require the designated preview variant, although drafts and other availability states can have none. The General settings row is a logical singleton. Reuse through Rich Text image IDs, direct Custom Page components and Hero configuration is an additional application-managed reference, not a row in either usage table. Independent immutable rights selection and historical byte protection are described under [Media](#media) and [Publication](architecture/publication.md). The retained `exhibition_media` table is not the active Journal usage owner.

### Publication history and recovery model

```mermaid
erDiagram
    USER |o..o{ PUBLICATION_CHECKPOINT : "actor"
    USER |o..o{ AUDIT_EVENT : "actor"
    PUBLICATION_CHECKPOINT |o..o{ PUBLICATION_CHECKPOINT : "parent of"
    PUBLICATION_CHECKPOINT |o..o{ PUBLICATION_CHECKPOINT : "restore source for"
    PUBLICATION_CHECKPOINT ||..o{ PUBLICATION_CHECKPOINT_EVENT : "closed Activity"
    AUDIT_EVENT ||..o| PUBLICATION_CHECKPOINT_EVENT : "associated once"
    PUBLICATION_CHECKPOINT ||..o{ PUBLICATION_VERSION_ROW_MANIFEST : "retained snapshot"
    PUBLICATION_CHECKPOINT |o..o{ PUBLICATION_WORKING_CONTEXT : "staged source"
    HISTORY_PAYLOAD ||..o{ PUBLICATION_VERSION_ROW_MANIFEST : "immutable content"
    HISTORY_PAYLOAD |o..o{ ADMIN_ACTION_RECEIPT : "optional Undo snapshot"
    USER ||..o{ ADMIN_ACTION_RECEIPT : "Undo actor"
    AUDIT_EVENT ||..o| ADMIN_ACTION_RECEIPT : "Undo receipt"
    USER {
        integer id
    }
    AUDIT_EVENT {
        integer id
        integer admin_user_id
        string entity_type
        integer entity_id
    }
    PUBLICATION_CHECKPOINT {
        integer id
        integer admin_user_id
        integer parent_publication_checkpoint_id
        integer source_publication_checkpoint_id
        boolean snapshot_available
        string hash
    }
    PUBLICATION_CHECKPOINT_EVENT {
        integer id
        integer publication_checkpoint_id
        integer audit_event_id
    }
    PUBLICATION_VERSION_ROW_MANIFEST {
        integer publication_checkpoint_id
        string table_name
        string row_key
        integer payload_id
    }
    PUBLICATION_WORKING_CONTEXT {
        integer id
        string operation
        integer source_publication_checkpoint_id
    }
    HISTORY_PAYLOAD {
        integer id
        string fingerprint
        json payload
    }
    ADMIN_ACTION_RECEIPT {
        integer id
        integer admin_user_id
        integer audit_event_id
        integer snapshot_payload_id
    }
```

The Working context is a logical singleton with optional checkpoint source, not a per-user draft. The manifest identity is the checkpoint/table/row key tuple. Checkpoint metadata may survive removal of its unprotected restore payload; shared payloads are referenced by multiple manifests/receipts. `publication_version_rows` is the SQL View projection, not a second base entity. Audit entity identifiers are domain references, not universal FKs to every editorial table. Activity grouping and notification associations are shown separately below. Actual retained payload and actor compatibility and trigger behavior remain qualification requirements; observed physical cardinality belongs to the separate [physical ER views](architecture/schema-evolution.md#physical-er-presentation). See [Audit, Undo and editorial checkpoints](#audit-undo-and-editorial-checkpoints) and the [schema evolution trace](architecture/schema-evolution.md#historical-publication-migrations-and-the-mutable-backfill-dependency).

### Activity grouping and notifications

```mermaid
erDiagram
    USER |o..o{ ADMIN_ACTIVITY_ORDERING_PROJECTION : "actor"
    AUDIT_EVENT ||..o{ ADMIN_ACTIVITY_ORDERING_PROJECTION : "first event"
    AUDIT_EVENT ||..o| ADMIN_ACTIVITY_ORDERING_PROJECTION : "last event"
    ADMIN_ACTIVITY_ORDERING_PROJECTION ||..o{ ADMIN_ACTIVITY_ORDERING_EVENT : "group members"
    AUDIT_EVENT ||..o| ADMIN_ACTIVITY_ORDERING_EVENT : "raw event"
    USER ||..o{ ADMIN_NOTIFICATION : "recipient"
    AUDIT_EVENT |o..o{ ADMIN_NOTIFICATION : "optional context"
    PUBLICATION_CHECKPOINT |o..o{ ADMIN_NOTIFICATION : "optional context"
    ADMIN_ACTIVITY_ORDERING_PROJECTION {
        integer id
        integer admin_user_id
        integer first_audit_event_id
        integer last_audit_event_id
        json before_state
        json after_state
    }
    ADMIN_ACTIVITY_ORDERING_EVENT {
        integer audit_event_id
        integer projection_id
        integer sequence
    }
    ADMIN_NOTIFICATION {
        integer id
        integer user_id
        string source_id
        integer audit_event_id
        integer publication_checkpoint_id
        datetime read_at
    }
```

The [ordering projection migration](../database/migrations/2026_09_29_191500_rebuild_admin_activity_ordering_projection.php) defines one membership per raw audit event and an ordered sequence unique within its projection. A populated projection records the first/last events and exact before/after state; its minimum membership is a domain invariant, not inferred from an FK. Notification identity is recipient/source, independent of the optional audit and checkpoint links defined in the [notification migration](../database/migrations/2026_09_14_230000_expand_admin_notifications.php). Notification retention does not remove audit/history; [Activity and Publication](admin/activity-publication.md) owns lifecycle semantics.

### Retained editorial compatibility relationships

```mermaid
erDiagram
    CUSTOM_PAGE_SETTING ||..o{ CUSTOM_PAGE_MODULE : "former module owner"
    ARTWORK_CATEGORY |o..o| CUSTOM_PAGE_MODULE : "former collection"
    CUSTOM_PAGE_MODULE |o..o{ BLOG_POST : "legacy owner"
    CUSTOM_PAGE_MODULE |o..o{ EXHIBITION : "legacy owner"
    CUSTOM_PAGE_MODULE |o..o| GALLERY_HERO_SETTING : "legacy owner"
    CUSTOM_PAGE_MODULE |o..o| JOURNAL_SETTING : "legacy owner"
    EXHIBITION ||..o{ EXHIBITION_MEDIA : "former media uses"
    MEDIA_ASSET ||..o{ EXHIBITION_MEDIA : "original identity"
    CUSTOM_PAGE_MODULE {
        integer id
        integer custom_page_setting_id
        integer artwork_category_id
        string type
    }
    EXHIBITION_MEDIA {
        integer id
        integer exhibition_id
        integer media_asset_id
        string role
        integer position
    }
    REDIRECT {
        integer id
        string source_path
        string target_path
        integer status_code
        boolean enabled
    }
```

The [module migration](../database/migrations/2026_11_30_233000_add_custom_page_owned_modules.php) makes native `site_section_id` and historical `custom_page_module_id` mutually exclusive owner alternatives for four table families in Working. It adds only the corresponding nullable columns to the copied LIVE tables, not identical FK/CHECK objects; actual parity must account for such intentional schema differences. The [original Exhibition media migration](../database/migrations/2026_08_16_000003_add_public_content_features.php) created the older usage table; Journal migration copied historical uses into the active `journal_entry_media`. Neither retained table is permission to revive a superseded editor. Redirect is a separate active Publication-tracked entity: path-based source/target values are not a database relationship to a Page or Artwork. These two compatibility entities and standalone Redirect account for the remaining three of the 16 tracked tables.

### Rights artifact and selection model

```mermaid
erDiagram
    MEDIA_RIGHTS_ARTIFACT ||..o{ MEDIA_RIGHTS_ARTIFACT_SELECTION : "selected revision"
    MEDIA_RIGHTS_ARTIFACT {
        integer id
        integer media_asset_id
        string role
        string revision
        string storage_key
        string source_sha256
        string sha256
    }
    MEDIA_RIGHTS_ARTIFACT_SELECTION {
        integer id
        string scope_key
        integer media_asset_id
        string role
        integer source_id
        integer media_rights_artifact_id
    }
```

The [rights artifact migration](../database/migrations/2026_10_17_020000_create_media_rights_artifacts.php) defines the selection-to-artifact FK, unique revision/storage key and selection identity `(scope_key, role, source_id)`. The other IDs are domain references, not declared asset or checkpoint FKs in that migration. [MediaRightsPublicationSelections](../app/Domain/Publication/MediaRightsPublicationSelections.php) validates the source and artifact identity, distinguishes mutable `working` and captured `checkpoint:<id>` scopes, and restores a selected checkpoint into Working. A historical identity need not imply a currently present Working MediaAsset. These two untracked infrastructure tables preserve independent revision selection, not another original or a seventeenth Publication-tracked editorial table.

Together the logical views cover all 16 source-defined tracked editorial tables and the central History, Activity and rights objects. Supporting directory, Contact, authentication, queue, cache and telemetry entities remain described by their relevant owners; the separate [observed physical inventory](architecture/schema-evolution.md#physical-er-presentation) now includes them without inventing relationships.

## Conventions

- manually ranked editorial records persist explicit non-negative `position`; insertion order is never a presentation fallback. Automatically ordered Exhibition entries use [canonical partial-date chronology](content/exhibitions.md#automatic-exhibition-chronology), not a manually editable entry position;
- admin may display a 1-based Position while persistence remains zero/sparse/internal;
- published content must satisfy domain publication prerequisites;
- foreign keys are restrictive where deletion could lose editorial meaning or reusable media relationships;
- migration provenance (`legacy_*`, migration batch/timestamp fields) is evidence only and not a runtime fallback;
- slugs are normalized public identities;
- application/product naming may differ from intentionally retained persistence names.

## Site structure

### Page types, templates and content ownership

The following conceptual diagram describes the **integrated application source** (`dev@56b4afb8d62996478ed06f83b54951f7ce08ac46`), not installed SQL foreign keys or table cardinalities. The type and template choices come from [SiteSectionType](../app/Domain/Content/SiteSectionType.php), [GalleryTemplate](../app/Domain/Content/GalleryTemplate.php) and [JournalTemplate](../app/Domain/Content/JournalTemplate.php).

```mermaid
flowchart TD
    P["SiteSection<br/>one native Page or Group Node"]
    P --> G["Gallery (gallery)"]
    P --> J["Journal (journal)"]
    P --> C["Custom Page (custom)"]
    P --> N["Group Node (navigation_group)<br/>navigation only"]
    G --> S["Standard"]
    G --> H["Hero Artworks"]
    J --> B["Blog"]
    J --> E["Exhibitions"]
    S --> A["ArtworkCategory<br/>Artwork collection"]
    H --> HS["GalleryHeroSetting<br/>configured sources and selection"]
    B --> BP["BlogPost entries"]
    E --> EX["Exhibition entries"]
    J --> JS["JournalSetting<br/>shared defaults"]
    C --> CS["CustomPageSetting<br/>ordered blocks"]
    CS -. "embedded component page_id" .-> P
```

Arrows denote type/template selection and logical ownership, not a physical FK or required row count. The dotted relationship is a validated component reference to a real owned Gallery or Journal Page with the matching template, **not** unrestricted embedding of any node. [CustomPageComponentPageService](../app/Domain/Content/CustomPageComponentPageService.php) verifies the referenced ID, parent, type and template; JSON `page_id` is not a second physical FK. Gallery Hero configuration selects existing artwork/media sources rather than creating duplicate Artwork records. Journal template switching retains the inactive entry family. Home is the protected `is_home` identity of a Gallery, Journal or Custom Page at `/`; it is not a fifth branch or a separate content table. The [physical schema qualification](architecture/schema-evolution.md#physical-schema-and-er-qualification) separately establishes the real SQL relationships.

### `site_sections`

[`SiteSection`](../app/Models/SiteSection.php) stores the one typed Page and navigation hierarchy. A record's `type` is one of Gallery, Journal, Custom Page or navigation-only Group Node. **Home is not a fifth Page type:** the one protected root record has `is_home=true`, is always Published and top-level, owns no slug (fixed `/`), and cannot be deleted or converted to a Group Node. Its existing `type` and `template` determine whether it uses a native Gallery (Standard/Hero Artworks), Journal (Blog/Exhibitions) or Custom Page editor; there is no parallel Home content store.

Persisted Page identity includes title and optional distinct `navigation_label`, URL slug for non-Home content Pages, `parent_id`, typed `template`, state, explicit position and (where appropriate) Gallery foreign reference. The hierarchy is not a generic unlimited-depth component tree: only an eligible ordinary root Page may contain one level of normal child Pages; embedded Custom Page child Page ownership is constrained by its persisted component reference. A Group Node is navigation-only and cannot be made an arbitrary nested Page. The real [`SiteSectionOrderService`](../app/Domain/Content/SiteSectionOrderService.php) owns position/reparenting; a drag indicator alone is not a stored relationship.

Every real content Page, including Home, may independently enable a native content heading. Fields include `content_heading_enabled`, `content_heading_mode`, optional `content_heading_override`, left/center/right alignment and none/thin/subtle/strong/dotted divider. The `SitePageHeading` owner validates their presentation; heading changes do not rename a Page, rewrite navigation labels or publish it. A corresponding Committed table mirrors tracked Page fields, without making Working edits instantly public.

**Home-specific independent settings:**

- `show_in_navigation` controls whether the published Home Page is linked in the Public menu. It does **not** change Home's fixed `/` route or published state.
- `public_site_gate` may be enabled **only on Home while its type is Custom Page**. The public route middleware redirects gated public content routes back to Home; this setting is **not** an archived Skip Home/redirect-target contract. It does not by itself replace server media, Preview, robots or sitemap authorization.
- Home follows its *chosen native Page editor* for content, layout, Gallery Hero and Journal/Custom Page media; it has no independent Home metrics, Under Construction template, List-child store or media-reference table.

### Historical `home_presentation_settings` — retired, not live

The older `home_presentation_settings`, `HomePresentationSetting`, `HomeRoutingSettingsService` and `skip_home`/`skip_target_section_id` data describe **historical migrations and archived source**, not today's runtime Home. The old Artwork/Under Construction/Custom/Skip Home split is not a supported current content template. Do not generate editor/form/Media reference code for that removed store. Old snapshots may retain evidence of it; they do **not** automatically become restorable into the native Home Page without an explicit valid compatibility projection.

### `custom_page_settings`

One record belongs to a Custom Page `SiteSection` and stores **one canonical ordered `blocks` JSON document**. [`CustomPageSetting::COMPONENT_TYPES`](../app/Models/CustomPageSetting.php) currently defines exactly **11** supported types:

```text
image          video            text          layout
empty_space    gallery          hero_artworks exhibitions
blog           contact          legal_disclaimer
```

Every component has a stable ID and its own stored visible/published and heading state. **Layout** contains named, stable area IDs, row/column and gap/width configuration; other components refer to areas by `layout_area_id` in the same **flat serialized document**. A recursive view `layoutProjection()` can render those relationships, but no second Layout-children table, Image-child Repeater or persisted nested media store exists. The active standalone List/Divider child editor is removed.

Direct Image and Video components use canonical `MediaAsset` IDs; Text/Legal Rich Text can refer to saved `media:<id>` IDs in historical Markdown or current sanitized visual HTML. `empty_space` occupies real layout height with `px` or `vh` validation but has no MediaAsset, text heading or new SQL table. Contact is **one component** with enabled Public Email and Form options, not independent sortable child rows.

Embedded `gallery`, `hero_artworks`, `blog` and `exhibitions` components link a **real Page** through `page_id` with the appropriate type/template. The child Page owns its actual Gallery/Journal content and media; the component is an ordered placement/reference, not a duplicate content database. Historical `custom_page_modules` remains a Publication-tracked compatibility table but does **not** become today's parallel component/editor model.

The [Structured Components contract](architecture/structured-components.md) owns normalization, true edit-target identity, layout validation, child Page lifecycle, Working Preview and public projection. Never infer that merely saving a component or assigning an area grants a Public media URL.

### `journal_settings` and `gallery_hero_settings`

`journal_settings` stores Journal-level defaults independently of actual Blog/Exhibition entries, including the default playback and Viewer settings. The parent Page's `JournalTemplate::Blog` or `JournalTemplate::Exhibitions` chooses which preserved family is currently displayed; switching template does **not** delete or migrate inactive entries. Per-usage Video Show/Hide/Inherit may override the enabled Journal default.

`gallery_hero_settings` is the native Gallery Hero's tracked settings record associated with its real Gallery `SiteSection`. Hero candidates and published media references belong to the existing Gallery/Hero owners, not the retired Home settings or a copied Artwork table. Normalization of Gallery/Journal/Custom Page components remains owned by their own Domain services.


## Gallery and Artwork

### `artwork_categories`

Persistence model: `ArtworkCategory`; application concept: **Standard Gallery collection**.

A Standard Gallery has one matching Gallery SiteSection, which owns placement, hierarchy, publication state and site order. Hero Artworks is a native Gallery template with its own settings and does not imply a matching ArtworkCategory. This domain ownership statement is not proof of installed SQL uniqueness.

### `artworks`

An Artwork may belong to a Gallery through nullable `artwork_category_id`; `null` is the real unassigned state.

Core concepts include slug/title, material/dimensions/description, normalized year/date metadata, lifecycle state/timestamps, Gallery-relative position, optional Home feature/tie-break state and migration provenance.

Detaching from a Gallery preserves the Artwork and its reusable media relations. Publication requires a publishable Gallery and valid public metadata/media.

### `artwork_media`

Explicit usage relation between Artwork and canonical `MediaAsset` originals.

It stores role, position and where supported an Artwork usage-specific ALT override. Removing/replacing a usage does not implicitly delete the MediaAsset.

Gallery primary visual media is image/video-aware. Storage audio support does not automatically create an Artwork primary-audio contract.

## Journals

### `blog_posts`

A Blog Post is retained under a Journal `site_section_id` (or a source-era legacy module reference). It owns title, optional historic slug, optional Rich Text `body` and excerpt, independent `text_enabled`, `excerpt_enabled` and `gallery_enabled` visibility flags (preserve content when disabled), lifecycle state, explicit position, `cover_alignment` (default `left`), `cover_scale_percent` (25–200, default 100), `gallery_presentation`, nullable `image_viewer_enabled` and `video_controls_enabled` (null inherits Journal defaults), publication/schedule times and import provenance. [`2026_11_21_160000_retire_journal_entry_slugs.php`](../database/migrations/2026_11_21_160000_retire_journal_entry_slugs.php) changed `slug` to **nullable in Working and Committed**: new Journal entries use their canonical entry identity, while old slugs remain stored for historical redirects and checkpoints. A new Blog or Exhibition is **not required to invent a distinct URL slug**.

**Current Rich Text is not canonical Markdown-only storage.** [`AdminRichText`](../app/Filament/Support/AdminRichText.php) persists validated visual HTML; [`RichTextDocument::forEditor()`](../app/Domain/Content/RichTextDocument.php) recognizes old Markdown and converts it to the same editor representation **only when needed**, without rewriting every historical saved row on view/open. Managed Storage images keep stable `MediaAsset` IDs as HTML `img data-id` nodes or historic `media:<id>` markdown tokens. [`SafeRichTextRenderer`](../app/Domain/Content/SafeRichTextRenderer.php) is the common public reader. An empty `body` is accepted even for Published or Scheduled; existing structured Cover/Gallery references still have to pass media readiness.

The persistent Blog states are `draft`, `scheduled`, `published`, `unpublished` and `archived`. `scheduled_at`/`published_at` are persisted timestamps, but **due scheduled visibility is a public-read predicate, not a background write or new Publication checkpoint**. A Scheduled row must first be committed into LIVE. `gallery_presentation` belongs to the **entry** and supports Sequence, Grid, Mosaic, Slideshow and Carousel; its currently active underfilled Carousel fallback follows the shared Journal media service. The old **global** `journal_settings.default_gallery_presentation` was removed by the 30 November forward migration; there is no replacement global Gallery-mode field.

### `exhibitions`

An Exhibition belongs to its owning native Journal Site Section or to retained legacy module context. The canonical stored dimensions are:

- `title`, optional historical `slug`, `state` (`draft`, `published`, `archived`), `archived_from_state`, import provenance and publication time. The current Exhibition model and list derive order from structured dates and saved IDs rather than an editable entry `position`. Creation through either a native Journal or a retained module owner no longer attempts to read/write the retired entry rank. Ordered Gallery media retain their own independent usage positions.
- `starts_on` and `ends_on` as **nullable partial date strings**: `YYYY`, `YYYY-MM` or exact `YYYY-MM-DD`. They are *not* full timestamps with a separate precision enum. [`ExhibitionDate`](../app/Domain/Content/ExhibitionDate.php) validates chronological bounds; a potentially current imprecise range derives **Unknown** rather than a guessed Current day.
- One optional `vernissage_at` value, now a **text** timestamp or civil time-only `HH:mm` after [`2026_12_01_010000_allow_time_only_exhibition_vernissage.php`](../database/migrations/2026_12_01_010000_allow_time_only_exhibition_vernissage.php). Historical `opening_text` is a fallback. The retired `show_vernissage` column was intentionally **dropped** by the 22 November forward migration, not replaced with a hidden new toggle.
- Independent `organizer` and `venue` saved **strings**, with shared directory/preset records used to initialize a **snapshot**, not persistent live directory foreign keys. Address is made of `location_text` (street), `postal_code`, `city` and `country`; external website uses `external_url`, coordinates are separately geocoded.
- Individual `show_organizer`, `show_venue`, `show_external_url`, `show_location_text`, `show_postal_code`, `show_city`, `show_country` fields, independent `map_enabled`, `gallery_enabled`, `description_enabled`, `override_details_enabled` and `override_defaults_enabled`. **Hiding preserves authored data.** The 22 November Description migration defaults empty/new Description to hidden but preserves prior nonempty authored content as visible on upgrade in both SQL schemas.
- Entry-specific `gallery_presentation` (Grid/Mosaic/Slideshow/Carousel), `image_viewer_enabled` and the common `JournalEntryMedia` Cover/Gallery relations. Gallery hidden means saved Gallery rows remain but normal public readiness ignores those disabled Gallery usages.

The historical `map_shape` column may remain physically in the Publication schema for compatibility but is **not** an active Map renderer option. Publishing requires a structured start date for nonlegacy entries, a displayable date for all entries, and geocoded coordinates when the Map is enabled; Archived restoration may intentionally fall back to Draft when those conditions no longer hold. [Exhibition Editorial](content/exhibitions.md) owns the exact artist controls, calendar and directory precedence, not an extra direct-table editor.

### `journal_entry_media`

This is the **one** structured Cover/Gallery usage table for both Blog and Exhibition. Each row has an explicit `blog_post_id` **or** `exhibition_id` owner (exactly one), points to a reusable `MediaAsset`, and persists `role` (`cover`/`gallery`), explicit `position`, optional retained ALT override compatibility and **nullable `video_controls_enabled`**.

**Historical migration distinction:** the initial 26 October migration introduced `video_controls_enabled BOOLEAN NOT NULL DEFAULT true` in both Working and Committed. [`2026_11_21_195500_inherit_journal_video_playback_controls.php`](../database/migrations/2026_11_21_195500_inherit_journal_video_playback_controls.php) later **drops NOT NULL and the default**, preserving existing values as explicit per-usage choices while allowing new rows to store `NULL` for **Inherit**. The same migration adds `journal_settings.default_video_controls_enabled` (default true in both schemas). The source getter [`JournalEntryMedia::videoControlsOverride()`](../app/Models/JournalEntryMedia.php) correctly represents Show `true` / Hide `false` / Inherit `null`. [`JournalMediaRenderer`](../app/Domain/Content/JournalMediaRenderer.php) resolves the effective Journal/defaults setting before emitting a native `controls` attribute. This is separate from `image_viewer_enabled`, sound/autoplay policy and original media identity.

The older `exhibition_media` table remains an **inert Publication-tracked compatibility artifact**; the live Cover/Gallery model is `journal_entry_media`. Rich Text embedded images use the canonical body/description MediaAsset ID references, not this structured Cover/Gallery table. The current [`JournalEntryMediaService`](../app/Domain/Content/JournalEntryMediaService.php) owns actual sync, Carousel-to-Slideshow fallbacks and reference removal. Removing the last embedded body image **does not silently Unpublish/deschedule a Blog**; its body can remain empty. A disabled Gallery or inactive Journal template retains editorial media relationships but does not automatically grant Public eligibility.


## CV/Vita and Contact in the native Custom Page model

CV/Vita and Contact are **not dedicated Site Section types** and do not have a second data store. Existing CV content uses the canonical `custom_page_settings.blocks` JSON document with its currently supported Text/Image/Layout/etc. components and real child Page links. [`2026_09_16_235901_finalize_legacy_cv_retirement.php`](../database/migrations/2026_09_16_235901_finalize_legacy_cv_retirement.php) dropped `cv_entries` from both schemas. The later integrated closure removes the obsolete `CvEntry` model, inverse MediaAsset relation and CV/profile import/validation paths. The [31-row Vita source inventory](migration/legacy-vita-rows.json) remains historical provenance, not another runtime store.

**Contact is one component** of type `contact` with independently enabled Public Email and Contact Form sections, plus canonical heading/presentation data. The old Contact child rows, direct per-child sorting and separate Contact editor are **retired**. The site-wide public email and private form recipient are edited in General → Legal & Contact. Structured social profiles were retired from General and Custom Page Contact. Optional profile links are authored as links in Rich Text, for example in Imprint. ContactMessage submissions are recorded independently of Publication-tracked public page content. This contract does not invent an extra Contact Page identity, public recipient or independent media storage.

The Legal Disclaimer component is likewise one existing Custom Page component referencing the current General-authored Legal sections. It does not create four or five separate public Pages or a required Footer. Actual public visibility still depends on the containing Page, component and LIVE state.



## General settings

[`PublicContentSetting::general()`](../app/Models/PublicContentSetting.php) is the existing fixed site-wide settings row. It owns site identity/favicon media, public contact email/visibility, the private Contact delivery recipient, inherited copyright and four legal section fields and a separate default media copyright notice. SMTP, DKIM, TLS, infrastructure credentials and mail relay secrets remain **runtime configuration**, not public editorial database fields. ContactMessage submissions and Admin account secrets are not another `PublicContentSetting` data source.

**Current Appearance has five optional paint families in this same tracked row:** Global Background (`background_*`), Title text (`header_name_*`), Menu Background (`menu_background_*`), Divider text/line paint (`header_divider_paint_*`) and Page Background (`page_background_*`). Each validates one Solid/Linear/Radial/Conic mode with the existing color values, 2–12 sorted color stops and mode-specific angle/center/repeat fields. Turning a family off stores `off:<mode>` in its existing mode column while preserving authored parameters, not a second Boolean table. Page alone may use active `transparent`. `frame_style` now exposes **Plain** or **Backing**; older `layered`/`continuous`/`contours` values are normalized on historical *reads*, not newly selectable designs.

The single [`PublicAppearance`](../app/Domain/Content/PublicAppearance.php) projection validates both Admin Working Preview and the authorized LIVE Public CSS/nonce values. General is the only global paint editor; a Gallery/Artwork Page may apply its existing separate presentation override, but this does not create another General row or a generic per-Page paint database. [Admin controls](admin/controls.md#public-appearance-controls) and [Public Appearance](public/site.md#global-public-appearance-surfaces) own exact editor/renderer semantics.



## Media

### `media_assets` and immutable originals

[`MediaAsset`](../app/Models/MediaAsset.php) owns the authoritative uploaded/migrated **original** with canonical private storage key, source MIME, byte length, SHA-256, availability state and editable ALT/credit/copyright metadata. An original can be reused by Artwork, Gallery Hero, Journal Cover/Gallery, Custom Page Image/Video, Rich Text and site identity. Such reuse is **not** copying the file or a guarantee of public delivery. The optional `file_creator`, `file_rights_holder`, `rights_usage_terms` and `license_inquiry_url` fields are editorial rights metadata, not proof of actual legal ownership.

The canonical [`MediaAssetEditorialService::delete()`](../app/Domain/Media/MediaAssetEditorialService.php) verifies allowed Working relationship detachments, locks/marks the Asset and variants as `deleted`, Audits a genuine mutation, and **queues every original/variant key in `publication_media_cleanups` inside that SQL transaction**. After commit, [`PublicationMediaCleanupService`](../app/Domain/Publication/PublicationMediaCleanupService.php) may delete physical bytes only if LIVE, retained historical snapshots and Working references no longer protect them, and only when key ownership is unambiguous. A file deletion failure does **not** erase the durable cleanup intent; a second no-op Delete does not create another success/Audit.

### `media_variants`

Variants are **immutable derivatives** of the original but can be required for public readiness: images use a canonical libvips **`public-v2`** WebP thumbnail; videos use an immutable FFmpeg **`video-poster-v1`** poster. [`MediaPreviewVariant`](../app/Domain/Media/MediaPreviewVariant.php) selects exactly one variant with the correct kind/MIME and an available private file of the recorded byte length. The prior regeneration middleware/on-request variant builder were **removed**. A missing required preview is an integrity or eligibility failure, **not** an invitation to regenerate it on public GET. The ordinary **Free storage** reclaim preserves registered originals and mandatory preview files while it releases eligible old recovery payloads and orphans.

### Canonical usage versus public entitlement

[`MediaReferenceQuery`](../app/Domain/Media/MediaReferenceQuery.php) is the central Working/retained-reference reader, covering Artwork primary/secondary, Journal Cover/Gallery, Rich Text, Gallery Hero, native Custom Page Image/Video and Layout descendants, favicon and other canonical consumers. Current `componentMediaIds(..., publishedOnly:true)` respects the **actual `layout` ancestor visibility**; the retired `grid` check was fixed in source. The same reader can deliberately include inactive Journal-template records or unpublished Working component references when evaluating **retention**, because those records still have meaningful saved media usage.

[`PublicMedia`](../app/Domain/Media/PublicMedia.php) is a **separate** eligibility owner; it checks real published LIVE consumers and media state before original/variant routes can deliver private bytes. Independent legitimate public references can authorize the same asset. The earlier mismatch for disabled Exhibition descriptions is corrected at `dev@430bcd9746a253ce75b577a668c4508b81aed6f8`: `PublicMedia::publishedJournalRichTextReferencesAsset()` requires `description_enabled=true` before an Exhibition Description can grant a public reference. Other legitimate independent public uses remain eligible. The [targeted OriginalAccess run](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7313191357) reported 8/8 on Testing `01eb191c1c02e24ac6f5d41ce2620518da9082ce`; this is historical positive regression evidence, not a newly executed integrated-Dev HTTP check. [Media reference and cleanup](architecture/media-reference-and-cleanup.md) owns the detailed negative/positive cases.

### Optional immutable rights artifacts

`media_rights_artifacts` and `media_rights_artifact_selections` are separate **opt-in** immutable rights-bearing file registry/selection records, not extra canonical originals or ordinary thumbnail variants. Preparation can stage a new validated copy through the one offline ExifTool writer; public delivery requires a **different enabled flag**, a corresponding Working/Checkpoint revision choice and matching Public media eligibility. They are **not included by changing `PublicationSnapshot::TABLES` into a 17th application table**; selection revisions have their own Publication semantics. Neither mere ExifTool installation nor generated metadata guarantees a platform-enforced training/scraping ban.

See the normative [Media](media.md), [Rights and Privacy](public/rights-privacy.md), [Publication](architecture/publication.md), and [Public Security](architecture/public-security-privacy-boundaries.md) contracts. SQL catalog shape, physical-byte integrity and deployed feature flags were **not** inspected in this Docs review.



## Admin notifications

`admin_notifications` stores persistent user-scoped admin inbox entries. It is deliberately separate from append-only audit history and from the project-owned ephemeral ticker feedback channel.

The durable identity is `(user_id, source_id)`: the recipient and the server-originated source event/condition together provide idempotency. Notification rows may carry bounded structured context for their severity/type, destination action and related entity/audit/publication identifiers, but they are not a second audit payload store.

`read_at` is persistent inbox state. Deletion and retention apply only to notification rows; they never delete related Activity/audit or Publication history. Pinned feed entries remain protected by the dashboard retention contract.

Persistent notifications are created by the central server-side admin notifier. Rendered Filament DOM/classes are not a persistence source.

See [ADMIN-NOTIFICATION-CONTRACT.md](admin/notifications.md).

## Audit, Undo and editorial checkpoints

`audit_events` is durable append-only forensic evidence for successful administrative mutations. Uncommitted events are the source of the current Activity view; `publication_checkpoint_events` links them to the Commit that closes that Activity generation. Committed Activities remain inspectable through Commit details and are no longer individually Undo-capable.

`admin_activity_ordering_projections` is the mutable grouping projection for ordering Activity. It stores the exact canonical `before_state` and `after_state` of one state-continuous ordering scope; `admin_activity_ordering_events` links immutable raw reorder audit events to that projection. Every projection is represented as one visible forensic Activity, including projections whose final order equals their starting order. Identity affects only Undo eligibility, not historical visibility.

`admin_action_receipts` stores bounded actor-scoped Undo roots. Snapshot-style receipts reference immutable content-addressed JSON through `snapshot_payload_id` rather than owning a duplicate payload copy.

`publication_checkpoints` stores permanent Commit metadata/lineage. `publication_checkpoint_events` associates every audit event from the closed Activity generation with that Commit. A checkpoint's `snapshot_available` flag states whether its restore payload remains retained. `publication_version_row_manifests` maps a retained checkpoint/table/row identity to `history_payloads`; the transparent `publication_version_rows` interface reconstructs the logical complete snapshot expected by Publication services.

`history_payloads` is the shared immutable payload store for both Publication row manifests and Undo snapshot receipts. Payload rows are collected only when no manifest or receipt still references them.

A persistent notification may reference an audit event for navigation/context, but notification read/delete/prune operations do not mutate audit history. Storage reclamation may delete Undo receipts and release older unprotected Publication snapshot manifests while preserving `audit_events`, Commit metadata, the current LIVE restore snapshot and the current Working restore/revert source.

## Operational metrics

Application-local operational metrics store bounded aggregate request/error/performance/admin-health data. Human visitor analytics remain canonical in Matomo. [The supporting relation dictionary](architecture/schema-evolution.md#source-derived-data-dictionary-history-admin-and-runtime) records the source-owned keys and field types for local metrics, directory, History, rights and Admin/runtime objects.

## Framework/runtime tables

Laravel user/session/cache/job tables support authenticated administration/runtime infrastructure. No pre-Laravel legacy user/password/session data is imported. The approved artist-curated Validation-derived target is a separate transfer subject: preserved historical actor IDs, protected auth credentials, editorial directories, private submissions and transient runtime state require explicit independently reviewed dispositions; see the [transfer matrix](migration/plan.md#required-transfer-matrix-review).

## Deletion rules

- Home cannot be deleted.
- Parent Site Nodes cannot be deleted while descendants remain.
- Journals cannot be deleted while owned entries remain.
- Canonical MediaAsset deletion is reference-aware: the single Domain transaction must remove/update affected usages and editorial content, then defer physical cleanup while any Working/LIVE/retained snapshot requires those bytes. A reference is not an unconditional refusal to delete.
- disabling a presentation feature does not silently detach/delete its retained data.
- Gallery detach is Artwork unassignment, not Artwork/Media deletion.
- destructive/publication operations are authorized/audited and go through canonical domain services.
- deleting/pruning a notification never deletes related Activity/audit or Publication history;
- explicit Storage reclamation may remove bounded Undo and older restore payload roots, but never Activity events or Publication checkpoint metadata.

## Forward schema and runtime provenance

**Source-only snapshot through `dev@572d52c9` (1 December 2026):** The repository contains forward migrations affecting both `public` Working and `committed` LIVE application tables. This statement does **not** establish that the migrations ran on any local Preview, Validation or Production database. Actual applied state, schema parity, existing artist data and rights artifact flags require independent operator-approved PostgreSQL/HTTP evidence. Do not retain earlier “not applied on Validation” declarations as if the application repo could know the live migration table.

Gallery `artwork_categories` owns current Artwork sort and add placement, Viewer and artwork-page enablement, edge and cyclic navigation, information arrangement and retained caption compatibility fields. Current Artwork information uses `artwork_information` JSON with an optional Artwork override. The November 18 layout migration **drops** `landscape_detail_enabled`, `landscape_detail_scale`, `portrait_detail_enabled`, `artwork_page_surface_mode` and `artwork_menu_surface_wide`; the November 19 Viewer migration drops `viewer_zoom_enabled` and `video_sound_enabled`, and the November 30 migration drops `artwork_divider`. These historical controls may occur in old checkpoint payloads, not in the current forward column contract. See the [presentation dictionary](architecture/schema-evolution.md#general-gallery-and-page-presentation-fields). `GalleryPresentation` and `GalleryEditorialService` define what persists and which changes are true no-ops; Gallery entries are not cloned into Home or Journal tables. The direct-source [Gallery/Artwork trace](architecture/artwork-gallery-publication.md) owns the publication readiness and actual Viewer sequence.

Important later forward changes include the native Home `is_home` identity, canonical Gallery Hero settings, flat Custom Page Layout and historical block conversion, nullable per-usage Journal Video control with its Journal default, independent Exhibition Description visibility, removal of `show_vernissage`, optional date-free Exhibition Vernissage text, and Artwork `description_enabled` default true. Their historical migration files remain **immutable source-era operations** and must not be changed merely to resemble the latest Models. Current [`PublicationSnapshot::TABLES`](../app/Domain/Publication/PublicationSnapshot.php) has **16 tracked application tables**, but their identities differ from the original 29 August 2026 16-table list (which still contained now-retired Home/CV stores). Explicit Media Rights artifact selection is an independent revision mechanism, not a silent 17th tracked application table.

The historical September backfill originally depended on the later mutable tracked set; the integrated repair freezes its own original 16 names and order. The [schema evolution trace](architecture/schema-evolution.md#historical-publication-migrations-and-the-mutable-backfill-dependency) records the historical failure, accepted correction and source-era projection evidence. Current-schema restore preserves exact stored row payloads; mismatched schemas require explicit compatibility and original hash verification. No universal restore guarantee or protected database migration is inferred.

## Migration boundary

Legacy artwork/Vita/Journal/media structures are migration inputs only.

Existing protected canonical state evolves through forward Laravel migrations. Source import is not rerun destructively against non-empty canonical data. Current forward canonicalization includes Journal Rich Text media normalization and Exhibition presentation/restore normalization; see [MIGRATION-INVARIANTS.md](migration/invariants.md).
