# Dev Worker 2 — Pages and Custom Pages editor

**Branch:** `dev`  
**Lease:** 50 (replaced lease 47 on 2026-11-30)  
**Assignment:** Continue the user's correction of Custom Page embedded complete templates: each Gallery, Hero Artworks, Blog or Exhibitions instance is a real child Page under its owning Custom Page, visible as an independently editable node in the left Admin sidebar with dashed connector lines; no dotted subrows or settings mini-dialog in the component table; link **only** the component Name cell to that child's full existing editor.

## Last committed source state, from previous worker

- `34b680587dc676df5855b731326fb7c642f55ad3`, `8e4ae44e8f500d80bad2fe04b1c24823af0d515a`, `57d27a337ba97a42c6ae7d8cae24c825c26b1e41`: create true child `SiteSection` pages for complete Gallery, Hero and typed Journal modules with native editors, dotted sidebar markers only for component-owned child pages, sidebar refresh, Name-only editor links, no table nested rows or mini-dialog, and public embeds using native ownership and Gallery/Journal/Hero renderers. Preserve independent child edits on unrelated parent component save.
- `CustomPageComponentPageService` owns child Page creation/rename/publish/delete linked by component `page_id`; native `SiteSectionOrderService` and existing Gallery/Journal services own their mutations. Existing Gallery factory initially requires a native Gallery root, then canonical page-order service moves it under the Custom Page. Filled module Pages cannot be destructively deleted without native guards.
- Native site hierarchy permits only one child level; nested Custom Pages cannot themselves host additional real child Pages without a separate approved architecture change. Previous abandoned `custom_page_modules` migration remains persisted-history compatibility only, not active editing.
- Prior source review showed coherent linkage but **no application, PHP/PostgreSQL runtime, browser or migration verification**. The user has not accepted this interface in a running browser; do not claim it as finished.
- Related Custom Page behavior still needs browser checks: Layout placement (before/inside/after; 1–4 columns and percentages), Stage New/Selected drafts and preview, Page Heading inheritance, hierarchy drag and native populated-child deletion. Cross-area continuation of one logical Gallery is not implemented and is not authorized by this specific request.

## Current review and correction — 2026-11-30

- Verified `SiteNavigation`, `CustomPageComponentPageService`, `SiteNodePresentation`, Custom Page table Blade/projection, sidebar connector CSS and public `CustomPageEmbeddedContent`: the requested real child Pages, full editors, dashed sidebar connectors, Name-only links and absence of fake table child controls are present in current `dev` source. Browser behavior remains unverified.
- Updated the existing Dev rejection gate with the observable Custom Page sidebar/Name-link/full-editor contract, and removed a misleading form comment that still described table-local module children.
- Found a concrete stale hydration invariant in `CustomPageWorkspaceLifecycle::hasCurrentComponentProjection()`: it required obsolete `embedded_children`/`module_id` keys that the canonical row producer no longer emits. Every nonempty hydrated table snapshot was therefore treated as obsolete and fetched/rebuilt again. Replaced that check with the actual producer/table/Hierarchy row keys and nested content keys; old snapshots still get rebuilt once. Source keys were compared against `CustomPageWorkspaceProjectionState`; runtime/browser performance is not yet measured.

## Current next actions

1. Reopen current `dev` entrypoints and the actual child Page, sidebar, Name-column and Public rendering consumers; compare every visible user requirement against generated markup and code. Correct discrepancies centrally; remove obsolete projected nested controls.
2. Run only bounded source checks possible in the current environment; no unsanctioned tests, GitHub Actions, staging/database/production actions. Coordinate overlapping source ownership.
3. Before any write, reread the current `dev` HEAD and roster lease; use a guarded non-forced branch update; preserve contemporary commits by other workers. Record current evidence and remaining browser acceptance accurately.

**Out-of-scope findings:** Native Page hierarchy currently restricts nested Custom Pages from owning a third-level child. Architectural change, independent gallery continuation across areas, and rewrites of already-published migrations are excluded from this specific correction.
