# System architecture

This document explains **how the artist website works as a system**: which parts own state, how an edit travels into public delivery, and where concurrency, security and recovery boundaries sit. It is a design map for understanding or changing the application—not an inventory of classes or a collection of per-page UI requirements. Read the diagram and flows together; the linked contracts and source traces carry finer details.

**Integrated qualification boundary:** The owner-approved executable Testing transfer is `dev@430bcd9746a253ce75b577a668c4508b81aed6f8`; [Issue #34 integration handoff](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7333527351) identifies accepted Testing `ed34649e2b7587382b6aecba1d8f61f917d2354c`, run `46797333202`, artifact `15563894416`, and the separately verified path-filtered transfer. The last WebKit case passed on Testing; the integrated Dev tree was not itself requalified. This Docs pass reconciles the architecture against that integrated application source, not a new successful release or recovery rehearsal.

**Source boundary:** the initial system map was authored against `dev@0200407133ce4696817271d2141fceaca82f8aff` (25 October 2026). Its central Home, structured components, Gallery delivery, Publication, Cleanup and current shared-control boundaries have been **reconciled against the frozen `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283` application (1 December 2026)**. This is still a design interpretation, **not** an executed browser/database test or verification of deployed configuration. The C4 context, container and component views describe the frozen source contract, not installed topology. Source-pinned generated graphs in [architecture evidence](architecture/README.md) have independent provenance; not all have been refreshed or natively verified.

## 1. What is the system and what is outside it?

The application is one Laravel 13 modular monolith (PHP 8.3+, Filament 5/Livewire for authenticated administration, Blade/Livewire navigation for public pages, PostgreSQL for editorial/publication data, private media storage and generated derivatives). The artist edits the same content that visitors eventually read, but **editing, publishing, previewing, navigating and delivering media are different operations with different permissions and sources of truth**.

The public site is server-rendered; Livewire may replace page documents and trigger page-scoped JavaScript initialization/disposal. It is not a separate browser-only application or separately deployed frontend.

### Interface motion

Project-owned interface animations and transitions use the same authored
behavior in Admin, Sign in, the embedded Preview and Public. Do not silently
disable them based on the browser's reduced-motion preference or replace
them with static effects. Keep motion restrained and bound it to the actual
interaction or loading lifecycle. This is not a change to content-video
autoplay or system contrast colors. Filament's pinned theme otherwise
clamps animation and transition durations across the whole Admin document,
including the custom Sign in overlay. The reviewed
[Filament motion patch](../scripts/patch-filament-motion.php) removes that
override and Filament's other interface-motion gates from its original
assets before Composer publishes them. Local Preview and release images
both serve those published assets.

When a motion regression is reported, check the exact built view with the
browser's reduced-motion preference enabled as well as the default. Exercise
the real trigger and verify that the rendered result changes across frames.
A running animation in developer tools or a passing test in an isolated
fixture is not evidence that the effect is visible in the affected view.

### System context (C4 level 1)

The system boundary is the artist website and its administration. People and separately operated services remain outside this boundary.

```mermaid
flowchart LR
    Visitor["Person: website visitor"]
    Artist["Person: artist / authorized editor"]
    Operator["Person: release operator"]
    Site["Software system: artist website and administration<br/>Edit, preview, publish and deliver content"]
    Platform["External system: server platform<br/>HTTPS ingress, runtime, recovery"]
    Geo["External service: Nominatim<br/>Structured address geocoding"]
    Map["External service: map tiles<br/>OpenStreetMap"]
    Analytics["External system: Matomo<br/>Optional tracking and reports"]
    Mail["External service: configured mail transport"]
    Visitor -->|"HTTPS: browse, media, Contact"| Site
    Artist -->|"HTTPS: authenticated edit, Preview, Commit"| Site
    Operator -->|"Approve and operate releases"| Platform
    Platform -->|"Host exact release; provide persistence and ingress"| Site
    Site -->|"Server-side location lookup when needed"| Geo
    Visitor -. "Browser loads tiles when an enabled map opens" .-> Map
    Site -->|"Send optional Contact / account-recovery mail"| Mail
    Visitor -. "Browser tracking if enabled" .-> Analytics
    Site -. "Admin reporting API if enabled" .-> Analytics
```

Arrows describe meaningful uses, not successful delivery or permission. Tracking, reporting, map exposure and mail have their own enablement/configuration and privacy contracts; no claim that any optional integration is active. The server platform owns concrete hosts, ingress, runtime configuration and backups, not application content behavior. See [server boundary](operations/server-boundary.md), [public security and privacy](architecture/public-security-privacy-boundaries.md), [Analytics](operations/analytics.md) and [Exhibition Map](architecture/exhibition-map.md).

### Container view (C4 level 2)

A C4 container is an independently running application or data store, **not necessarily a Docker container**. The PHP web process, optional offline worker and data stores below form one application system; they do not imply independently versioned services or independently owned databases.

```mermaid
flowchart TB
    Browser["Visitor or editor browser<br/>Server-rendered HTML, CSS, JS / Livewire"]
    Ingress["Platform HTTPS ingress<br/>Outside application boundary"]
    subgraph System["Artist website — application system"]
        Web["Web application<br/>Apache + PHP / Laravel<br/>Public, Preview and Admin"]
        Worker["Optional rights-preparation process<br/>Laravel database queue worker"]
        DB[("PostgreSQL 17<br/>Working, Committed, history,<br/>operational state and queue")]
        Files[("Private persistent filesystem<br/>Originals, canonical previews,<br/>immutable rights revisions")]
        Web -->|"SQL: edits, reads, history, jobs"| DB
        Web -->|"Authorized ingest / X-Sendfile / cleanup"| Files
        Worker -->|"Claim media-rights jobs;<br/>prepare Working selections"| DB
        Worker -->|"Read originals; stage immutable copies"| Files
    end
    Browser -->|"HTTPS"| Ingress
    Ingress -->|"HTTP to application port 8080"| Web
    Web -. "Configured geocoding / mail / reporting" .-> External["External service interfaces"]
    Browser -. "Optional tracking / map tiles" .-> External
```

The [Dockerfile](../Dockerfile), [Apache configuration](../docker/apache-vhost.conf), [Compose definition](../compose.yaml), [filesystem configuration](../config/filesystems.php) and [database queue configuration](../config/queue.php) establish these application boundaries. The same release source contains both the HTTP application and offline rights jobs; the local Preview profile explicitly runs the queue worker as a separate process/container with shared database and private media storage. The production worker topology and activation remain separately operated facts, not inferred from that local profile. Working and Committed are separate schemas **in the same database**, not two container nodes. The browser receives assets and Blade/Livewire documents from the web application; it is not an independent SPA backend. See the [deployment and runtime view](architecture/application-runtime-boundaries.md#build-image-persistent-state-and-deliberate-migration) for environment-specific guarantees.

### Web application components (C4 level 3)

Within the web application, group code by behavioral responsibility and interface rather than every PHP namespace or method. The system uses the following source-grounded collaboration boundaries.

```mermaid
flowchart TB
    Admin["Authenticated Filament / Livewire Admin"]
    Visitor["Public HTTP / protected Preview"]
    subgraph Web["Laravel web application"]
        Entry["Routes, middleware, auth and controllers"]
        Editor["Native Page, Artwork, Journal and Media editors"]
        Commands["Editorial domain services<br/>Validation, transactions and actual mutations"]
        Audit["Activity, Undo and Notifications<br/>Audit / receipts / recipient feedback"]
        Pub["Publication and recovery<br/>Commit, versioning, Restore / Revert / Reset"]
        Read["Scoped public or Working reads<br/>CommittedRead / Preview"]
        Present["Page, component and Rich Text projections"]
        Media["Media reference, eligibility, ingest and delivery<br/>PublicMedia / MediaIngestService"]
        Cleanup["History-aware media cleanup<br/>PublicationMediaCleanupService"]
        Entry --> Editor
        Entry --> Read
        Editor --> Commands
        Editor -->|"Explicit feedback"| Audit
        Commands -->|"Actual changes"| Audit
        Commands --> Media
        Editor -->|"Explicit Commit / recovery"| Pub
        Audit -->|"Eligible receipt inverse"| Commands
        Audit -->|"Undo lock boundary"| Pub
        Pub --> Cleanup
        Read --> Present
        Read --> Media
        Present -->|"Resolve authorized references"| Media
    end
    DB[("PostgreSQL: Working / Committed / history / operational state")]
    FS[("Private originals and derivatives")]
    Admin --> Entry
    Visitor --> Entry
    Commands --> DB
    Audit --> DB
    Pub --> DB
    Read --> DB
    Media --> DB
    Media --> FS
    Cleanup --> DB
    Cleanup --> FS
```

The component view expresses responsibility and allowed collaboration, not exact runtime call direction, class inheritance or separate deployable modules. In particular, Undo shares the Publication lock without becoming a Commit; the diagram's shared lock edge does not imply a call to `PublicationService::commit()`. The [publication sequences](architecture/publication.md), [Activity/Undo](architecture/activity-undo-lifecycle.md), [notification transport](architecture/admin-notification-transport.md) and [curated method graph](architecture/admin-publication-calls.md) provide precise ordering. [Data Model](DATA-MODEL.md) owns logical entities and the separately qualified physical SQL model. [Structured Components](architecture/structured-components.md) and other domain-level views explain class/identity constraints.

## 2. Domain composition and canonical ownership

The public information structure is rooted in `SiteSection`, whose typed domain identity determines routes and editorial presentation. The navigation tree is **not** the content store for every page. Its children and page contents are composed from the owning domains:

| Domain / identity | What it owns | Essential composition |
| --- | --- | --- |
| Site tree | Gallery, Journal, Custom Page and navigation-only Group Nodes; hierarchy, slugs and ordering; Home is a protected identity | `SiteSectionType`, `SiteSectionEditorialService`, `SiteNodeRoute`; public versus admin navigation derive different filtered projections |
| Home | **One protected, published root `SiteSection` at `/`**, with `is_home=true`; no independent Home store or Skip Home redirect | Its native Gallery (Standard/Hero Artworks), Journal (Blog/Exhibitions) or Custom Page template uses the corresponding standard workspace; `show_in_navigation` and Custom Page `public_site_gate` are independent |
| Gallery / Artwork | Standard Gallery collection and published Artwork, ordering and primary media; Hero Artworks settings | `ArtworkCategory` owns the Standard Gallery collection; Hero Artworks selects existing media/Artwork through its own settings. Neither Artwork nor media eligibility collapses into a SiteSection row |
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

**The important architectural decisions are the separations, not the number of call arrows.** `PublicationService::pendingSummary()` derives semantic Working/LIVE differences over 16 tracked tables and independently selected media-rights revisions. The normal public GET/HEAD is scoped by `CommittedRead` with a repeatable-read transaction, while authenticated Preview has a distinct Working read context and dedicated in-memory Stage projections for unsubmitted drafts. `PublicMedia::isPublicAsset()` checks actual media availability *and* appropriate published consumer references, including Page/template/feature visibility. The Layout ancestor guard and the Exhibition `description_enabled` filter now both participate in public media eligibility at `dev@430bcd9746a253ce75b577a668c4508b81aed6f8`. The latter correction does not change the separate Journal public-readiness validation of stored Description Rich Text. See [public security boundaries](architecture/public-security-privacy-boundaries.md) for the residual policy distinction. The former retired Home Contact preflight path is also absent from the integrated controller. These are source corrections, not new HTTP execution by Docs. This is why “record exists”, “referenced”, “published” and “deliverable” cannot be one Boolean.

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
| Database ↔ filesystem/media | Ingest can finish before an Artwork transaction; rejected or abandoned staged media need reference-aware cleanup rather than an assumed filesystem rollback. Physical deletion is constrained by Working, committed and historical references. |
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
