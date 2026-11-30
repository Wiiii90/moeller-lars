# Dev Worker 5 — Code hygiene

- Lease: 44
- Branch: `dev`
- Assignment: repository-wide dead code elimination and bounded behavior-preserving structural refactoring, including directly affected tests (explicit user exception to usual Dev/Testing separation). Remove superseded code, not just hide or rename it.
- Preserve real persisted schema, snapshots, historical publication and media compatibility; coordinate overlapping active feature ownership.
- Completed initial cleanup: 382 production lines removed across 19 files, including obsolete Pages creation/placement, Custom Page whole-list ordering/aliases, orphaned styles and unused imports.
- Current test reconciliation: Custom Page native sorting, layout-area placement, filtering/pagination, invalid-target notification and audit contracts now exercised instead of the deleted full-list ordering and image nesting endpoints. Shared component fixture uses supported Rich Text instead of retired List; listing and dependent filtered conversion case updated. No runtime execution.

- Custom Page projection now reuses the already-loaded embedded source records and builds layout options once per projection and once per table render. Removed obsolete CV-refresh parameters and unused divider state. No schema or product change.

- Removed the obsolete generic Edit action factory and action-name threading; the single live Edit action remains the sole owner. Reconciled Custom Page Feature editing cases: retired List/Image-child interfaces removed, replaced with Layout assignment/atomicity/stale edit coverage, current media-specific playback behavior, and updated projection expectations.

- Replaced retired Image-child/List runtime integration cases with canonical Layout area persistence, sorting, membership validation and cycle rejection. Historical canonicalizer coverage retained at its migration boundary; removed its assertion against a deleted runtime List method.

- Consolidated the two Custom Page form traits into the existing form owner; all schema/state/payload/validation methods preserved, retired SecondaryForms file deleted. Generated architecture inventories will need regeneration by Docs against the integrated source.

- Consolidated four mechanically fragmented traits: Gallery creation form helpers into ArtworkDialogs, Gallery readiness checks into DataProjection and shared failure notification into GalleryWorkspace, Custom Page action target validation into ComponentActions, and Pages Settings action into the existing dialog composition. Removed the private one-use firstValidationMessage wrapper; all public actions and existing behavior retained. Removed four source files; subsequent import verification caught and removed duplicate namespace declarations introduced by the merge in GalleryWorkspaceDataProjection. Runtime tests not executed. Docs generated inventories require regeneration.

- Removed the mixed-responsibility CustomPageWorkspacePresentationHelpers trait: table summaries, search, pagination, selection and metrics now live in Data Projection; visual layout lookup/projection lives in Forms (shared with its canvas); record lookup lives in CustomPageWorkspace. All methods preserved apart from renaming obsolete ParentSearch terminology. Verified exact method inventory and unique namespace imports before commit.

- Removed duplicated Gallery Stage/Add Artwork creation form setup: both now consume the same creation schema owner, including position override behavior, candidate asset lookup and Stage-only presentation/title hint. Existing state path and callbacks retained. No new public action or persistence path.

## Next

Continue removal of verified dead production paths, consolidate redundant structures where behavior is preserved, and retire/rewrite dependent tests in the same slice. Full isolated qualification and CI/deployment remain unauthorized.
