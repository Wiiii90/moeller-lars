# Gallery and Artwork publication: readiness, public delivery and Undo

**Source-only review:** prior full trace at `dev@12dc2689152ccb010a22a51141a06483bad583bf` (1 December 2026); readiness projection, variant reader, Undo call site and authored regression follow-up rechecked at `dev@750f5154ccf0d9dec73e09d3d5a6ebf26c90f5e6`. Inspected [ArtworkPublicationService](../../app/Domain/Artwork/ArtworkPublicationService.php), [GalleryWorkspaceDataProjection](../../app/Filament/Pages/Concerns/GalleryWorkspaceDataProjection.php), [Gallery row actions](../../app/Filament/Pages/Concerns/GalleryWorkspaceArtworkActions.php), [Gallery batch actions](../../app/Filament/Pages/Concerns/GalleryWorkspaceBatchActions.php), [historical ArtworkEditorialService](https://github.com/Wiiii90/moeller-lars/blob/750f5154ccf0d9dec73e09d3d5a6ebf26c90f5e6/app/Domain/Artwork/ArtworkEditorialService.php), [AdminLifecycleRegistry](../../app/Domain/Admin/AdminLifecycleRegistry.php), [PublicArtworkQuery](../../app/Domain/Artwork/PublicArtworkQuery.php) and [PublicArtworkController](../../app/Http/Controllers/PublicArtworkController.php). No PHP, PostgreSQL, HTTP or browser test was executed here.

This descriptive trace does not replace the normative [Public Gallery](../public/site.md#gallery-delivery-and-loading), [Admin Dialogs](../admin/dialogs.md#gallery-artwork-editcreate-and-materials), [Activity and Undo](activity-undo-lifecycle.md), [Media](../media.md) or [Publication](publication.md) contracts.

## One current Gallery readiness and publish owner

The old `GalleryWorkspaceReadinessSupport` concern no longer exists. Current [GalleryWorkspaceDataProjection](../../app/Filament/Pages/Concerns/GalleryWorkspaceDataProjection.php) calls `ArtworkPublicationService::readiness(artwork, galleryPublished, includePreview: true)` once per loaded Artwork, reusing its returned `asset`, `preview`, `media_problem` and `publication_problem` to derive thumbnails, labels, `is_ready` and Preview eligibility. The loaded primary usage is evaluated once; the canonical variant reader is not called a second time just to project the thumbnail. With missing alternative text (ALT), the projection may still return a valid thumbnail while reporting the media/publication problem; ordinary readiness without `includePreview` skips that unnecessary preview lookup. Missing or truncated variant bytes still reject readiness. These are UI projections, not independent publication authorization. This reduces duplicate work **within one Artwork projection**, not all repeated database or storage access across a large Gallery. The actual Publish/submit gate separately reloads its source data. The actual row, Edit header and bulk Publish Actions call `ArtworkPublicationService::publish()`, which reloads Artwork, Gallery Site Section, Primary media and variants before applying its validation.

**Media readiness requirements:** nonempty title and slug, exactly one primary `ArtworkMedia` relation, an available supported visual MediaAsset, and nonblank ALT from either the Asset or the primary usage override. An Image requires exactly one suitable [MediaPreviewVariant::imageThumbnail()](../../app/Domain/Media/MediaPreviewVariant.php); a Video requires a **Video Poster**, not an Image thumbnail. The canonical preview reader checks its private bytes and recorded length rather than accepting an available database row alone. `isPublishable()` normally demands a published Gallery Site Section; a source-era `CustomPageModule` Gallery-association fallback is still present. That old module guard is not a license to invent a new Gallery editor or skip downstream public Site Section checks.

`ArtworkPublicationService::publish()` changes the state to `published`, retains an existing `published_at`, and records `artwork.published` Audit only when the former state differed. The readiness graph is read **before** its database transaction, without a complete row-locking chain across the Asset, Gallery and Artwork. That alone cannot prove serialization against concurrent Asset deletion or Gallery unpublication.

## Individual and selected batch actions

[GalleryWorkspaceArtworkActions::publishArtworkInGallery()](../../app/Filament/Pages/Concerns/GalleryWorkspaceArtworkActions.php) is reused by row and Edit header. Validation failures produce no false success; success feedback follows a genuine state change and refreshes the canonical projection. Unpublish delegates to `ArtworkPublicationService::unpublish()` and records `artwork.unpublished` only for a state change.

[GalleryWorkspaceBatchActions](../../app/Filament/Pages/Concerns/GalleryWorkspaceBatchActions.php) wraps all selected Publish/Unpublish rows in **one outer SQL transaction**, with each service's nested transaction on the same connection. A propagated validation error rolls back earlier rows and Audits from that batch. The single summary success notification counts only changed Artworks. This is different from selected Activity Undo, which uses **one transaction per eligible receipt**, permitting earlier successful receipts even when a later one is skipped.

Every editorial mutation remains Working until an explicit [Publication Commit](publication.md#explicit-commit); a Gallery Publish action alone does not publish LIVE.

## Public Gallery, detail Viewer and private Stage Preview

[PublicArtworkQuery::availablePresentationQuery()](../../app/Domain/Artwork/PublicArtworkQuery.php) requires exactly one Primary relation, an eligible available Image/Video, ALT, and—for Images—one available WebP thumbnail **row**. The Video branch does not explicitly check the Poster; nor does that SQL query prove the thumbnail file exists. This is a row-selection filter, **not** the complete file-byte readiness implemented by `ArtworkPublicationService::mediaReadinessProblem()`.

`publicQuery()` always demands `Artwork.state=published`, including when protected Preview reads Working. The ordinary Gallery also demands a published Site Section; Public GET/HEAD uses LIVE through [UseCommittedPublicState](../../app/Http/Middleware/UseCommittedPublicState.php). An unfinished Working draft is not silently made part of the ordinary public-like Gallery sequence. Instead, [StagedArtworkPreviewController](../../app/Http/Controllers/StagedArtworkPreviewController.php) shows New/Selected draft inputs and suitable media **in memory only** for an authenticated Stage token, without creating or publishing an Artwork.

Current Standard Gallery index uses **six server-rendered cards per batch** via `PublicArtworkQuery::categoryBatch()` with a lightweight full ID/position outline. [PublicArtworkController::categoryForSection()](../../app/Http/Controllers/PublicArtworkController.php) returns subsequent chunks on the same route through `gallery_page` and `X-Gallery-Chunk`. The **full Gallery Viewer list** is obtained on demand through `gallery_viewer=1` plus `X-Gallery-Viewer=1`. Conversely, the individual `PublicArtworkController::show()` detail route still supplies the complete eligible Gallery sequence to its own Viewer. Do not copy the full-detail sequence behavior onto the incremental index.

`assertUniquePositions()` rejects duplicate visible Artwork positions instead of silently sorting by unrelated ID. [GalleryPresentation](../../app/Domain/Artwork/GalleryPresentation.php) governs Manual/Newest, edge navigation, Artwork page enablement, Caption and rights, Layout fit, separators and surface overrides. Disabled Artwork-detail Pages redirect bookmarked URLs to the Gallery. [PublicMedia](../../app/Domain/Media/PublicMedia.php) separately authorizes public original/variant/rights assets by eligible LIVE references, not mere Working usage. The protected Stage Preview cannot authorize otherwise private originals for public delivery.

## Artwork Undo uses canonical publish

At `dev@430bcd97`, [AdminLifecycleRegistry::applyInverse()](../../app/Domain/Admin/AdminLifecycleRegistry.php) dispatches both `artwork.published` and `artwork.unpublished` to **ArtworkPublicationService**. The previously divergent `ArtworkEditorialService::publish()` and its invalid `mediaReady()` call have been removed from the current path; see the [historical defect trace](https://github.com/Wiiii90/moeller-lars/blob/750f5154ccf0d9dec73e09d3d5a6ebf26c90f5e6/app/Domain/Artwork/ArtworkEditorialService.php). Normal Gallery republish and Undo now use the same readiness gate, including verified Image Thumbnail / Video Poster and usage ALT override.

```mermaid
sequenceDiagram
    participant UI as Authorized Activity action
    participant U as AdminUndoService
    participant DB as PostgreSQL Working
    participant R as AdminLifecycleRegistry
    participant P as ArtworkPublicationService
    participant A as AdminAuditService
    UI->>U: undo(receiptId)
    U->>DB: Begin; Publication advisory lock; lock receipt and target
    U->>U: Verify eligibility, actor and expected after_state
    U->>R: applyInverse(target, artwork.published)
    R->>P: publish(Artwork)
    P->>DB: Reload Gallery, Primary asset and variants
    alt Canonical readiness satisfied
        P->>DB: Save published; preserve first publication timestamp
        P->>A: Record artwork.published within withoutReceipts
        P-->>U: Refreshed Artwork
        U->>U: Verify restored before_state
        U->>DB: Set undone_at; commit
        U-->>UI: Applied inverse
    else Validation, state or audit failure
        U->>DB: Rollback state, audit and receipt change
        U-->>UI: Error; no successful Undo
    end
```

This selected lifecycle inverse omits the separate atomic snapshot and ordering Undo paths. The canonical service checks readiness before its nested state/Audit transaction; its normal publish path does not by itself establish full multi-row serialization against concurrent Gallery/media changes. Undo holds the outer Publication and target/receipt locks and suppresses new receipts, then verifies the restored state before marking the receipt consumed. [Activity Undo](activity-undo-lifecycle.md) owns the full lock and notification contract. Source correction verified; no new execution or artist acceptance inferred.

## Isolated negative cases — not run

| Case | Expected source requirement or test goal |
| --- | --- |
| Image with Asset ALT and valid WebP thumbnail | Normal Publish and an eligible Undo use the same canonical gate |
| Image with only Primary ALT override | Same readiness semantics as Asset ALT; no accidental stricter Undo |
| Video with valid Poster but no Image thumbnail | Normal Publish ready; Undo should use Video Poster policy |
| Missing/corrupt Image thumbnail or Video Poster | Normal Publish rejects, no fabricated file or success |
| Bulk with invalid media on later selected row | One outer transaction rolls back earlier writes/Audits |
| Nonarchived Working draft in Stage | Private in-memory preview, not a Public Gallery card |
| Standard Gallery with seven or more Artworks | Six initial cards, next-page chunk, full Viewer manifest only on demand |
| Same Gallery visible positions duplicate | Invariant error, not arbitrary fallback |
| Concurrent Media delete / Gallery hide / Artwork publish | Test interleavings before claiming safe row-lock serialization |
| Legacy CustomPageModule Gallery association without published Site Section | Check actual intended historical compatibility and Public route independently |
| Eligible `artwork.unpublished` receipt Undo | Verify restored state, Audit/Notification and receipt consumption using the repaired canonical service |

[ArtworkPublicationTest](../../tests/Integration/Artwork/ArtworkPublicationTest.php) now includes `rejects publication for the precise missing readiness prerequisite without changing state or Activity`, `publishes a video only when its canonical poster is stored and keeps the image-thumbnail kind distinct` and `shares the verified preview with Gallery readiness without weakening the publication gate`. [GalleryPublicationTest](../../tests/Feature/Admin/Gallery/GalleryPublicationTest.php) contains `rolls back a batch publication when one selected artwork is not publishable` and no-op/batch notification cases. These integrated assertions are not a new execution of Dev or evidence that every receipt/concurrency case above was exercised. See [Org's accepted executable transfer](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7333527351).

The unused historical media editorial service was removed on the hotfix branch. Add and Upload share the same submission path, and the canonical Artwork sort planning is shared by creation and staged Gallery preview. Filtered Gallery rows are derived per request rather than duplicated in the Livewire payload.
