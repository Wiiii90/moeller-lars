# Docs Worker 1 — active

**Slot:** `docs-1`, lease **6** on the [Docs roster](../roster.md). Replacement chat explicitly resumes the existing assignment on 1 December 2026.

## Assignment

Continue bounded source-first reconciliation of current `dev` behavior into existing canonical documentation and shared worker methods on `docs`. Consolidate obsolete prose and links rather than create parallel owners. Docs Worker 2 owns the focused navigation/hierarchy slice; coordinate overlapping files.

## Current evidence

- Previous selective publication: `dev@d903569fa972fc049a1a52e2e5c43947a9c4c757` (26 October 2026). No new transfer authorized. Detailed prior reconciliation chronology remains in the previous version of this record at `7fbbd6e7f9284dd1bb9953b28976d5f6ad5eb273`.
- Existing canonical Admin, Public, Media, Journal, Publication, Data Model and architectural contracts have undergone numerous bounded source corrections. Latest Docs-1 completed source slice: `dev@6a85476e`, Admin Storage performance and its separately paged library versus potentially broad capacity/reference analysis. Public presentation slice reconciled against `dev@280b3e4b`: shared browser-tab title separator and escaping, restored native scrollbar with symmetric reserved gutters and outstanding gutter background acceptance, retired Blog decoration with retained editorial composition (`docs/public/site.md`). Other recent owner pins: `dev@8ffcc2b1` for MediaAssetPicker (16 initial/30 subsequent, demand pagination), Material catalog and Activity adjacent edit grouping; `dev@1a95bc30` for Notification Activity context policies and indexed media-reference ownership.
- Earlier source reconciliations describe protected native Home, flat Custom Page Layout/Empty Space and embedded Page ownership, partial Exhibition dates and date-free Vernissage, per-usage video inheritance, 16-table Publication row-diff Commit and confirmed-ID Revert under lock, optional Rights and mandatory preview variants, logical media deletion with cleanup outbox. Historical generated graphs and source inventories remain explicitly pinned, not regenerated or presented as current execution.
- Prior remote link review was bounded; the native documentation checker, generators, browser/runtime, database and Continuous Integration checks have not run. The old October source import is not current application parity.

## Outstanding source findings and gates

Recheck before treating any earlier finding as still open:
- Artwork Unpublish Undo inverse still invokes removed `ArtworkPublicationService::mediaReady()` in `ArtworkEditorialService::publish` (reconfirmed at `dev@750f5154`; also called directly by existing Integration tests; architecture/artwork-gallery-publication and lifecycles owners).
- Hidden Exhibition Description Rich Text media eligibility/readiness discrepancy in PublicMedia and JournalEntryMediaService (Media and Public Security owners). The former Custom Page Layout ancestry mismatch was fixed on Dev; isolated negative/positive public media regression not executed.
- Runtime source concerns: `/app-release.json` outside Apache DocumentRoot and Matomo entrypoint's legacy-only enable variable (architecture/application-runtime-boundaries owner).
- September 15 version backfill historically depends on mutable Publication snapshot table list (schema-evolution/Data Model owners).
- All above are source findings only, not observed runtime failures. Do not edit application code. Keep browser acceptance and Testing integration distinct.

## Next

Continue the finite recent Dev delta `6a85476e..280b3e4b` (Public scrollbar/title/Blog decoration completed). Artwork readiness projection now reconciled in architecture/artwork-gallery-publication at `dev@750f5154`, including preview reuse and retained Undo defect. Exhibition chronology and paginated Cover projection reconciled at `dev@76121aae` (Exhibition, Public, Tables Journal-only and Performance owners); newer single-gutter/painted-frame scrollbar source correction incorporated. Docs-3 owns migration invariants; leave navigation/hierarchy to Docs-2. Shared catalog render-time callbacks and full Add/Edit Description panel reconciled at `dev@b20f2dc4` (Controls and Dialogs); compact Stage remains unchanged. Public caption arrangement/direct Storage Hero, Journal media sizing and stepped-gallery lifecycle, and Rich Text canonical image dimensions reconciled at `dev@f19ebc7f` (Public and Rich Text owners); fixed obsolete Blog/Exhibition presentation counts. Next review the remaining finite Journal list/embedded-content optimizations and verify earlier unresolved source findings before freeze handoff. Recheck the relevant existing canonical owner and actual source, commit coherent English-only corrections with verified lease/head, and keep this checkpoint compact. Final full source/links/generated-artifact reconciliation and selective publication require the distinct user-approved freeze and transfer gate. No CI, deployment, protected environment access or native execution authorized.
