# Dev Worker 1 — Journal (active)

- **Working branch:** `dev`
- **Lease:** 42
- **Ownership:** Journal (Exhibitions and Blog), Exhibition Stage and its Public preview, independent organizer/venue catalogs. Shared dialog behavior belongs to Dev Worker 8, Gallery-wide controls to Dev Worker 4, Pages/Custom Page template controls to Dev Worker 2.

## Current implementation and accepted product rules

- Exhibitions are sorted by canonical dates (running, imprecisely ongoing, upcoming, past, undated), using the shared `ExhibitionChronology` in Public, Admin, and the Stage preview. Manual Exhibition ranks/move controls are retired. Blogs retain their own manual order.
- Journal Stage New, Selected and Settings share a persistent layout; multiple selected entries do not reselect/reload the editor after the first selection. New unsaved exhibitions are previewed in the Public list at their projected chronological location, without writing the draft.
- Exhibition Description and Gallery use `AdminPanelControl`; Gallery presentation remains per-entry, not global. Exhibition global settings panel contains the two optional defaults (image enlargement and video controls). Vernissage cutoff/visibility toggle is retired; recorded dates remain visible.
- Organizer and Venue are separate alphabetical catalogs; changing catalog details must not rewrite existing Exhibition address snapshots. Stage selection permits free text and saved suggestions, creating new directory names on actual Exhibition submission. Standalone quick-create dialogs remain Filament `AdminDialog::create`, with audited domain writes.
- **Organizer/Venue manager redesign (2026-11-30):** The rejected duplicated inline creation form, native HTML `<details>` disclosure, per-page input styling and duplicate arrows are removed. A single shared `x-admin.disclosure-row` controls expansion, with one small chevron and separate canonical icon-only Delete. Manager rows start closed with only names/actions; expanded rows use existing native `admin-data-field` controls in a responsive grid. Add organizer/venue is a clearly named launcher for the **existing approved Create dialog**, not a second form. One shared `directory-manager.blade.php` serves both catalogs; the canonical `AdminDialogSize::Large` remains. The new disclosure component and its own presentation live in `resources/views/components/admin/disclosure-row.blade.php` and `resources/css/admin/primitives.css`; the Journal stylesheet owns only field placement, count and toolbar spacing. No new persistence path or migration.
- Shared Create/Command dirty-X behavior is centrally implemented but has not been browser-confirmed for nested field actions. Dev Worker 8 owns any cross-dialog fix; do not make a Journal-specific override.

## Verification and outstanding gates

- Source-only implementation; no local build, migrations, runtime/browser/automated test execution, or Validation deployment conducted here. The screenshot on 2026-11-30 demonstrated the previous CSS/HTML did **not** render as authored; the next review must verify that the admin Vite CSS bundle including `primitives.css` and `journal.css` is actually rebuilt/served, and compare the real desktop and narrow dialog presentation, single disclosure, keyboard interaction, Add dialog invocation, inline edit autosave and Delete actions.
- Pending fresh and incremental disposable-database verification for the published 2026-11-22 forward migrations; do not migrate persistent user data without authorization.
- Pending design discussion: per-Exhibition Public layout presets (Catalogue and possibly Editorial) are only proposals, not authorized implementation. No extra visual option should be introduced without review.
- Further Journal Stage review: rich-text blur-to-preview, media gallery add actions, directory free-entry and browser focus/selection performance.

## Next

Review the new manager against the screenshot with a **rebuilt** Admin CSS asset, including wide and narrow widths, collapsed/expanded rows, saved values and error paths. If needed, correct the canonical component/root rather than layering page-local CSS. Keep the roster lease and handoff consistent before later writes.
