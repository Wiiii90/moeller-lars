# Docs Worker 1 — active

**Slot:** `docs-1`, lease **4** on the [Docs branch roster](../roster.md). This chat explicitly takes over numbered Docs Worker 1 on 30 November 2026.

## Current assignment

Resume Docs work after substantial `dev` changes and reversals. Reconcile *current implemented behavior* against the existing canonical contracts in coherent, bounded source-verified slices. Update misleading or obsolete statements in their current owners rather than accumulating parallel documents. Preserve user decisions and distinguish source evidence from browser acceptance. Review worker/process methods only when evidence warrants a durable rule change.

## Verified earlier work and starting boundary

- Approved selective Docs→Dev publication on 26 October 2026: `dev@d903569fa972fc049a1a52e2e5c43947a9c4c757`. The transferred material included canonical docs, worker protocol and role skills; Docs' worker/roster history did not cross. Dev/Testing/Refactor operate on their own branch-local rosters and roles.
- Earlier Docs reconnaissance covered Admin Controls, Dialogs, Tables/Responsive, public Exhibition/Artwork/Journal/Gallery, rights, media and Rich Text. The last **recorded bounded Dev source reconciliation** is `dev@6007c0b2f072f1711a287ad840ea6ee91f301673` (31 October 2026). Older source/published states are not evidence of present behavior. Historical detailed steps are in Git history of this record.
- Earlier remote link checking covered selected owners, not the native `php scripts/check-documentation-links.php` gate or browser/runtime acceptance.
- Last observed initial refs in this chat before registration: `docs@ef8e10468fe160027619f5f54ee9c32f90e3d4a2`, `dev@c7625993401e585e7074844955685bb7573e4187`; both are subject to fresh checks before later writes.

## Boundaries and verification

Follow [Docs skill](../skills/docs/SKILL.md), [shared protocol](../README.md), `docs/README.md` and actual current `dev` source. The user has not authorized Docs→Dev promotion, broad native inventories, CI, browser acceptance, deployment or any Production/Validation writes. Do not import active Dev worker records, tests or code by unrestricted merge. Keep remote source inspection separate from native execution claims.

## Current lease: completed bounded source slices

1. `docs@c29cdef25353bc4c276ad786f27b66ec251ed626`: reconciled embedded Custom Page editor hierarchy (including nested owner exception versus ordinary public Pages), drag-only Layout dialog, linked template Content-cell summaries and public menu exclusion. Updated existing Table, Structured Component, Public and Admin UI owners only.
2. This Docs revision reconciles the shared date calendar lifecycle, Exhibition date precision and live Vernissage/public chronology meaning across existing Controls, Exhibition and Public owners. Reviewed the exact `AdminPartialDateControl`, `admin-partial-date.js`, date Blade, Admin Help, `ExhibitionDate`, Exhibition model and Journal date fields on `dev@c7625993`. All are **source-only**: no browser or native PHP/JS execution.
3. The Dummy Gallery editor/public candidate distinction is reconciled in `docs/public/site.md`: `GalleryHeroResolver::dummyCandidates(..., editorial: true)` accepts eligible Working Artworks while public remains published-only. It is source-only and not yet accepted in Validation/browser.
4. Newest scoped `dev@4af5ca5` follow-up: `CustomPageWorkspaceLifecycle::hydrate()` rejects invalid row projection with HTTP 409 instead of silently rebuilding it. Existing `docs/architecture/structured-components.md` now owns this fact. `resources/js/admin-dialog-draft.js` retains the original native Action draft baseline through nested modal returns and clears it on a genuine close, described in `docs/admin/dialogs.md`. Dev-authored feature regression and isolated JS assertions are not a Docs-executed test or browser run.
5. Removed obsolete List/Under Construction modal prescriptions from `docs/admin/dialogs.md`, after verifying active `CustomPageSetting::COMPONENT_TYPES` and the Contact form fields. Legacy List content is migration-only, not an active `ComponentListEditor` command. The contact editor remains single-owner with Email/Social/Form options.
6. The 31 October source baseline remains historical evidence for **other untouched documents**, not current whole-project certification. Many Nov Dev changes remain unreconciled; no blanket scan/inventory has been run.

## Next

- Completed the Empty Space source slice against `dev@869f5340`: one `empty_space` type, validated integer height and `px`/`vh` bounds, native New/Edit/Stage layout, existing Content-cell and placement projection, public blank block with editing-only outline and canonical visibility. Updated the existing Structured Components, Public and Tables owners; no duplicate model, manual or runtime acceptance claim.
- Shared Stage selection and Preview review completed against `dev@0a1c11f3` / `dev@db4febe1`: checked checkbox owns selection paint, Custom Page hierarchy DOM keys use component IDs, header select-all uses visible selected intersection, Stage active editor/tab and Preview Auto-focus remain separate states, and common iframe transport respects focus-only navigation, pending destination, and manually viewed draft/scroll. Updated existing `docs/admin/tables.md` and `docs/admin/responsive.md` only; no application or browser acceptance claims.
- Home legacy cleanup completed against current `dev@869f5340`: removed the retired Skip Home / target dropdown workflow and Home-only responsive-toolbar recipe from existing Table/Responsive owners; current protected Home is a normal first root Page with native template editor, fixed route and only Edit row action. Public Home and SiteSection services remain the routing authorities. No code change or browser testing.
- Journal table date wording reconciled against `JournalWorkspace` and canonical `ExhibitionDate` source at `dev@869f5340`: display supports year, month/year and full-day precision, configured Admin region, absent starts and `Unknown` timing; removed the misleading hard-coded full-date and end-only claims. No width/visual acceptance asserted.
- Removed additional retired Home concepts in the Admin UI and Responsive owners: old `Under Construction` template/metric state, custom Home toolbar and `Skip Home` navigation prose, after verifying the actual `SiteSectionType`, Page Edit Home controls, Public menu and row. Keep Home's independent `show_in_navigation` and separate Custom Page public-site gate explicit. No replacement Home UI invented.
- Next source slice: review further bounded canonical contract areas with direct current-source contradictions only; do not infer acceptance from stale diagrams or old worker notes.
- The existing `docs/media.md` warning about `MediaReferenceQuery` matching retired `grid` rather than active `layout` was rechecked against current Dev through `4af5ca5`: the source-level possible over-authorization of assets in an unpublished Layout remains **open** and needs Dev-owned correction plus negative regression, not a Docs code mutation or unverified claim of real public access.
- Continue guarded docs-only corrections with a checked lease and fresh `dev` source. Record precise unresolved topics and do not claim a whole-library sync.
- A final complete source/links/generator review and any selective Docs→Dev publication require the distinct user-approved freeze and transfer gate. No CI, deployment, browser acceptance or native Docs checker has been executed in this Docs chat.
