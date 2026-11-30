# Dev Worker 1 — Journal (active)

- **Working branch:** `dev`
- **Lease:** 42
- **Ownership:** Journal (Exhibitions and Blog), Exhibition Stage and its Public preview, independent organizer/venue catalogs. Shared dialog behavior belongs to Dev Worker 8, Gallery-wide controls to Dev Worker 4, Pages/Custom Page template controls to Dev Worker 2.

## Current implementation and accepted product rules

- Exhibitions are sorted by canonical dates (running, imprecisely ongoing, upcoming, past, undated), using the shared `ExhibitionChronology` in Public, Admin, and the Stage preview. Manual Exhibition ranks/move controls are retired. Blogs retain their own manual order.
- Journal Stage New, Selected and Settings share a persistent layout; multiple selected entries do not reselect/reload the editor after the first selection. New unsaved exhibitions are previewed in the Public list at their projected chronological location, without writing the draft.
- Exhibition Description and Gallery use `AdminPanelControl`; Gallery presentation remains per-entry, not global. Exhibition global settings panel contains the two optional defaults (image enlargement and video controls). Vernissage cutoff/visibility toggle is retired; recorded dates remain visible.
- Organizer and Venue are separate alphabetical catalogs; changing catalog details must not rewrite existing Exhibition address snapshots. Stage selection permits free text and saved suggestions, creating new directory names on actual Exhibition submission. Standalone quick-create dialogs remain Filament `AdminDialog::create`, with audited domain writes.
- **Organizer/Venue manager (2026-11-30, current):** Both Large Viewer headings are exactly **Organizers** and **Venues**. The central disclosure-row action rail aligns Chevron/Plus/Delete on the same 1.78rem icon slot, rather than allowing `x-admin.row-action` to inherit a wider or narrower table-button hit area. One shared Large Viewer uses a **collapsed top draft row** and matching saved rows. Name is the full-width directly editable row field for both; Add (central icon-only plus) replaces Delete (central icon-only trash) only on the draft row, with the same single disclosure Chevron. On expansion, **only five optional fields** appear in one grid row on desktop: Website and Street on the left, Postal Code, City, Country on the right, with responsive reflow. **Only Name is required** by the existing audited `ExhibitionDirectoryService`. One strengthened bottom rule separates the draft row from the first saved entry. No extra Submit, count, Add launcher or duplicate field. Both catalogs share `directory-manager.blade.php` and `x-admin.disclosure-row`. Creation uses existing `directoryDrafts` and `createExhibitionDirectory`, resetting on action mount/success, preserving input on validation failure. Saved Name changes commit on `wire:change` and resort alphabetically. No migration or domain owner change.
- Shared Create/Command dirty-X behavior is centrally implemented but has not been browser-confirmed for nested field actions. Dev Worker 8 owns any cross-dialog fix; do not make a Journal-specific override.

## Canonical website input across Journal and General

- Shared `SafeLinkPolicy::normalizeHttpUrl` is the only HTTP(S) website normalization and safety rule. Admin Filament fields use `AdminControl::url()`; native inline fields use `x-admin.web-url-input` (which avoids browser `type=url` pre-validation).
- Organizer/Venue quick-create, manager Add/inline edits, Exhibition website, General Social profile Add/Edit and native inline table edits all accept host-first addresses and persist canonical HTTPS when the scheme is omitted. Explicit HTTP(S) is retained, unsafe schemes/credentials are rejected. `PublicContentSetting` normalizes social URLs even on direct model saves; General rehydrates the saved canonical value. Custom Pages reuse General's social profile records, not an independent URL persistence path.
- Rich Text can contain `mailto:` and is still validated for safe rendered links through `SafeLinkPolicy::isAllowed`; this is intentionally a distinct link category, not another website field.
- No migration, mass rewrite of existing URLs, CI run or browser test. Testing worker to verify valid/invalid URLs in both dialog and inline mutation, Working/Committed publication, and Custom Page social rendering. Previous social list ordering and selection-cascade semantics must remain unchanged.

## Verification and outstanding gates

- Source-only implementation; no local build, migrations, runtime/browser/automated test execution, or Validation deployment conducted here. The screenshot on 2026-11-30 demonstrated the previous CSS/HTML did **not** render as authored; the next review must verify that the admin Vite CSS bundle including `primitives.css` and `journal.css` is actually rebuilt/served, and compare the real desktop and narrow dialog presentation, single disclosure, keyboard interaction, Add dialog invocation, inline edit autosave and Delete actions.
- Pending fresh and incremental disposable-database verification for the published 2026-11-22 forward migrations; do not migrate persistent user data without authorization.
- Pending design discussion: per-Exhibition Public layout presets (Catalogue and possibly Editorial) are only proposals, not authorized implementation. No extra visual option should be introduced without review.
- Further Journal Stage review: rich-text blur-to-preview, media gallery add actions, directory free-entry and browser focus/selection performance.

## Next

Review the new manager against the screenshot with a **rebuilt** Admin CSS asset, including wide and narrow widths, collapsed/expanded rows, saved values and error paths. If needed, correct the canonical component/root rather than layering page-local CSS. Keep the roster lease and handoff consistent before later writes.

- **Review target:** Compare the new draft row and an expanded persisted row at Large dialog width; verify single-line five-field details, name-only Add, visible draft/list divider, plus/delete actions, alphabetic resorting and narrow responsive fallback in browser. Source-only work until runtime verification.
