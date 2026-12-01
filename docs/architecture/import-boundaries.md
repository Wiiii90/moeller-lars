# Import boundaries and current Artwork Undo publication call sites

**Evidence boundary:** current PHP call sites inspected at `dev@12dc2689152ccb010a22a51141a06483bad583bf` (1 December 2026); separate [historical import inventory](generated/app-source-audit.json) pinned to `ca162bcd5e5bbaf50bc6bdb9c6bc01640269d027`. This is source evidence, **not** a new import generator or executed PHP/DB/browser result. The current [Artwork/Gallery publication trace](artwork-gallery-publication.md) owns the broader lifecycle.

## Historical application import-graph evidence

The old generator's directed source-import graph included a strongly connected component of `Domain/Admin`, `Domain/Artwork`, `Domain/Content`, `Domain/Media`, `Domain/Publication`, `Domain/Storage`, `Models` and `Routing`. The source-pinned **mutual import counts** below do not describe current runtime method calls or prove a dependency-injection loop:

| Historical reciprocal imports | A to B | B to A | Context |
| --- | ---: | ---: | --- |
| Admin / Content | 5 | 14 | Undo inverse and editorial Audit |
| Admin / Artwork | 2 | 7 | Artwork lifecycle and Audit |
| Admin / Publication | 3 | 1 | Publication/Audit/Undo |
| Artwork / Media | 8 | 1 | Ingest, readiness, cleanup |
| Content / Media | 7 | 13 | Public media, rendering, references |
| Content / Models | 53 | 10 | Editorial/Model normalization |
| Media / Publication | 2 | 2 | File cleanup/snapshot protection |
| Content / Routing | 4 | 1 | Home/SiteNodeRoute |

Do not silently regenerate or relabel the old [JSON graph](generated/app-source-audit.json) as current without the separate native frozen-source Docs gate.

## Current Artwork Undo publish call-site defect

Two actual Artwork publication paths exist, but the Undo inverse calls a **removed method**:

1. Gallery row, Edit header and batch Actions use [ArtworkPublicationService::publish()](../../app/Domain/Artwork/ArtworkPublicationService.php). `readiness(Artwork,bool)` / `mediaReadinessProblem(MediaAsset,?string)` accept either Asset ALT or Primary ALT override and require a verified WebP **Image Thumbnail** for Image or **Video Poster** for Video, including correct private file bytes. Title/slug, one Primary, valid MIME and Gallery state are also required.
2. [AdminUndoService::undo()](../../app/Domain/Admin/AdminUndoService.php) routes `artwork.unpublished` through [AdminLifecycleRegistry::applyInverse()](../../app/Domain/Admin/AdminLifecycleRegistry.php) to [ArtworkEditorialService::publish()](../../app/Domain/Artwork/ArtworkEditorialService.php). This calls **`ArtworkPublicationService::mediaReady($mediaAsset,$altOverride)`**, which **is not defined** in the current `ArtworkPublicationService`. That class instead provides `mediaReadinessProblem()` and `readiness()`.

When a Primary Asset exists, PHP attempts the missing method before the intended validation or mutation. This is a **source-level unsupported method call**, more immediate than the older historical finding of different ALT/thumbnail predicates. A thrown error should roll back the enclosing Undo transaction, but actual framework response, receipt retention, Audit and user-visible feedback require runtime tests. The original matrix that claimed a successful Asset-ALT Undo and merely stricter Video/override-ALT Undo predates this refactor and **cannot be asserted as current behavior**.

### Negative and positive cases for canonical publish readiness

Assume a title/slug, one valid Primary Asset, a publishable Gallery and a current eligible receipt where appropriate.

| Primary media | Normal Gallery Publish | Current Undo inverse | Required fixed behavior |
| --- | --- | --- | --- |
| Image, Asset ALT, valid WebP | Allowed | Invokes **missing method** | Re-publish succeeds, receipt consumed once |
| Image, ALT override only, valid WebP | Allowed | Same missing method | Same accepted ALT rule as normal Publish |
| Video, valid ALT and **Video Poster** | Allowed | Same missing method | Poster is valid; Image thumbnail not required |
| Video without Poster | Rejected | Same missing method with Asset | Both paths reject cleanly after fix |
| Image with no valid/correct-sized WebP | Rejected | Same missing method with Asset | Both reject and preserve old state/receipt |
| Unsupported MIME or no ALT | Rejected | Same missing method when Asset present | Domain validation, no success |
| No valid Primary or stale receipt | Rejected or missing target | Earlier eligibility guards may reject | No wrong-target write, no new receipt |
| Already published/no-op | No new Publish Audit | Not a valid Undo case without expected state | No duplicate feedback or event |

A Dev-owned correction must reuse the **single canonical publication readiness** rather than preserve an undefined method, add another heuristic, or retrofit history-only additional-media Undo. It must keep Publication advisory lock before receipt row lock, domain rollback, `withoutReceipts()`, one Audit change and expected state semantics.

## Other source-derived boundaries

- `ArtworkPublicationService::isPublishable()` still considers a stored legacy `CustomPageModule` Gallery association as a fallback when a native published Gallery Site Section is missing. [PublicArtworkQuery](../../app/Domain/Artwork/PublicArtworkQuery.php) for ordinary Gallery routes independently requires a published Site Section. Clarify legacy compatibility before claiming a public authorization bypass.
- Canonical Publish evaluates its related media and Gallery state before its state/Audit transaction. A full multi-row `lockForUpdate` serialization with Media deletion and Section publication is not evident; test isolated concurrent sessions.
- Public SQL `availablePresentationQuery()` verifies the Image thumbnail **row** but not the recorded private byte count; Video row filtering does not explicitly test Poster. Actual Publish uses `MediaPreviewVariant` and real file-size checks. Test preview and public media behavior separately.
- [GalleryWorkspaceDataProjection](../../app/Filament/Pages/Concerns/GalleryWorkspaceDataProjection.php) is the current readiness projection owner. The former `GalleryWorkspaceReadinessSupport` concern was deleted, not another active gate.
- Gallery selected Publish is all-or-nothing under an outer SQL transaction; Activity selected Undo has individual transactions and skips stale receipts. Their notification cardinalities differ by design.

**Verified:** PHP call identifiers, canonical readiness method names, Gallery projection, inverse registration and current presentation filter. **Not run:** a PHP exception reproduction, tests, web request, PostgreSQL, old generator or browser. The current risk belongs to Dev/Testing; this Docs worker changes no application code.
