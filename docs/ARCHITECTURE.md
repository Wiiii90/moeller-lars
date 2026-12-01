# System architecture

This document explains **how the artist website works as a system**: which parts own state, how an edit travels into public delivery, and where concurrency, security and recovery boundaries sit. It is a design map for understanding or changing the application—not an inventory of classes or a collection of per-page UI requirements. Read the diagram and flows together; the linked contracts and source traces carry finer details.

**Source boundary:** the initial system map was authored against `dev@0200407133ce4696817271d2141fceaca82f8aff` (25 October 2026). Its central Home, structured components, Gallery delivery, Publication, Cleanup and current shared-control boundaries have been **reconciled by source inspection through `dev@232ef1af` (1 December 2026)**. This is still a design interpretation, **not** an executed browser/database test or verification of deployed configuration. The source-pinned generated route/class graphs in [architecture evidence](architecture/README.md) retain their older provenance.

## 1. What is the system and what is outside it?

The application is one Laravel 13 modular monolith (PHP 8.3+, Filament 5/Livewire for authenticated administration, Blade/Livewire navigation for public pages, PostgreSQL for editorial/publication data, private media storage and generated derivatives). The artist edits the same content that visitors eventually read, but **editing, publishing, previewing, navigating and delivering media are different operations with different permissions and sources of truth**.

The public site is server-rendered; Livewire may replace page documents and trigger page-scoped JavaScript initialization/disposal. It is not a separate browser-only application or separately deployed frontend.

```mermaid
flowchart TB
    Artist["Artist / editor"] --> Admin["Authenticated Filament / Livewire admin"]
    Visitor["Anonymous visitor"] --> Routes["Public routes / controllers"]
    Artist --> Preview["Authenticated Preview"]
    subgraph App["Laravel application — one deployment unit"]
        Admin --> Commands["Editorial domain services"]
        Commands --> Audit["Audit, Undo receipts, notifications"]
        Commands --> Working[("Working editorial schema")]
        Admin --> Publish["Publication / versioning / restore"]
        Working --> Publish
        Publish --> Live[("Committed public schema")]
        Routes --> ReadContext["Committed-read context"]
        ReadContext --> Live
        Preview --> DraftContext["Preview read context"]
        DraftContext --> Working
        Routes --> Present["Page and component renderers"]
        ReadContext --> Present
        DraftContext --> Present
        Present --> Eligible["Public media eligibility"]
        Eligible --> Media[("Canonical assets / immutable variants")]
        Admin --> Ingest["Storage ingest / derivatives"]
        Ingest --> Media
        Publish --> Cleanup["History-aware cleanup / reclaim"]
        Cleanup --> Media
    end
    App -.->|application / build contract| Platform["Separate server-platform: ingress, secrets, backups, deploy, Matomo hosting"]
```

**How to read the view:** arrows are conceptual ownership/data dependencies, *not* a statement that each arrow is a direct synchronous call. The logical Working/Committed boundary is backed by real PostgreSQL schemas (`public` and `committed`); binary originals/derivatives have their own lifetime. The platform is outside this repository: [runtime boundaries](architecture/application-runtime-boundaries.md), [release](operations/release.md), [server boundary](operations/server-boundary.md). The application is one deployable unit; boxes in the diagram are not separate microservices or Docker containers.

## 2. Domain composition and canonical ownership

The public information structure is rooted in `SiteSection`, whose typed domain identity determines routes and editorial presentation. The navigation tree is **not** the content store for every page. Its children and page contents are composed from the owning domains:

| Domain / identity | What it owns | Essential composition |
| --- | --- | --- |
| Site tree | Home, Gallery, Journal, Custom Page and non-public Navigation Nodes; hierarchy, slugs and ordering | `SiteSectionType`, `SiteSectionEditorialService`, `SiteNodeRoute`; public versus admin navigation derive different filtered projections |
| Home | **One protected, published root `SiteSection` at `/`**, with `is_home=true`; no independent Home store or Skip Home redirect | Its native Gallery (Standard/Hero Artworks), Journal (Blog/Exhibitions) or Custom Page template uses the corresponding standard workspace; `show_in_navigation` and Custom Page `public_site_gate` are independent |
| Gallery / Artwork | Gallery identity and published Artwork, ordering and primary media | `ArtworkCategory` is the historical Gallery persistence model; Artwork/media/eligibility do not collapse into a SiteSection row |
| Journal | One Journal section with one active Blog or Exhibitions template at a time | Switching template preserves inactive content rows; Exhibition state, cover/gallery/map and venue/organizer visibility have independent owners |
| Custom Page / components | **One ordered, stable-ID JSON component document**, including Text, Image/Video, Layout areas, Contact, Legal Disclaimer, embedded child Page components and Empty Space | Layout areas are native component placement, not old Image-child/List/Divider rows; Gallery/Hero/Journal embedded components link real child `SiteSection` Pages rather than creating duplicate editors or content stores |
| Reusable media | Original asset, references, variants, availability, public eligibility, rights and deletion protection | A saved media reference does **not** mean the asset is currently public or physically safe to delete |
| Publication / history | Working-to-committed promotion across **16 current tracked tables**, checkpoints, recovery, Audit/Undo receipts and rights selection | **Commit** performs MVCC-safe changed-row `DELETE/INSERT` under the Publication advisory lock; **Restore/Revert/Reset** may rebuild Working; Revert checks the confirmed LIVE ID and parent under the lock before staging |

The key design pattern is **composition without duplicate persistence/behavior owners**. An editor can arrange a Journal gallery, but media ingest still belongs to Storage and public delivery still passes eligibility. Gallery and Journal may share a viewer primitive while keeping distinct navigation scope. For exact persisted columns and relations, use [data model](DATA-MODEL.md); for product behavior, use [Public](public/site.md), [Admin](admin/ui.md), [Rich Text](content/rich-text.md), [Exhibition](content/exhibitions.md), and [Media](media.md).

## 3. The central transaction: edit → audit → publication → read

**Editing is not publication.** Filament actions select a domain service, validate semantic state, and persist a Working change with appropriate transaction/row locks. Audit and user feedback have their own contracts; a no-op or validation failure does not become a successful mutation. A separate artist Commit promotes the agreed state into the committed public projection.

```mermaid
sequenceDiagram
    actor Artist
    participant UI as Filament / Livewire
    participant Domain as Editorial domain
    participant Work as PostgreSQL Working
    participant Audit as Audit / Undo
    participant Pub as Publication / versions
    participant Live as PostgreSQL Committed
    participant Web as Public route / view
    participant Media as PublicMedia / bytes
    actor Visitor

    Artist->>UI: Change a page, artwork or Journal entry
    UI->>Domain: Validate and apply semantic command
    Domain->>Work: Transaction and relevant row locks
    alt Rejected or no change
        Domain-->>UI: Error or unchanged result
    else Actual mutation
        Domain->>Audit: Record domain change / recovery context
        Domain-->>UI: Updated Working state
    end
    Artist->>Pub: Commit pending changes
    Pub->>Work: Inspect/lock publication inputs
    alt Readiness fails or no meaningful change
        Pub-->>Artist: No publication promoted
    else Eligible commit
        Pub->>Pub: Version checkpoint and protect recovery roots
        Pub->>Live: Promote canonical rows/rights selections
        Pub-->>Artist: Committed version available
    end
    Visitor->>Web: Request page / media
    Web->>Live: Read authorized committed projection
    Web->>Media: Resolve actual public media eligibility
    Media-->>Web: Allowed immutable asset/variant or denial
    Web-->>Visitor: Render published content
```

**The important architectural decisions are the separations, not the number of call arrows.** `PublicationService::pendingSummary()` derives semantic Working/LIVE differences over 16 tracked tables and independently selected media-rights revisions. The normal public GET/HEAD is scoped by `CommittedRead` with a repeatable-read transaction, while authenticated Preview has a distinct Working read context and dedicated in-memory Stage projections for unsubmitted drafts. `PublicMedia::isPublicAsset()` checks actual media availability *and* appropriate published consumer references, including Page/template/feature visibility. The corrected Layout ancestor check is present in `MediaReferenceQuery`; **a different source-only concern** remains when a published Exhibition references media in a `description_enabled=false` hidden Description. Neither possible issue is an executed anonymous media GET. This is why “record exists”, “referenced”, “published” and “deliverable” cannot be one Boolean.

The diagram summarizes an end-to-end lifecycle; it does **not** claim the exact ordering or transaction nesting of every specialized domain's audit/callback path. Before modifying a particular writer, review [editorial mutations](architecture/editorial-mutation-paths.md), [publication/read model](architecture/publication.md), [working operations](architecture/publication-working-operations.md), [audit/Undo](architecture/activity-undo-lifecycle.md) and the normative [Publication and Activity contract](admin/activity-publication.md). Do not infer that an HTTP success, toast, audit event and committed public change are the same event.

### Recovery and concurrency make this a system, not a simple CRUD application

A restore or revert may target a prior checkpoint while other editorial changes occur. It must distinguish **which state the artist selected** from the latest persisted state; locks, snapshot identities, stale-action rejection and protected history roots matter. Publication checkpoints use retained immutable payload references; deleting an unused current row must not destroy media still needed by a restorable historical version. A rollback or Undo cannot blindly assume that an old public projection is still current.

Historical and concurrent behavior is traced in [Publication working operations](architecture/publication-working-operations.md), [activity/Undo lifecycle](architecture/activity-undo-lifecycle.md), [media reference/cleanup](architecture/media-reference-and-cleanup.md) and [migration invariants](migration/invariants.md). Tests must establish meaningful invariants, races and negative paths; cosmetic markup or pixel assertions do not establish this architecture.

## 4. Cross-feature orchestration: shared editors, media and public presentation

The largest integration risks are changes to **shared primitives with different consumers**:

| Change center | Cross-boundary consequences to inspect |
| --- | --- |
| `AdminRichText`, `RichTextDocument`, `SafeRichTextRenderer` | Journal, Home, Custom Page/CV, embedded media, link and formatting policy; editor representation and public sanitized output must agree |
| `MediaAssetSelect`, ingest, `MediaReferenceQuery`, `PublicMedia` | Storage references, Home media, Gallery Artwork, Journal cover/gallery, legal/favicons, preview permissions, quota and cleanup; sharing an asset must not clone it |
| `SiteSection`, public navigation and protected Home | Home is the native root Page, not an independent routing store; `show_in_navigation`, Custom Page public gate, Page types, nested navigation and Working/LIVE reads are distinct filters |
| `PublicAppearance`, shared layout, page components and browser navigation | Header/menu/divider/paper frame across Home, Gallery, Artwork, Journal and Custom Pages; single-page navigation must reinitialize/dispose media/viewers without duplicate listeners |
| Publication, notifications and audit | A persisted semantic mutation, recipient-scoped notification, reversible action and public commit are different operations; a fix in one affects others |
| Rights, thumbnail/poster integrity and historical media | Offline rights preparation creates selected immutable artifacts without mutating archived originals; mandatory canonical previews are not rebuilt on public GET or reclaimed as cheap derivatives; retained LIVE/history media roots govern physical deletion |

For an Exhibition example, an artist may edit organizer, venue, address, opening dates, cover, gallery and optional Map separately. The Journal's active template gates display, public publication gates entry visibility, `gallery_enabled` gates whether stored gallery media is publicly exposed, and Map and media loading may involve external services. A viewer opens a *scoped* image set; a video follows the shared inline playback owner rather than image navigation. This single page therefore crosses editorial state, publication, file eligibility, rendering, browser lifecycle and privacy.

For Home/Custom Page, the protected Home Page may use its **native Custom Page** structured document, while other Home templates use the same Gallery/Journal Page owners as ordinary routes. A Custom Page Layout embeds stable areas and links real child Pages; it is not the former standalone HomePresentation component store. The same canonical Rich Text/media IDs travel through different Public wrappers; a change to layout or modal geometry needs cross-consumer checks, not a second local CSS/persistence owner.

Use [cross-feature compositions](architecture/cross-feature-compositions.md) for additional traces and risk seams, [Journal lifecycle](architecture/journal-content-lifecycle.md), [Public page/document lifecycle](architecture/public-spa-lifecycle.md), [exhibition/map](architecture/exhibition-map.md), [structured content](architecture/structured-components.md), and [Public implementation](public/site.md). This is the **system integration map**; those documents provide detailed traces and evidence rather than alternate normative architectures.

## 5. Security, failure and ownership boundaries

| Boundary | Design implication |
| --- | --- |
| Anonymous public ↔ authenticated admin/Preview | Public routes/content/media are not a shortcut to draft state. Preview is an authorized different read context, not an unpublish operation. |
| Database ↔ filesystem/media | Ingest can finish before an Artwork transaction; failed Artwork validation must not leave an untracked physical file. Physical deletion is constrained by Working, committed and historical references. |
| Rich-text input ↔ rendered HTML | Shared validation/sanitization, safe protocols and Storage image references must agree across edit/render surfaces; Content Security Policy adds a separate browser load restriction. |
| Single server-rendered page ↔ Livewire document navigation | Shared header, document-level initialization and page-scoped disposers must not accumulate stale listeners; viewer/media navigation scope is content dependent. |
| Application repository ↔ server-platform | Release artifact, configuration contract and health are here; actual ingress, deployment, backups, runtime secrets and Matomo infrastructure are separately operated and require independent verification. |
| Versioned documentation ↔ runtime evidence | Code review, authored tests, executed tests, real browser behavior and artist acceptance are different evidence levels; a generated class graph is not a run-time execution trace. |

Useful deep owners: [Public security and privacy](architecture/public-security-privacy-boundaries.md), [rights and consent](public/rights-privacy.md), [media cleanup](architecture/media-reference-and-cleanup.md), [application/runtime boundary](architecture/application-runtime-boundaries.md), [release](operations/release.md), [testing](operations/testing.md).

## 6. Finding the right depth of information

Read **this document** for the system's design and cross-domain consequences. Continue from a **question**, not from a pile of generated diagrams:

| Question | Reference and authority |
| --- | --- |
| Which entities are persisted and how do they relate? | [Domain/data model](DATA-MODEL.md), [schema evolution evidence](architecture/schema-evolution.md) |
| What makes a page or media asset public? | [Public contract](public/site.md), [publication trace](architecture/publication.md), [media reference and cleanup](architecture/media-reference-and-cleanup.md) |
| How do Commit, Undo, Reset, Restore and Revert interact? | [Publication/Activity contract](admin/activity-publication.md), [recovery traces](architecture/publication-working-operations.md) |
| How are admin controls, dialogs and responsive surfaces actually shared? | [Admin design grammar](admin/ui.md), [control](admin/controls.md), [dialog](admin/dialogs.md), [table](admin/tables.md) |
| How do Home, Journal, Gallery and Custom content compose? | [Public contract](public/site.md), [structured components](architecture/structured-components.md), [journal lifecycle](architecture/journal-content-lifecycle.md) |
| Where do framework routes/classes/import relations really begin? | [Runtime entrypoints](architecture/runtime-entrypoints.md), [historical structural evidence catalog](architecture/README.md) |
| What is unverified, historic or waiting for actual testing? | [Completion and evidence matrix](architecture/completion-criteria.md), [Testing policy](operations/testing.md) |

The [architecture evidence index](architecture/README.md) separates curated explanatory traces from reproducible historical inventories. Its many data files and diagrams do **not** define a competing current design.
