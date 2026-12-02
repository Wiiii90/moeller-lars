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

## Artwork publication dependency boundary

At `dev@430bcd97`, both the Gallery Actions and [AdminLifecycleRegistry::applyInverse()](../../app/Domain/Admin/AdminLifecycleRegistry.php) use [ArtworkPublicationService](../../app/Domain/Artwork/ArtworkPublicationService.php) for Publish/Unpublish. The historical divergent `ArtworkEditorialService::publish()` path and undefined `mediaReady()` invocation at `dev@750f5154` are superseded, not a current unresolved defect. No parallel readiness owner is needed. The [Artwork publication contract](artwork-gallery-publication.md#artwork-undo-uses-canonical-publish) owns the current gate, Undo sequence and exact regression references; the [Activity Undo contract](activity-undo-lifecycle.md) owns receipt/lock/rollback semantics.

## Other source-derived boundaries

- `ArtworkPublicationService::isPublishable()` still considers a stored legacy `CustomPageModule` Gallery association as a fallback when a native published Gallery Site Section is missing. [PublicArtworkQuery](../../app/Domain/Artwork/PublicArtworkQuery.php) for ordinary Gallery routes independently requires a published Site Section. Clarify legacy compatibility before claiming a public authorization bypass.
- Canonical Publish evaluates its related media and Gallery state before its state/Audit transaction. A full multi-row `lockForUpdate` serialization with Media deletion and Section publication is not evident; test isolated concurrent sessions.
- Public SQL `availablePresentationQuery()` verifies the Image thumbnail **row** but not the recorded private byte count; Video row filtering does not explicitly test Poster. Actual Publish uses `MediaPreviewVariant` and real file-size checks. Test preview and public media behavior separately.
- [GalleryWorkspaceDataProjection](../../app/Filament/Pages/Concerns/GalleryWorkspaceDataProjection.php) is the current readiness projection owner. The former `GalleryWorkspaceReadinessSupport` concern was deleted, not another active gate.
- Gallery selected Publish is all-or-nothing under an outer SQL transaction; Activity selected Undo has individual transactions and skips stale receipts. Their notification cardinalities differ by design.

**Verified:** PHP call identifiers, canonical readiness method names, Gallery projection, inverse registration and current presentation filter. **Not run:** a PHP exception reproduction, tests, web request, PostgreSQL, old generator or browser. The current risk belongs to Dev/Testing; this Docs worker changes no application code.
