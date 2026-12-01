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

- Embedded child Page review: `CustomPageComponentPageService::synchronize()` maps the component's own publication toggle to the native child Page state; `SitePreviewContext::constrainSectionQuery()` checks that state and `PublicNavigationService` excludes embedded identities from menu items. Existing ordinary-child contract explicitly permits published children of hidden parents. Extended the public media matrix with a structured cover of a published Blog entry, using the canonical component publication toggle and retaining the child entry and usage when the component is hidden. No speculative parent-visibility denial: whether a published embedded component must become inaccessible through its independent route when only its owner or enclosing Layout is hidden remains unresolved; do not broaden ordinary child-page semantics. No runtime execution.

## Shared reference and Hero delivery slice

- Extended the existing `OriginalAccessTest.php` matrix with a direct Storage member in a published Manual Hero and a shared Custom Page/Hero image. A disabled member or inactive Manual profile must not authorize delivery; hiding just the Custom Page must not revoke a second active Hero reference. The tests preserve existing stored membership, original and thumbnail, and the Working/Committed boundary. Reused the canonical Hero settings and Dummy Gallery services; no duplicate domain selection/weight tests or new fixture owners.
- Reviewed Dev `896bb86460241bf13edc44bc1f97dfd561b5a4e9`: both prior source-confirmed visibility gaps remain. Hero uses the resolver's actual group for direct media authorization; inactive Dummy references are retained through `MediaReferenceQuery`. Runtime execution remains outstanding.
- Next bounded slice: check the rights-delivery flag/revision authorization and existing selected-artifact tests for missing negative cases, including historical or wrong revisions and private media.

## Revision-aware delivery slice

- Reviewed the existing `MediaRightsPublicationSelectionsTest`, `MediaRightsWorkingPreparationTest`, `MediaRightsArtifactRevisionTest` and `ArtworkDetailImageDeliveryTest` ownership. Expanded the latter, rather than adding a parallel file or repeating checkpoint/queue/metadata tests: stage a second actual revision pair in Working, deny its public URLs before Commit, verify original and thumbnail X-Sendfile/ETag identity and protected Preview, deny historical URLs after Commit while retaining old files, then hide the Gallery and deny the still-selected current pair. Source bytes remain unchanged. The local fixture closure creates synthetic artifact bytes; it does not claim real ExifTool or ingress validation.
- No production edits or test execution. Existing rights flags remain unchanged outside the test. Next: reconcile security header/robots/TDM coverage and any remaining directly affected media lifecycle tests without duplicating existing cases.

## Rights reservation HTTP boundary

- Converted the existing `RightsReservationTest.php` cases from direct controller calls to actual `/.well-known/tdmrep.json` and `/robots.txt` HTTP requests. TDM exact JSON, content type and response header; training crawler rules, conventional search and Preview exclusion. Existing `SeoRoutesTest` keeps sitemap/robots canonical URL checks; no new parallel tests.
- Added real selected original/thumbnail response TDM and nosniff assertions to `ArtworkDetailImageDeliveryTest.php`, plus protected Preview noindex and absence of public TDM header. Existing `SecurityHeadersTest` owns the independent middleware policy and CSP cases. No ingress/X-Sendfile or crawler behavior claimed verified.
- **Additional SEO finding for Dev 1 / Testing 1:** `PublicSeoController::sitemap()` on Dev `ebfabf003e76776a587cfd91840e2515561369b9` still selects Blog `slug` and emits slug-based entry paths, although canonical entries now use numeric IDs and new entries have null slugs. Existing `SeoRoutesTest` checks Journal section paths, not entry paths. Coordinate this with Worker 1's numeric routing slice rather than duplicate its ownership. No SEO production changes.
- Next: check remaining test fixtures and existing source-drift issues in owned public media cases; no further speculative tests or overlapping Storage retention/Publication suites.

## Reconciliation after Dev Layout fix

- Testing imported Dev `ebfabf003e76776a587cfd91840e2515561369b9` under Worker 1. Canonical `layout` traversal is now fixed in the imported `MediaReferenceQuery`; the previous Layout finding moves to source-fixed / runtime unverified. Dev's overlapping `OriginalAccessTest` was intentionally not copied as a separate case. Preserved its additional direct reference-reader assertions in the existing matrix: all-reference includes the image and published-only excludes it. Existing root/hidden Layout, protected Preview, retained variant, and cross-owner tests remain.
- Reviewed the Exhibition partial update path, visual Rich Text image identity, Blog structured cover readiness, Hero member eligibility and rights artifact revision identity against imported owners. Removed obsolete `show_on_home` from Artwork detail fixture and retained the actual canonical Gallery section returned by `testGallerySection()` for hiding. The selected artifact revision tests remain synthetic HTTP fixtures.
- Dev `59eb3534cbad2cd56a4b5eb3b9e33b81ddba124f` still omits `description_enabled` in public Exhibition Rich Text media authorization. No additional application fix or overlapping test created here.
- Owned scope is ready for final source-parity reconciliation and isolated runtime qualification; further test additions require a specific uncovered change or failure, not speculative expansion. No runtime execution, CI or deployment.

## Site Icon HTTP boundary and scope handoff

- Reviewed Dev `455412602999551fbea49404db6d78f7150b2f18` against imported `59eb3534cbad2cd56a4b5eb3b9e33b81ddba124f`: General Appearance geometry/paint changes and canonical Storage usage consolidation remain Worker 1's slice. Worker 1 has incorporated the previously reported numeric Blog sitemap gap in `SeoRoutesTest`; do not duplicate it.
- Added only the uncovered Site Icon reference lifetime to the existing `OriginalAccessTest.php` dataset, using `AdminSettingsService::updatePublicContent` with the canonical General settings. It checks original/thumbnail authorization through selection, Commit, removal, and the next Commit, plus protected Preview. Unlike hiding a component, removing the sole Site Icon reference leaves no Working reference; files remain present. Admin selection/validation/no-op coverage already belongs to `GeneralFaviconTest`; history cleanup belongs to `PublicationMediaRetentionTest`. No duplicate test files or fixture owners.
- Next: final source-parity reconciliation and isolated runtime qualification, or a specific newly changed uncovered behavior. No PHP/browser execution, CI or deployment.

## Independent delivery flag HTTP check

- Reviewed the five Dev commits through `a76840e2c63bfe4142e6efde7dcd9ad74392c2ba`: date picker, catalog, appearance and hierarchy changes do not introduce a new public media owner. Prior Exhibition description visibility and Blog sitemap gaps remain in that source. Worker 1 owns the latter regression.
- Existing selection tests establish the independent preparation/delivery flags at service level. Extended the same `ArtworkDetailImageDeliveryTest.php` fixture only at the uncovered HTTP boundary: with a committed prepared pair and delivery temporarily disabled inside the test, public markup uses the legacy thumbnail URL, original and thumbnail serve original source paths/checksums, revision URLs return 404, and the authorized Working Preview still serves its prepared thumbnail. Restored test delivery configuration before the subsequent revision lifecycle. No new test file or duplicated preparation fixture; no real environment flag change.
- No runtime execution or source synchronization. Remaining qualification requires freeze, exact parity and isolated authorized execution.
