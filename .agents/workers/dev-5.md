# Dev Worker 5 — Code hygiene

- Lease: 44
- Branch: `dev`
- Assignment: repository-wide dead code elimination and bounded structural refactoring, including directly affected tests (explicit user exception). No internal alias or compatibility bridge; migrate callers and delete retired entrypoints. Preserve actual persisted data and public URL history.
- Prior slices: obsolete Pages creation/placement, Custom Page ordering and editor actions, stale List/Image-child tests, unused imports/styles, repeated projection queries, six mechanically fragmented workspace traits, shared Gallery creation schema.
- Current slice: removed four redirect-only Admin endpoints and eight source files (General and Custom Page resources plus Blog/Exhibitions list pages and pass-through views). Journal uses its actual shared view directly. Activity settings links and Storage favicon references point directly to General. Journal record edit pages retain their real, currently used editing functions, not redirect-only compatibility. General test asserts the four retired route names are absent. Strengthened AGENTS.md and Dev skill per explicit user direction.
- Checked source and direct consumers; no isolated PHP/browser execution. Generated architecture inventories require Docs reconciliation. No CI or deployment authorized.
- Further slice: eliminated four obsolete MIME-dependent upload-limit methods; ingest and the oversized-file integration test now use one existing maxUploadBytes contract, with unchanged quota semantics and validation order. Consolidated duplicate image/video lists and two private wrappers into MediaTypePolicy::VISUAL_MIME_TYPES, used by Gallery, Artwork, Hero and Journal selectors. User clarified runtime tests are not part of this mandate.
- Next: inspect other duplicate internal editor entrypoints and aliases in bounded slices; delete confirmed obsolete code and reconcile dependent tests.
