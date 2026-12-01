# Domain lifecycles: persisted state, guards and cross-domain effects

**Current source-only reconciliation:** `dev@a76840e2c63bfe4142e6efde7dcd9ad74392c2ba` (1 December 2026). The states below are explanatory projections of the active [Blog](../../app/Domain/Content/BlogEditorialService.php), [Exhibition](../../app/Domain/Content/ExhibitionEditorialService.php), [Artwork](../../app/Domain/Artwork/ArtworkPublicationService.php), [Site Section](../../app/Domain/Content/SiteSectionEditorialService.php), [Media](../../app/Domain/Media/MediaAssetEditorialService.php) and [Publication](../../app/Domain/Publication/PublicationVersionService.php) services. A diagram does **not** substitute for row-lock/transaction source inspection or a runtime test. It is not necessarily a complete enum of every source-era SQL value.

**Historical generated provenance:** [`lifecycles.json`](lifecycles.json) and [the generated Mermaid graphs](generated/lifecycles) were checked at `docs@8c9bd0a0` on **19 October 2026**, with PHP 8.3.33: **five models, 35 curated edges and six source files**. Their source-line anchors were valid for that checkout, **not rechecked or regenerated against the reviewed `dev`**. The diagrams here are independently source-reconciled narrative, not mislabeled new generated artifacts.

## 1. BlogPost: editorial states and scheduled eligibility

```mermaid
stateDiagram-v2
    [*] --> draft: create
    draft --> published: publish
    scheduled --> published: publish
    unpublished --> published: publish
    draft --> scheduled: schedule
    scheduled --> scheduled: reschedule
    unpublished --> scheduled: schedule
    published --> unpublished: unpublish
    draft --> archived: archive
    scheduled --> archived: archive
    published --> archived: archive
    unpublished --> archived: archive
    scheduled --> draft: restoreDraft
    unpublished --> draft: restoreDraft
    archived --> draft: restoreDraft
    draft --> deleted: delete
    unpublished --> deleted: delete
    archived --> deleted: delete
```

[`BlogEditorialService`](../../app/Domain/Content/BlogEditorialService.php) permits Publish from Draft/Scheduled/Unpublished, Schedule with a future timestamp from Draft/Scheduled/Unpublished, and refuses Delete while Published or Scheduled. Archive and Restore Draft retain their own guards. `deleted` is **row removal**, not a persisted Blog state. Existing Published Publish is a no-op; a generic `transition()` can return unchanged for an ineligible `onlyFrom` without throwing. **Scheduling the identical future instant currently lacks a semantic equality guard** and records Audit on the successful path even if the state remains the same. [Journal lifecycle](journal-content-lifecycle.md#blogpost-lifecycle-and-genuine-empty-body-semantics) owns that precise source discrepancy and its focused test.

The ordinary public read predicate is **not another state transition**: [`BlogPost::scopePubliclyVisible()`](../../app/Models/BlogPost.php) includes `published` with `published_at <= now()` or `scheduled` with `scheduled_at <= now()`. Reaching the deadline does not change the stored state or publish Working automatically. The Blog Journal Site Section must be published under the correct active template and the row must be in committed LIVE data.

A Blog body may be empty even while Published or Scheduled. Deleting its last embedded media token **does not silently Unpublish or deschedule it** in current `JournalEntryMediaService`; the older opposite claim is obsolete.

## 2. Exhibition: editorial state is independent of date precision

```mermaid
stateDiagram-v2
    [*] --> draft: createDraft
    draft --> published: publish if ready
    archived --> published: publish if ready
    published --> draft: unpublish
    draft --> archived: archive
    published --> archived: archive
    archived --> published: restore former published if ready
    archived --> draft: restore / readiness downgrade
    draft --> deleted: delete
    archived --> deleted: delete
```

[`ExhibitionEditorialService`](../../app/Domain/Content/ExhibitionEditorialService.php) checks valid date evidence, actual Map coordinates when enabled, and public media readiness before publishing. Unpublish stores **`draft`**, not an `unpublished` Exhibition enum. Archive stores `archived_from_state`; Restore from Archived can fall back to Draft rather than restore unsafe Public content. Published rows cannot be deleted without Unpublish. Already Published Publish remains a no-op.

The independent [`ExhibitionDate::temporalState()`](../../app/Domain/Content/ExhibitionDate.php) uses `YYYY`/`YYYY-MM`/`YYYY-MM-DD` ranges:

| Chronology | Derived display status |
| --- | --- |
| Missing Start | `unknown` |
| Today strictly before the earliest possible Start | `upcoming` |
| Today after the latest possible End, or after the single Start period | `past` |
| Today within possible range and both boundaries have day precision | `current` |
| Today within a partly imprecise range | `unknown`, **not** an invented current day |

Temporal status does not mutate Exhibition editorial state. A Published Exhibition can be Past; a Draft can be Upcoming. `vernissage_at` is an independent opening fact (full date/time or time-only `HH:mm`), and the public opening label does not automatically expire after that instant. Description, Gallery, Map, directory snapshots and individual Hide switches are **separate presentation axes**, owned by [Exhibition Editorial](../content/exhibitions.md) and [Journal Lifecycle](journal-content-lifecycle.md).

## 3. Artwork: canonical Publish and an incomplete Undo inverse

```mermaid
stateDiagram-v2
    draft --> published: ArtworkPublicationService publish
    published --> draft: unpublish
    published --> draft: primary media deleted
```

Gallery row/Edit/selected Actions call [`ArtworkPublicationService::publish()`](../../app/Domain/Artwork/ArtworkPublicationService.php). Canonical readiness requires one primary, suitable available Image/Video, effective ALT from Asset **or usage override**, one real WebP thumbnail for Image or valid Video Poster for Video, nonempty Artwork title/slug and a publishable Gallery context. Already Published does not record another `artwork.published` Audit. Gallery selected batches use one outer SQL transaction; a later validation failure rolls back the selected batch. Physical file presence is not implied by an Eloquent relation.

[`MediaAssetEditorialService`](../../app/Domain/Media/MediaAssetEditorialService.php) can detach a primary, unpublish its Artwork and remove Gallery presentation while retaining unrelated shared Assets. Media deletion does not itself commit LIVE.

**Current source defect distinct from the drawn state transition:** [`AdminLifecycleRegistry::applyInverse()`](../../app/Domain/Admin/AdminLifecycleRegistry.php) republish-Undo calls `ArtworkEditorialService::publish()`, which still references **undefined `ArtworkPublicationService::mediaReady()`** on the reviewed source. The active service has `readiness()` and `mediaReadinessProblem()`. Therefore the inverse is **not proven functional** by the normal Gallery arrow and can fail before its intended readiness check. The older documentation characterized this as a mere difference in ALT/thumbnail predicates, which is not the current immediate failure. The [Artwork publication trace](artwork-gallery-publication.md#current-undo-to-publish-source-defect) and [Import investigation](import-boundaries.md#current-artwork-undo-publish-call-site-defect) own the required Dev fix and isolated tests.

## 4. SiteSection and the protected Home Page

```mermaid
stateDiagram-v2
    hidden --> published: updatePlacement
    published --> hidden: updatePlacement except Home
```

[`SiteSectionEditorialService::updatePlacement()`](../../app/Domain/Content/SiteSectionEditorialService.php) owns state, parent and ordering changes. Ordinary Site Sections may change publication/placement through its guarded transaction; unchanged values must not create spurious Audit. A Page's `published` state in Working is **not** a LIVE Commit. A navigation-only Group Node and a content Page remain distinct `SiteSection` types.

**Home is now one protected Site Section, not an independent old HomePresentation store.** Its `is_home` identity fixes route `/`, published root state and nondeletability; it uses the standard Gallery, Journal or Custom Page template/editors, never the removed Under Construction or Skip Home redirect. Three orthogonal Home dimensions remain:

| Home dimension | Current owner | Independent meaning |
| --- | --- | --- |
| **Page type/template** | `SiteSection` and its native Gallery/Hero, Journal or Custom Page editors | Which content Page renders at `/`; no separate `home_presentation_settings` state |
| **Public site gate** | `SiteSection.public_site_gate` through `SiteSectionEditorialService` and `EnforcePublicSiteGate` | Only Home **Custom Page** may enable the gate; gated public content routes redirect to Home, but it does not invent a Skip target |
| **Navigation** | `SiteSection.show_in_navigation` only for Home | Whether the otherwise published Home Page is linked in Public Menu; independent of gate and content type |

The retired `HomePresentationSetting`, `HomeRoutingSettingsService` and `HomePresentationResolver` classes and `home_presentation_settings.skip_home`/`skip_target_section_id` options belong to historical source and migration records; they must not be redrawn as current routes or current Livewire Actions. The [native Page contract](../public/site.md) and [Page/Custom composition](ui-surfaces.md#native-page-hierarchy-and-custom-page-layout-placement) own detailed UI and Public routing.

## 5. MediaAsset: logical state versus physical bytes

```mermaid
stateDiagram-v2
    [*] --> available: ingest
    available --> deleted: canonical logical Delete
```

[`MediaIngestService`](../../app/Domain/Media/MediaIngestService.php) writes the original and canonical required preview before the catalog transaction, with compensating cleanup on a failed ingest. [`MediaAssetEditorialService::delete()`](../../app/Domain/Media/MediaAssetEditorialService.php) takes the Publication advisory lock, resolves/detaches supported Working references, marks the Asset and variants `deleted`, Audits one actual deletion, and **queues the original/variant keys in the durable outbox in the same SQL transaction**.

The post-transaction cleanup service separately verifies LIVE, retained historical snapshot, current Working state and exact storage-key ownership before deleting bytes. An immediate disk failure leaves the queued cleanup intent for later drain. A repeated Delete of an already deleted Asset does **not** create another success/Audit. The `MediaAsset.state` is not the existence of files on disk. Existing canonical thumbnail/poster files are **not** deleted by ordinary Free storage in anticipation of public request-time regeneration; that old runtime pipeline was removed. See [Media cleanup](media-reference-and-cleanup.md#logical-delete-and-the-durable-outbox).

Retained source-era database values, CHECK constraints and snapshot payloads may differ from these current workflow diagrams. [Schema Evolution](schema-evolution.md) owns migration history and future `pg_catalog` verification.

## 6. Working, LIVE and recoverable Publication history

Publication is not one boolean or one editorial state machine:

| Layer | State and mutation authority |
| --- | --- |
| **Working** | Canonical editable `public.*` application rows; pending changes are **derived** from a semantic Working-versus-LIVE comparison, not stored as a reliable global dirty flag |
| **LIVE** | `committed.*` rows and a new `PublicationCheckpoint` only after a genuine explicit Commit |
| **History** | Checkpoint parent/source lineage, schema/snapshot hash, available recoverable version payloads and shared history blobs; a retained checkpoint with `snapshot_available=false` is still historic but cannot be restored as Working |

```mermaid
flowchart TD
    W["Working edits"] -->|Restore eligible checkpoint| R["Working from historical version"]
    W -->|Revert artist-confirmed LIVE| V["Working from LIVE parent"]
    W -->|Reset| E["Working equals current LIVE"]
    R -->|Further edit| W
    V -->|Further edit| W
    R -->|Reset| E
    V -->|Reset| E
    W -->|Commit real semantic diff| C["New LIVE checkpoint"]
    R -->|Commit real semantic diff| C
    V -->|Commit real semantic diff| C
    E -->|Further edit| W
```

- **Restore (`stageVersion`):** the selected compatible historical snapshot replaces Working under the Publication advisory lock. Even if the target matches existing Working rows, the service can record a Restore context/Audit; an eventual zero-diff Commit does not fabricate a new checkpoint.
- **Revert (`stageRevertOfCurrent`):** the artist-confirmed LIVE checkpoint ID is carried to the Domain method. **Current LIVE and its parent are resolved and the confirmed ID compared under the same advisory lock before Working changes.** The previous claim that both were read only before locking is historical and was corrected on `dev`. Revert stages the parent in Working; it does not change LIVE until the subsequent real Commit.
- **Reset (`resetStagedChanges`):** restores Working from current LIVE if semantic Pending exists (including Media Rights selection) and clears staged context. With no difference it clears context without a Reset Audit.
- **Commit (`PublicationService::commit`):** recomputes semantic Pending under lock, preserves LIVE on null change and otherwise updates only changed/absent committed rows through ordered **DELETE/INSERT**, then records a new checkpoint/history and binds outstanding Audit/Undo receipts. It **does not TRUNCATE LIVE** in its current implementation. Physical Media cleanup happens outside the completed SQL transaction.

Restore/Reset/Revert may still rebuild **Working** via protected TRUNCATE/INSERT; this does not contradict Commit's MVCC-safe row-difference LIVE update. See [Publication architecture](publication.md), the [Working operation trace](publication-working-operations.md) and [Activity/Undo](activity-undo-lifecycle.md). Neither historical Mermaid nor this review constitutes a two-session race test.

## 7. Journal template switch: presentation, not row migration

[`SiteSectionEditorialService::updateJournalTemplate()`](../../app/Domain/Content/SiteSectionEditorialService.php) updates only a valid Journal Section's `JournalTemplate::Blog` or `JournalTemplate::Exhibitions`, preserving BlogPost and Exhibition rows. Unchanged template is a no-op; a changed template writes `site_section.journal_template_updated` Audit. [`JournalSettingsService::update()`](../../app/Domain/Content/JournalSettingsService.php) can combine this with title/navigation label/slug identity and redirect handling in one outer transaction. An independently authored navigation label is not automatically replaced by a name edit; see the [Pages identity boundary](ui-surfaces.md#pages-edit-title-navigation-label-and-true-no-op).

```mermaid
stateDiagram-v2
    state "Blog template" as B
    state "Exhibitions template" as E
    B --> E: updateJournalTemplate, keep both data families
    E --> B: updateJournalTemplate, keep both data families
    B --> B: same template, no-op
    E --> E: same template, no-op
```

The [Admin JournalWorkspace](../../app/Filament/Pages/JournalWorkspace.php) and [PublicSiteSectionController](../../app/Http/Controllers/PublicSiteSectionController.php) read the active template independently. A public Blog detail belonging to an inactive Blog template is not routed as a visible Exhibition; the saved Post still exists. Template switching does not implicitly synchronize an already open Livewire editor in another tab. The [Journal lifecycle](journal-content-lifecycle.md) owns individual entry eligibility, schedule, Viewer and media semantics.

**Unexecuted negative checks:** switch Blog→Exhibitions→Blog preserving IDs/body and ordering, reject inactive public Detail routes, no Audit for same template, preserve independent title/navigation labels, compare concurrent mounted editor target, and check Working versus LIVE read after a committed template change. [JournalSettingsAutosaveTest](../../tests/Feature/Admin/Journal/JournalSettingsAutosaveTest.php) is authored test source, not a result obtained here.

## Evidence and regeneration boundary

The five-model/35-edge source-pinned manifest above is **historical**; the newer Home, Publication and Journal dimensions are independently reviewed, not part of that generated count. The current [Architecture index](README.md) and [Completion Criteria](completion-criteria.md) distinguish source, authored assertions, isolated database tests and real browser/production acceptance. No native generator/check, GitHub Action, migration, branch transfer or runtime action has been executed.

The original generator can be rechecked only at an approved frozen-source Docs gate:

```sh
php scripts/generate-architecture-lifecycles.php --write
php scripts/generate-architecture-lifecycles.php --check
```

Rebuilding stale source positions in an active Dev workstream is not itself documentation completion; first validate that any retained generated graph has an actual reader use and remove obsolete duplicates rather than making them current by date alone.
