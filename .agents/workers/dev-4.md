# Dev Worker 4 — Gallery/Artwork

**Lease:** 46  
**Branch:** dev  
**State:** Active — Gallery Artwork separators retired from Settings, domain, Public and schema; Artwork slug help added. Browser/runtime and Testing acceptance pending.


## Current task (2026-11-30) — retire Gallery Between Artworks and explain slug

- Removed Between Artworks selector, form state, GalleryPresentation domain constants/getter/validation and ArtworkCategory fillable. Genuine Gallery card spacing and unrelated Custom Page divider functionality remain.
- Removed separator markup from initial and paged Public Gallery batches, divided-list class, orphan CSS and unused X-Gallery-Presentation transport header.
- Forward-only database migration 2026_11_30_154900_retire_gallery_artwork_dividers.php drops artwork_categories.artwork_divider from Working and Committed under canonical PostgreSQL publication lock; generic database fallback drops default table. Historic migration unchanged.
- Added shared AdminHelp lightbulb on ArtworkEditDialog Public URL slug: unique final /artworks/{slug} component, default from title, locked after first publication.
- Source-only check; no local PHP/database/browser runtime, migrations, tests, CI or deployment. Testing must revisit obsolete Gallery divider tests; Public initial/chunk/embedded views and slug help need browser acceptance.

## Current task (2026-11-30) — Editor Upload / Selected / Settings

- User superseded the merged Staged queue idea: Upload (i/n) only for new uploaded media / creation, Selected (i/n) only for existing chosen Artworks with navigation, Settings third. Heading is Editor; no fourth tab or duplicate Artwork identity.
- The existing first-completed upload batch selects its media immediately and enters Upload. The dropzone becomes compact when a ready upload exists; the canonical Upload Submit/Discard and reference-safe Storage semantics remain unchanged.
- Selected reuses Gallery row selection, the shared compact ArtworkEditDialog schema, unsaved per-existing-ID form snapshots and original attributes. Saves use canonical ArtworkEditDialog::save() without changing primary media, and canonical Gallery position reordering; Save All checks original metadata before reorders. Revert edits affects unsaved form state only; it never deletes Artwork or Storage media.
- The protected StagedArtworkPreviewController now renders selected in-memory Artwork edits using original media and category; it is available even when Artwork detail pages are disabled. Media readiness gates preview. With Auto Focus on, selecting or navigating focuses the existing selected Artwork and quick edits refresh the preview without persisting. An unready primary may fall back to Gallery.
- The prior individual-information panel had a heading corrupted by foreach variable shadowing. Its only outer toggle is now Show Information; the nested show checkbox and redundant individual activation checkbox are retired. ArtworkInformation::individualFromForm() writes only real differences from Gallery defaults and preserves fields omitted while the panel is disabled.
- ALT override editing and its writer/callback are removed from Artwork Add/Edit/Selected. Existing persisted ALT values are not cleared. Public URL slug remains a legitimate Artwork detail URL identity and is editable in full Artwork Edit, not in compact Upload/Selected.
- Final tab refinement: Livewire's `showGalleryStagePanel()` is now the sole transition writer; Alpine's remembered-tab callback invokes it without also mutating `panel` through entanglement (avoids racing field preservation). At <=19rem Gallery Stage header width the two navigation groups borrow proportional width from Settings; isolated Chromium tab-label geometry checked for 260–480px and the 260px Selected label fits. Real application/artist browser acceptance remains outstanding; extremely narrow 240px isolated fixture can still clip the Upload label and must not be reported as verified.
- Source/cascade/consumer review was performed. No local Laravel runtime, PHP lint, browser, test suite, CI or deployment was executed. Acceptance pending for upload batch/first selection, Selected multi-selection and Save All, private preview and auto-focus, custom info overrides, compact Stage geometry and responsive overflow.

## Current task (2026-11-30) — Gallery Stage Settings date label

- User requested that the Show Artwork Information checkbox labeled `Date` under Gallery Stage → Settings be labeled `Year`, matching the already implemented year-only public Artwork caption.
- The checkbox label comes from `ArtworkInformation::FIELDS['date']`, shared by Gallery Stage Settings, the full Gallery Settings dialog and the Individual Artwork Information panel. Changed that single human-facing label to `Year`; kept the persisted/configuration key `date` unchanged for existing data, audit, form handling and compatibility. The actual Artwork Date editorial control remains a partial date input, and Gallery date ordering still uses full dates.
- The prior public `ArtworkInformation::rows()` year-only formatting remains intact; no second presentation path or new data model. Verified all three consuming form schema iterations in the current repository. Commit/source verification only; browser/Laravel runtime acceptance remains open.

## Current task (2026-11-30) — public Artwork caption Date

- Artist observed that public Artwork Date sometimes displays a year and sometimes a full calendar date, and explicitly wants the **year only**.
- Root cause: `ArtworkInformation::rows()` used `ArtworkDate::display()` and `displayParts()`; those reflect whether optional month and day were saved. All public Gallery, individual Artwork and Artwork-backed Hero captions use this same rows projection.
- Single owner updated: `app/Domain/Artwork/ArtworkInformation.php` now renders a four-digit year from the canonical Artwork or a normalized Hero date override. An intentionally empty override remains empty. Month/day are preserved in persisted Artwork fields, Hero override input, Admin edit and regional date formatting elsewhere, and sorting behavior.
- Verification: current source and direct Blade consumers reviewed, guarded commit to `dev`; no local PHP runtime, application browser, or test run. Public Preview/LIVE check required for year-only, year+month, full-date, empty date and Hero override; other administrative date displays must remain unchanged.

## Prior Gallery presentation fixes (2026-11-22)

- User supplied two Public Gallery screenshots showing inconsistent artwork-information alignment: one Artwork's caption extends past the visible right image edge; another aligns correctly. The Gallery had previously been accepted, so preserve its appearance/interaction while correcting the regression and consolidating the canonical presentation owner.
- Confirmed current source: `resources/css/public-presentation.css` assigned the same Gallery card two independent media caps: the aspect-derived `.artwork-card__composition` width from `--gallery-artwork-height`, and a separate `max-height` on the contained image/video. With `object-fit: contain`, the latter can shrink visible paint without shrinking the element's width, leaving the caption aligned to the wrong edge.
- Refactor after correction: verified all six imported Public stylesheets and the actual Gallery, Artwork, Hero and Viewer consumers. Removed the unused `data-gallery-image-buffer` marker (its former image-prefetch queue is retired), removed the mobile-only `max-width: 100%` duplicate already declared at the Gallery composition owner, removed the unused `artwork-card__composition--video` modifier after checking its CSS and JavaScript consumers, and clarified that the shared Artwork card must not introduce a second media height cap. The Hero's separate rights-caption selectors are actively used in `pages/gallery/hero-artwork.blade.php`, so preserve them; do not mistake them for dead Gallery code.
- Canonical correction: remove Gallery-specific link/image/video overrides and the redundant media-level max-height. Base image/video rules in `resources/css/public-presentation.css` and `resources/css/app.css` already fill the composition width; `--gallery-artwork-height` now controls the dimensioned Gallery media exactly once through the composition's thumbnail/poster aspect. Keep existing server-rendered media data, viewer links, native video controls, Gallery offsets, batch delivery and information arrangements unchanged.
- Three subsequent Gallery source commits were retained after the user clarified that the replacement chat belonged to another project. `877bdf3` captures the Blade style stack inside the render callback, before Laravel clears it; `952a014` retains immutable aspect-keyed styles through Livewire cached navigation; `45d6e87` shares the divider policy between initial and paged embedded two-column Gallery rendering. Review these changes as part of the existing Gallery task. The earlier replacement record overstated verification: only source inspection and repository read-back are evidenced; no syntax, isolated Chromium, application or playback execution was performed in that chat. All runtime and browser checks remain open.
- Verification: current source/cascade reviewed. No running local application or artist browser session is attached to this chat; PHP, end-to-end browser checks, CI, deployment and tests were not run. Reproduce screenshot examples with current Preview, direct loading and navigation before accepting the fix.

## Canonical ownership and protected behavior

- Gallery administration: `app/Filament/Pages/GalleryWorkspace.php` and its `GalleryWorkspace* ` concerns; `app/Filament/Support/ArtworkEditDialog.php` is the shared Artwork form owner. Preserve List/Grid/Dense, selections, order, staging uploads/preview, editable metadata and settings.
- Gallery Public: `resources/views/pages/artworks/index.blade.php`, shared `components/artwork-card.blade.php`, `pages/artworks/partials/batch.blade.php`, `PublicArtworkController.php`, and Gallery-specific selectors in `public-presentation.css`. Keep one actual image/thumbnail, pre-decode width reservation, authentic ALT/error behavior, viewer and pagination.
- Public individual Artwork video change already source-integrated: `pages/artworks/show.blade.php`, `public-gallery-loading.js`, and shared media styles now give fitted video pages native player controls; previous source review only, no artist browser acceptance.
- Do not casually alter Home Gallery Hero (Dev Worker 3/6), General (Dev Worker 7), Pages (Dev Worker 5), Journal (Dev Worker 1) or Custom Pages (Dev Worker 2). Shared Public primitives require explicit consumer comparison and regression review. No Dev modifications to tests or routine `docs/`.

## Shared native Public video controls — 2026-11-22

- Artist requested that the browser-native three-dot video player menu no longer expose its Download action across Public media presentations, ideally in one owner. This is a presentation hint, not a prohibition on obtaining original Public media (the product intentionally serves playable originals).
- Existing canonical public-media initializer `resources/js/public-media-playback.js` now applies `video.controlsList?.add('nodownload')` to every currently rendered `video[controls]` at page initialization, including Gallery index, individual Artwork, Journal/Blog/Exhibitions, Custom Pages and the separate fullscreen Viewer. The same initializer applies the policy to subsequent Gallery batch elements via its existing `gallery:items-appended` callback. No per-template attributes, alternative player, new observer, new module or lifecycle were introduced. Native play, seek, sound and fullscreen remain unaffected.
- Browser behavior is browser-dependent: unsupported native media controllers may still show Download. The media URL and normal request/recording options are intentionally not blocked. Review initial load, gallery append, public Livewire navigation, fullscreen viewer and Journal controls on desktop/mobile browsers. Source-only, no runtime/browser acceptance.

## Other still-open user acceptance / Testing and Docs handoff

- Gallery Stage upload queue and edited values are restored within the session; reused/referenced Storage files survive Discard while truly unreferenced new uploads can be removed by the canonical media service. Review rapid navigation, uploads and queue cleanup in a real browser.
- Gallery/Storage List/Grid/Dense and Gallery Upload/Staged/Settings tabs use established server or central remembered-tab state. Inspect fast navigation, selection, form changes and valid-tab fallbacks. Gallery's Auto Focus and preview-specific behavior must not regress.
- Storage primary Artwork deletion confirmation offers a per-reference option to delete the Artwork; otherwise its Gallery ownership/position is retained as an unpublished draft. Journal Carousel and Blog content side effects are shown in single/bulk deletion confirmation. Migration/runtime/notification acceptance is outstanding.
- Preserve partial Artwork dates, Gallery responsive action rails, row selection axis, audit/notification invariants and Stage form controls. Dedicated Testing must update/qualify integrated suites after user review.
- Pending durable Docs consolidation: accepted Gallery Stage lifecycle, safe Discard, List/Dense date/action semantics, Storage media deletion choices and the Public Gallery's single media/caption track. See `docs/public/site.md` for the existing public Gallery contract; its 2026-11-21 source-only qualification is not browser acceptance.

## Next

1. Verify Public Gallery, Artwork detail and Artwork-backed Hero captions display only the year when the underlying date has optional month/day; confirm empty dates remain absent and Admin editing/filters still retain the full date.
2. Verify native player Download action is absent in supporting browsers for Gallery, detail, Journal, Custom Pages and fullscreen Viewer, including dynamically appended Gallery cards and public navigation; confirm playback controls remain usable. Unsupported browser menus cannot be suppressed by this hint.
3. Obtain real browser measurements for both screenshot Artworks on direct Public/Preview navigation and after appended batches. Verify media painted bounds vs caption bounds in landscape/portrait, initial loading, unavailable dimensions, narrow screens and video. User acceptance remains open.
4. If computed Gallery `--gallery-media-aspect` is absent after Livewire navigation, establish the actual nonce/style delivery fault in the existing public style owner before making further architectural changes; no compensating page-local sizing script.
5. Review the three retained commits, including chunk style delivery, cached back/forward navigation, repeated aspect rules and embedded two-column batch dividers. Verify the actual application with Testing before acceptance. No automatic deployment or Continuous Integration.
