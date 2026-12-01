# Testing Worker 2 — active preparation (2026-12-01)

- **Owner:** Testing Worker 2, lease 6, on `testing`.
- **Assignment:** Support Testing Worker 1 with a bounded independent slice: public media authorization, reference visibility and rights-related regression coverage. Worker 1 retains source synchronization, publication/migration and editor-control test ownership.
- **Starting Testing HEAD:** `af9624a5a7a3469a6df563bb691066c7d20880f8`; imported Dev snapshot `d370bd4a34d3d98d17019ee8f37b0aac540f83f0` as recorded by Worker 1.
- **Current work:** Inspect canonical public media owners and existing tests, consolidate meaningful missing cases and route production defects to Dev. No application changes, test execution, CI, deployment or integration before appropriate authorization.

## First reviewed slice

- Extended existing `tests/Feature/Public/Media/OriginalAccessTest.php` to exercise both direct image visibility and a published image within a hidden Layout, including the original, thumbnail, pre-Commit visibility and retained storage/reference. No new test file or fixture.
- **Dev 2 / media owner, source-confirmed:** `MediaReferenceQuery::componentMediaIds()` still recognizes `grid` instead of canonical `layout` (confirmed on Dev `1a4395e7d460c94b46fa727ed1a7e81aec3d592e`). A hidden Layout fails to suppress its published child's media delivery through `PublicMedia`. Preserve all references for Storage retention; public-only traversal must honor enclosing Layout visibility. The new Layout case is expected to fail until Dev corrects the owner.
- **Dev 1 / media owner, source-confirmed:** `PublicMedia::publishedJournalRichTextReferencesAsset()` selects Exhibition descriptions without `description_enabled`, despite the model's `hasDistinctPublicDescription()` visibility gate. Hidden descriptions can still authorize media. Added the Exhibition description case to the existing public original/variant visibility matrix; uses canonical Journal and Exhibition editorial services and verifies the stored Rich Text remains unchanged when disabled. Both known defects still present in inspected Dev `12dc2689152ccb010a22a51141a06483bad583bf`.
- No runtime tests executed; source inspection only. No application edits or source synchronization; Worker 1 owns synchronization.

- Embedded child Page review: component publication synchronizes its actual child Page state, but independently routed child Pages and enclosing Layout/parent visibility need a product-contract check before any additional negative assertion. Do not equate omission from a parent composition with route-level access denial without resolving that contract.
