# Dev Worker 8 — Shared Admin dialog header actions

**Branch:** `dev`
**Lease:** 40
**State:** Active, source-integrated; actual browser acceptance still pending.

## Assigned scope and accepted semantics
- Filament native X remains at far right. For submitted Create/Command/Confirm, Submit sits immediately left; optional Create Clear stays farther left. Edit/Viewer action rails unchanged.
- Create and Command X stays neutral for untouched opening defaults; turns danger-red when data that would be discarded has changed, including text typed before its blur; returns to neutral when fully restored and after close/reopen. No new confirmation/close implementation.
- Create Submit green if opted-in editorial readiness fields are present, orange when still creatable but editorially incomplete; native disabled/busy Submit remains muted. Dangerous Confirm remains red. The advisory indicator never changes validation, submission or default title/slug generation.
- Opt-in readiness: Gallery Artwork Create requires a title and primary Media File to show green; Journal Exhibition Create requires a title and start date to show green. Other dialogs remain unchanged unless intentionally opted in later.

## Canonical source and cause
- Filament Actions 5.7.6 uses `mountedActions[index].data`, **not** `mountedActionsData`; the earlier visual observer read a nonexistent path, explaining the neutral X. Inputs configured for blur-only synchronization additionally need local immediate input values for visual feedback.
- `app/Filament/Support/Dialogs/AdminDialog.php`: shared attributes, readiness-field opt-in and existing action semantics.
- `resources/js/admin-dialog-draft.js`: single visual-state comparison of the current native mounted Action data with opening baseline, plus input/change patches until Livewire synchronizes. Resets on native open/closed lifecycle.
- `resources/css/admin/dialog-contract.css`: color variables for danger, success, amber/incomplete and disabled actions.
- Direct consumers: `GalleryWorkspaceArtworkDialogs::addArtworkAction()`, `JournalWorkspace::addExhibitionAction()`.
- Existing `resources/js/admin-viz.js` imports the same shared module. No new parallel form persistence, custom modal or domain validation.

## Verification and next
- Verified the published source on the current `dev`, including the real Filament 5.7.6 `mountedActions[index].data` state path and native `x-modal-opened` lifecycle. An isolated JavaScript syntax check and focused pure-state exercises passed for initial defaults, typing before blur, complete revert, Livewire synchronization, Media/Title readiness, partial exhibition date, nested Action indices and reset on close. Authenticated browser behavior remains unverified.
- Browser review still required: freshly opened Create defaults, instant typing, revert, Clear, reopen, Media picker, partial date, nested Command, no-readiness forms, enabled/disabled Submit, Edit/Viewer unaffected, light/dark and narrow viewports.
- Journal's *modal* exhibition title currently remains required by its schema. The Stage's untitled draft convenience is a separate owner; do not silently weaken unrelated validation in this dialog-style task.
- Current `docs/admin/dialogs.md` still describes the rejected action ordering and requires later reviewed Docs reconciliation.
- No deployment, tests on shared databases, branch transfer or broad test runs authorized.

## Next
1. Browser-qualify the interactive input/close lifecycle and source readiness projections.
2. Reconcile known source issues if acceptance identifies them, without workarounds; hand stable behavior to Docs.

## Subsequent assignment — compact empty table rows
- Screenshot of Add Dummy Gallery demonstrated the table's one-line `Empty` state appearing italic, center-aligned and detached from its first data column. User explicitly rejected restoring earlier large framed placeholders.
- Canonical owner is `resources/css/admin/primitives.css` compact `.admin-empty-state--minimal`, shared across tables and simple lists; switch to a small left-aligned, nonitalic, normal-weight row with the same first-column inset and inline contextual actions. Do not modify the rich nonminimal state.
- Direct consumer `resources/views/filament/pages/partials/gallery-hero-source-members.blade.php` now distinguishes `No artwork or media added` for the dummy gallery and `No available artwork` for regular Hero source.
- `docs/admin/tables.md` still describes centered italic compact states; a later Docs worker must reconcile the obsolete rule after visual acceptance. No routine Dev documentation edits.
- The previous X danger/Submit readiness defect remains reported by the user and is **not** to be declared browser-fixed by this separate empty-state change. Browser acceptance pending for both.

## Explicit rule correction — no cosmetic preservation of rejected UI
- The user explicitly requested a durable prohibition against changing only a rejected design's appearance while preserving its underlying composition and stale product rules.
- Published policy to `AGENTS.md` and `.agents/skills/dev/SKILL.md`: trace user acceptance, owner, direct consumers and governing contract; eliminate/rework the obsolete concept as an entire composition; perform a focused source/reference check; never claim an unverified partial reskin as a fix.
- Corrected the contradictory, formerly prescriptive empty-state paragraph in `docs/admin/tables.md`: large/framed placeholders, centered italic `Empty` and inline `No matches` + `Clear filters` are rejected, not templates to restore. No replacement design was invented.
- The current shared compact empty-state implementation and direct usages are still an **unresolved design task**, not changed by this rules-only request. The unrelated dialog X/Submit browser failure also remains open.

## Material Presets and dialog-corner correction (30 November 2026)
- User requested the ranked Material Presets table be replaced entirely with the Exhibition-directory pattern, adapted to name-only entries: editable blank top row + Add icon; saved inline names + Delete icon; no header, bottom Add row, expanders, position badges, drag handles or Move Up/Down.
- Direct owners: `resources/views/filament/resources/artworks/partials/material-presets-directory.blade.php` replaces the retired table view; existing `GalleryWorkspaceUploadSettings` retains add/rename/delete actions but removes obsolete move/sort actions and the outdated table-viewer modifier; `ArtworkMaterialPresetService` retains audit and name validation and removes position-based sort/move/renumber; `ArtworkMaterialSelect` and the modal display names alphabetically. Historical Position database column and published migration are intentionally preserved, with no new writes to that field.
- Shared `resources/css/admin/primitives.css` now aligns flat name-only directory rows with the existing disclosure-row identity/action axis without creating a fake disclosure or a new styling subsystem.
- Screenshot showed square top corners against rounded bottom corners. The window had a shared 0.25rem radius while its independently painted header remained rectangular. `resources/css/admin/dialog-contract.css` now sets the entire modal window contour square; no per-dialog border-radius patches. Small-radius popup tokens remain unchanged.
- Mandatory cross-worker corner continuity rule added to `AGENTS.md` and the Dev skill.
- This task does not resolve prior dialog X danger and Submit readiness runtime regressions; those remain open.
- Browser verification still required for Add by icon/Enter, empty/no-save, duplicate/error notification, rename on change/Enter, Delete, sorted projection, nested modal focus/scroll, and consistent all-four-corner appearance in light/dark/narrow states. Tests remain Testing-owned; old reorder tests need reconciliation.

## Shared dialog visual-debt cleanup — dark side contours
- Reproduced the exact styling cause from Filament 5.7.6's native `modal.css`: `.fi-modal-window` combines `shadow-xl` and `ring-1 ring-gray-950/5` (plus its Dark variant). These appear as dark vertical strokes despite our square window corners. Removed both at the one canonical window frame through `box-shadow: none !important` in `resources/css/admin/dialog-contract.css`; the overlay and deliberate header divider remain untouched.
- Merged the separate `resources/css/admin/dialog-interactions.css` owner into the existing dialog contract and removed the separate CSS import/file. Preserved bounded action footer hitboxes, wrapper normalization, exact action target sizes, native X layering and accessible keyboard focus. Consolidated duplicate logical/physical inset declarations into the existing logical geometry.
- Removed the now-unused `admin-dialog--table-viewer` padding variant: its Material Presets consumer was retired in the previous commit. No replacement page-local styling was added.
- Examined the imported Admin CSS files for additional dialog-window styling; no later page CSS target was found. Native Filament dialog focus, draggable header, overflow/select handling and nested modal lifecycle were not rewritten.
- Pending actual rendered review: Light/Dark, short/tall, mobile/narrow, nested modals, background scrim, drag/focus, searchable Select overlay and editing Save/Clear/X actions. Source-only correction is not a browser-verified resolution. Previous reported X dirty/readiness failure remains open and separate.

## Global redundant toolbar Preview removal and source-level anti-suppression rule
- User rejected hiding/neutralizing obsolete CSS/DOM features instead of removing their actual source. Added the explicit cross-worker ban in `AGENTS.md` and the Dev skill, including a supported vendor-theme integration/explicit exception gate. The existing native Filament ring/shadow reset in `dialog-contract.css` is tracked as **unresolved vendor-adapter debt**, not claimed to have been source-deleted or changed by this task.
- Removed the redundant Preview action markup (including optional disabled branches) from: Journal Blog/Exhibition shared controls, Pages controls, Custom Page controls, Gallery Artwork controls, and Home/Hero Artwork source controls. This includes Gallery, whose current dev source still contained the link despite prior UI observations. Source: five existing Blade files; no hidden CSS toggles, action placeholders or new variants.
- Preserved both centrally supported ways to reach preview: each Stage's Live Preview pane (including autofocus) and the existing global Admin navigation/header preview entrypoints. Preserved all actual preview URLs and row-media thumbnails/previews, which are outside the search/toolbar action redundancy.
- Focused review: scanned all 47 Filament Page and Resource Page/partial Blade templates for the Preview action icon/text and found exactly those five relevant toolbar renderers. Only the five direct renderers were edited; live preview and gallery row-preview actions retained.
- Browser verification and cross-feature Testing-owner regression checks still pending; no deployment/CI invoked. Other previously reported dialog dirty-X/Submit runtime bugs remain open.

## Layout dialog drag-and-drop stabilization (user-authorized dialog-only slice)
- The user requested immediate work on the Custom Pages Layout dialog while retaining its current visual style, and explicitly deferred Pages and Custom Pages table sorting. Dev Worker 2 owns Custom Pages broadly; this bounded cross-owner change edits only the existing dialog renderer, its local stylesheet owner and the direct Layout sort handler. Do not edit the other worker's state record.
- Verified Filament 5.7.6 and Livewire 4.4.0's native `wire:sort` built on Alpine Sortable. The dialog owns no second pointer/drag engine. Native Sortable's default 150ms animation and a tiny empty receiving group compounded intrinsic dialog recentering.
- Canonical dialog renderer `custom-page-layout-dialog.blade.php` now owns one native Sortable options object shared with every recursive Area group: immediate placement (no neighbor animation), no proximity-based empty-list stealing, and an `onMove` rule rejecting attempts to nest Layouts that the domain model already forbids. Root Layout reorder remains permitted; ordinary components can still move between all areas and root.
- `custom-page-layout-stage.blade.php` consumes those options and marks the actual Layout kind on its existing sortable item, without new drop overlays.
- `custom-page.css` gives the entire Layout dialog a bounded stable viewport height. The canvas scrolls independently; a receiving Area has an honest visible minimum 3rem slot that fills its cell rather than a 1.2rem minuscule target. No extra hierarchy drag CSS.
- The direct `CustomPageWorkspaceComponentActions::sortStageComponent` handler now does nothing for a no-op, clears unsafe index-based table selection for real changes, and restores a selected Layout inspector by its persisted ID instead of collapsing it at every drop.
- Domain persistence and cross-group identities remain the current source of truth; no data schema, database migration, global dialog geometry or Pages/Custom Pages table sorting changed.
- Browser acceptance and focused regression testing are still required for cross-area drop, layout root reorder, invalid nested Layout attempt, empty areas, first/middle/last positions, rapid alternating gestures, scroll boundaries, selected inspector continuity and responsive sizing. Do not claim these gestures passed without a real runtime.

## Layout dialog compact entries and action parity (30 Nov 2026)
- User accepted the previous native Sortable drag improvements but rejected the oversized empty area below the list and the content snippets inside Canvas entries. Requested displayed component Name followed by type in parentheses, with canonical icon-only Publish/Unpublish and Delete actions right-aligned on the same row.
- Dialog `custom-page-layout-dialog.blade.php` now pins its own current measured block size on Sortable's native `onChoose` and releases it on `onUnchoose`. The unmodified Sortable `onStart`/`onEnd` lifecycle remains intact; no second drag owner. The CSS no longer imposes a permanent 62dvh height and instead caps canvas/overall height so a short list stays compact while long lists scroll.
- Recursive `custom-page-layout-stage.blade.php` renders only Name and canonical type label, no body snippet, extra status glyph or layout dimensions occupying the far right. Layouts and ordinary entries use the same canonical icon-only action row in `custom-page-layout-item-actions.blade.php`; there is one shared partial, not duplicated actions, and the typed identity button still opens the existing editor/inspector.
- Publication calls existing `setComponentPublished`; Delete calls existing `deleteComponent` Filament Action, including its confirmation preferences. Both use the same persistent `CustomPageSetting::canDeleteComponent` guard as the table: published entries cannot be deleted; Layouts must also have no remaining child components. The disabled icon has an informative tooltip, not an inline explanatory paragraph.
- Only this Layout dialog and its direct styling changed; Pages and Custom Pages table DnD are still separate open issues. Browser verification required for Sortable cross-Area motion and height freeze/unfreeze (including cancel), hover/focus icons, disabled deletion, publication refresh, nested delete confirmation and narrow layouts. No deployment or CI dispatched.

## Shared PanelControl inline Heading/Alignment/Divider layout (2026-11-30)
- User rejected stacked uppercase field labels and separate full-width rows in the shared Show heading on this page panel. Requested inline label/value controls, Heading Text taking half the width and Alignment/Divider each one-quarter, with responsive wrapping and the same two-control treatment for existing settings panels.
- Canonical AdminPanelControl now defaults to compact single-line presentation. AdminControl centrally marks only TextInput/Select fields for this geometry; Rich Text, checkboxes and compound inputs are not coerced into horizontal rows. The shared inlineFields Group constructs equal two-field and 2:1:1 three-field arrangements, and controls.css owns container-width 3-to-2-to-1-row responsive transitions.
- PageHeadingFields now uses the shared weighted three-field row for Page creation/edit/Selected Stage. The Pages and Custom Pages component-heading settings use the shared balanced Alignment/Divider row. The persisted field names, defaults, autosave callbacks, Filament native selects, enable toggle and disclosure logic remain unchanged.
- Reusable visual contract published in docs/admin/controls.md, AGENTS.md and the Dev skill; no custom Page-level CSS, hidden controls or second renderers.
- Source review of direct callers included Gallery Information/Viewer/Artwork pages (checkbox-only), Journal Defaults (checkbox-only), Custom Pages Text Editor (Rich Text). Browser acceptance remains open across enabled/disabled, disclosure collapse, select keyboard/popup, viewport and panel container widths in Stage and Edit; no tests/build/deployment authorized or executed here.
