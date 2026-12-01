# Docs Worker 1 — active

**Slot:** `docs-1`, lease **6** on the [Docs roster](../roster.md). Replacement chat explicitly resumes the existing assignment on 1 December 2026.

**Owner-declared Dev freeze:** Frozen candidate `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283` (1 December 2026). Stop broad source chasing; reconcile only this pinned candidate, approved test repairs and directly affected permanent documentation. Begin final source/ownership/English/link review now; native generators, database access and selective publication still need their separate authorizations.


## Assignment

Continue bounded source-first reconciliation of current `dev` behavior into existing canonical documentation and shared worker methods on `docs`. Consolidate obsolete prose and links rather than create parallel owners. Docs Worker 2 owns navigation/hierarchy and adjacent listing projections; Docs Worker 3 owns migration/release invariants. Coordinate overlapping files.

## Current evidence

- Previous selective publication: `dev@d903569fa972fc049a1a52e2e5c43947a9c4c757` (26 October 2026). No new transfer authorized. Detailed prior reconciliation chronology remains in the previous version of this record at `7fbbd6e7f9284dd1bb9953b28976d5f6ad5eb273`.
- Existing canonical Admin, Public, Media, Journal, Publication, Data Model and architectural contracts have undergone numerous bounded source corrections. Recent owner pins include `dev@6a85476e` (Admin Storage page versus broad capacity/reference analysis), `dev@750f5154` (Artwork readiness/preview reuse), `dev@76121aae` (automatic Exhibition chronology and single native scrollbar with painted-frame balance), `dev@b20f2dc4` (deferred catalog options and shared Add/Edit Description panel), `dev@f19ebc7f` (Public captions, Rich Text canonical image dimensions and distinct stepped Journal modes), and `dev@47f1b084` (Journal render-path reuse and hidden-caption resolution). Other owner pins: `dev@8ffcc2b1` for MediaAssetPicker (16 initial/30 subsequent, demand pagination), Material catalog and Activity adjacent edit grouping; `dev@1a95bc30` for Notification Activity context policies and indexed media-reference ownership.
- Earlier source reconciliations describe protected native Home, flat Custom Page Layout/Empty Space and embedded Page ownership, partial Exhibition dates and date-free Vernissage, per-usage video inheritance, 16-table Publication row-diff Commit and confirmed-ID Revert under lock, optional Rights and mandatory preview variants, logical media deletion with cleanup outbox. Historical generated graphs and source inventories remain explicitly pinned, not regenerated or presented as current execution.
- Prior remote link review was bounded; the native documentation checker, generators, browser/runtime, database and Continuous Integration checks have not run. The old October source import is not current application parity.

## Outstanding source findings and gates

Recheck before treating any earlier finding as still open:
- Artwork Unpublish Undo inverse still invokes removed `ArtworkPublicationService::mediaReady()` in `ArtworkEditorialService::publish` (reconfirmed at `dev@47f1b084`; also called directly by existing Integration tests; architecture/artwork-gallery-publication and lifecycles owners).
- Hidden Exhibition Description Rich Text media eligibility/readiness discrepancy in PublicMedia and JournalEntryMediaService (Journal lifecycle owner; reconfirmed at `dev@47f1b084`). The former Custom Page Layout ancestry mismatch was fixed on Dev; isolated negative/positive public media regression not executed.
- Runtime source concerns: `/app-release.json` outside Apache DocumentRoot and Matomo entrypoint's legacy-only enable variable; Docs-3 has reconciled the release verification boundary at `dev@f93688ce`.
- September 15 version backfill depends on the mutable Publication snapshot table list; Docs-3 independently reconfirmed the divergent 16-member sets and documented legacy-validator/retired-CV incompatibilities in migration invariants. Preserve these source-only handoffs; no migration failure asserted.
- All above are source findings only, not observed runtime failures. Do not edit application code. Keep browser acceptance and Testing integration distinct.

## Next

The finite recent Public/Artwork/Journal/control delta has been reconciled through `dev@47f1b084`; Docs-2 independently covered Blog window ranks, grouped metrics and embedded Page reuse through `dev@f19ebc7f`. Exhibition list and metrics notes now share one existing performance section. Next inspect the remaining Activity/Notification documentation deltas from `76121aae..b20f2dc4` against current source, then perform a bounded stale-reference/contradiction review before the exact freeze handoff. No broad parity claim. Final native link/generated-artifact checks and selective publication require the distinct user-approved freeze and transfer gate. No CI, deployment, protected environment access or native execution authorized.

## User handoff — final database documentation quality gate (2026-12-01, pre-freeze)

User expects professional database documentation and a current entity-relationship (ER) model for the **frozen pre-cutover PostgreSQL schema**, not another pile of manuals. **Docs Worker 3 owns** the focused physical-catalog/FK/ER audit, migration and compatibility findings. **Testing Worker 1 owns** real disposable PostgreSQL 17 migration/parity/restore execution. Docs Worker 1 coordinates canonical documentation quality, existing ownership and the final Docs transfer; do **not** duplicate Docs-3's database investigation.

**Explicit owner correction from user:** The authoritative reader-level Page taxonomy is `Gallery` (Standard / Hero Artworks), `Journal` (Blog / Exhibitions), `Custom Page`, and navigation-only `Group Node`, with Home as `is_home`, not an independent Page type. Embedded components link native owned Pages. Validate that the final conceptual diagram conveys this hierarchy and that the physical ERD separately shows actual PostgreSQL relations. Do not copy the conversational assistant's earlier flattened Gallery/Hero/Journal diagram, which was misleading; current `docs/DATA-MODEL.md` is already largely correct on this point. All permanent repository documentation and labels/legends/diagrams must be **English-only**. Include legacy mixed German architecture pages such as `docs/architecture/class-import-diagrams.md` in the scoped existing language-normalization gate; translate/consolidate in place, no parallel English duplicates.

**Preparation completed at `dev@ddb3f691`:** checked Docs-3 and Testing-1 branch-local handoffs, the three existing authoritative data documents, `PublicationSnapshot::TABLES`/`RESTORE_TABLES`, current Exhibition chronology/readiness and the existing catalog exporter. Added the evidence/owner navigation to Data Model, corrected stale manual Exhibition ordering, and cross-linked Eloquent's source graph to the physical-catalog qualification. No duplicate audit or manual created. The exporter source returns catalog metadata and FK arrows, not cardinalities, migration status or a measured bloat result; the physical qualification must add those evidence boundaries. No freeze or execution authorization was recorded in either worker handoff.

When the exact Dev freeze and required authorizations are declared: reconcile Docs-3 findings against the frozen source, ensure `docs/DATA-MODEL.md`, `docs/architecture/eloquent-relations.md` and `docs/architecture/schema-evolution.md` describe one coherent current domain/SQL model, link only the useful versioned diagrams/catalog, remove stale/redundant claims or generated artifacts, verify local links and professional English presentation, and prepare the separate **reviewed, path-filtered** Docs→Dev transfer. The old October Eloquent graph must not be presented as a verified physical SQL ERD. Document table/constraint provenance and distinguish source-only versus executed catalog evidence.

Do not request or run CI, native generators, database tests, deployment or any protected data operation implicitly; they require the accepted freeze and separately authorized safe execution. Do not write to Docs-3 or Testing-1's worker records; coordinate by their branch-local handoffs.
