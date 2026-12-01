# Gallery and Artwork publication: readiness, public delivery and Undo

**Source-only review:** prior full trace at `dev@12dc2689152ccb010a22a51141a06483bad583bf` (1 December 2026); readiness projection, variant reader, Undo call site and authored regression follow-up rechecked at `dev@750f5154ccf0d9dec73e09d3d5a6ebf26c90f5e6`. Inspected [ArtworkPublicationService](../../app/Domain/Artwork/ArtworkPublicationService.php), [GalleryWorkspaceDataProjection](../../app/Filament/Pages/Concerns/GalleryWorkspaceDataProjection.php), [Gallery row actions](../../app/Filament/Pages/Concerns/GalleryWorkspaceArtworkActions.php), [Gallery batch actions](../../app/Filament/Pages/Concerns/GalleryWorkspaceBatchActions.php), [ArtworkEditorialService](../../app/Domain/Artwork/ArtworkEditorialService.php), [AdminLifecycleRegistry](../../app/Domain/Admin/AdminLifecycleRegistry.php), [PublicArtworkQuery](../../app/Domain/Artwork/PublicArtworkQuery.php) and [PublicArtworkController](../../app/Http/Controllers/PublicArtworkController.php). No PHP, PostgreSQL, HTTP or browser test was executed here.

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

## Current Undo-to-Publish source defect

The inverse for `artwork.unpublished` is `artwork.published`. [AdminUndoService::undo()](../../app/Domain/Admin/AdminUndoService.php) verifies the actor, receipt eligibility, state and Publication lock; [AdminLifecycleRegistry::applyInverse()](../../app/Domain/Admin/AdminLifecycleRegistry.php) then calls **`ArtworkEditorialService::publish()`**, not the normal Gallery publish owner.

Still present at `dev@750f5154`, `ArtworkEditorialService::publish()` calls **`ArtworkPublicationService::mediaReady(asset, altOverride)`** for a present primary Asset. But `ArtworkPublicationService` declares only **`readiness()` and `mediaReadinessProblem()`**, with **no `mediaReady()`**. Thus a source-level method-resolution error can occur before any intended inverse validation or state write. Older documentation claimed a merely stricter ALT/thumbnail rule and predicted certain successful Undo cases; those claims no longer match the source. Existing Integration test declarations also directly call the affected `ArtworkEditorialService::publish()` method; the source discrepancy is therefore not limited to the UI Undo entrypoint. This discrepancy was **not executed in PHP** here.

The correction belongs to a separately leased Dev worker: regular Gallery publish and Undo republish must share **one existing canonical readiness and publish owner**, while retaining receipt-state checks, `AdminUndoContext::withoutReceipts()`, state/Audit semantics, rollback and error feedback. No third UI-only readiness flag or separate media Undo mechanism. The full method-call analysis and test matrix are in [Import Boundaries](import-boundaries.md#current-artwork-undo-publish-call-site-defect).

## Isolated negative cases — not run

| Case | Expected source requirement or test goal |
| --- | --- |
| Image with Asset ALT and valid WebP thumbnail | Normal Publish ready; Undo must work after fixing missing method |
| Image with only Primary ALT override | Same readiness semantics as Asset ALT; no accidental stricter Undo |
| Video with valid Poster but no Image thumbnail | Normal Publish ready; Undo should use Video Poster policy |
| Missing/corrupt Image thumbnail or Video Poster | Normal Publish rejects, no fabricated file or success |
| Bulk with invalid media on later selected row | One outer transaction rolls back earlier writes/Audits |
| Nonarchived Working draft in Stage | Private in-memory preview, not a Public Gallery card |
| Standard Gallery with seven or more Artworks | Six initial cards, next-page chunk, full Viewer manifest only on demand |
| Same Gallery visible positions duplicate | Invariant error, not arbitrary fallback |
| Concurrent Media delete / Gallery hide / Artwork publish | Test interleavings before claiming safe row-lock serialization |
| Legacy CustomPageModule Gallery association without published Site Section | Check actual intended historical compatibility and Public route independently |
| Eligible `artwork.unpublished` receipt Undo | Fix removed `mediaReady()` reference, assert proper restored state, one Audit/Notification and receipt consumption |

[ArtworkPublicationTest](../../tests/Integration/Artwork/ArtworkPublicationTest.php) now additionally declares the projection's valid-preview, missing-ALT-with-thumbnail, ordinary missing-ALT-without-thumbnail, and missing-variant-bytes cases; these assertions were **read, not executed**. No Dev code, tests, CI, database or browser was altered by this Docs worker.
