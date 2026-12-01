# Testing Worker 1 — active preparation (2026-12-01)

- **Owner:** Testing Worker 1, active on `testing`, **lease 5**. Only this registered chat owns test design/review; local executor is a helper.
- **Last accepted green baseline:** Dev `f54041ee4b75140380b543bf1a37185cc5dbd2aa`, qualified Testing source `f0d168b22437668a29485ae308880e09831c4447`; those green runs do **not** qualify later commits.
- **Latest imported production snapshot:** Dev `50998968a1aeca3eeea8bdff64c4b33d91028960`, advanced from `14a3713e402936a5f047c720e89a5852571db752` (1 commit / 7 source paths: unified Admin Help/tooltip interactions and shared labels). Earlier Vernissage and Custom Page snapshots also reconciled. Dev tests/worker data excluded. Dev active; source parity provisional.
- **Execution:** No database, PHP, JavaScript or browser tests have been run in the current preparation phase. Never imply success from source review. No new freeze, selective transfer, continuous integration, deployment or release approval.

## Curated canonical tests (source-authored, not executed)

- Publication Commit/Revert integration: timestamp-only no-op, complete 16-table Working/Committed row parity, historical checkpoint restoration, stale Revert selection, mixed insert/edit/delete Commit, storage immutability and atomic rollback of failed copy.
- Migration: deterministic Custom Page component identities in Working/Committed, historical checkpoint/hash preservation and repeat cutover idempotence.
- Custom Pages: reorganized canonical editor, component, listing and ordering suites for named Rich Text/Layout/native embedded pages; page-size/filter selection; stale identity/authorization; stage/discard/save/audit; Empty Space unit/value validation; Gallery-owned child deletion atomicity and borrowing rejection. Deleted tests for retired component types/controls.
- Exhibition Vernissage: replaced obsolete visibility expectation with persistent date/legacy-text behavior; removed retired Skip Home and Artwork divider contracts.
- Artwork migration suite consolidated under `tests/Migration/ArtworkMigrationsTest.php` (renamed old date-only owner): legacy description defaults remain visible across Working/Committed, saved Rich Text remains independent, and forward-only rollback retains authored visibility. Source-authored, not executed.
- Dec 1 shared Help controls: extended the existing Admin dialog Playwright owner for one-at-a-time native tooltip popovers, hover/click/focus, Escape and unchanged General navigation. Source-authored, no browser execution; nested-scroll and responsive alignment still require actual acceptance.
- Dec 1 Vernissage persistence: expanded the existing Exhibition date migration owner (renamed `ExhibitionDateMigrationsTest.php`) to assert the timestamp→text cutover across Working/Committed, historical checkpoint immutability, clock-only values, database invalid-input rejection and deliberate forward-only down; expanded the shared editor Feature owner for time-only roundtrip, no-op, invalid input and unrelated partial-date preservation. Source-authored, not executed. Kept the rejected SQL assertion behind a PostgreSQL savepoint; dropped obsolete `show_vernissage` editor assertions and made explicit address overrides the owner of manually authored locations.
- Dec 1 public Vernissage: expanded CommittedPublicReadTest.php to cover date-free opening, unpublished Working change and explicit removal, with original public value retained until each Commit; exhibition dates remain independent. Not executed.
- Dec 1 Stage editor: renamed the existing Exhibition Organizer editing owner to ExhibitionEditingTest.php to cover the full shared editor. Added real New/Selected Livewire forms with protected staged HTTP preview, no writes before Submit, Discard, directory creation only on Submit, explicit Vernissage clear and preserved hidden address; not executed.
- Dec 1 fixture review: explicit manual address override for map autosave; existing directory selection isolates the Exhibition audit from preset creation; Vernissage checks current unsaved attributes and explicit 12/24-hour settings with timezone-independent wall-clock display. Not executed.
- Dec 1 Vernissage contract: extended the existing `ExhibitionVernissageTest.php` for clock-only/offset-stable instants and invalid values, and the canonical JS date-picker owner for timezone-preserving date ↔ clock switching, 12/24h entry, no-op event counts and nonexistent daylight-saving civil time. Not executed.
- Dec 1 source snapshot: extended the existing Exhibition organizer suite with Venue/Organizer whole-address fallback, independent website priority, override reset and no-op audit; extended Gallery Artwork Rich Text editing with disabled/re-enabled visibility, retained authored text, persisted form state and no-op audit. The existing Committed Public Read owner now also checks Preview vs LIVE suppression, no hidden metadata leak and publication-gated restore. Not executed.

## Open test-design/Dev issues

1. **Potential historical data loss, Dev Worker 2:** `CustomPageSetting` canonicalizer's Contact Form handling drops legacy `form_state` / `status_text` values, although migration/restore tests require retention. Do not weaken assertions before confirming historical compatibility and explicit user acceptance.
2. **Next bounded contracts:** review shared Admin Help interaction interplay with date picker; reconcile obsolete manual Exhibition ordering tests; preserve authored tests pending isolated qualification; keep source snapshots fresh; inspect actual owners and consolidate instead of adding independent incident files.
3. **Publication:** after Dev Worker 7 finishes active revisions, review rollback, inserted/deleted row parity and true concurrent Public reads against final source and canonical runners.
4. **Other outstanding areas:** Gallery/media state, Stage/date-picker/dialog interactions, Journal/Public flows and new shared frontend behavior. Dev workers own application defects.

## Gate and safety

- Review new Dev HEAD and full cumulative source changes from the last imported snapshot before each bounded sync; do not overwrite Testing-owned tests or roster/worker data. Compact this record, not append a diary.
- Full qualification only after a **user-declared Dev freeze**, exact source parity and independently disposable PostgreSQL 17/files/cache/sessions with positive isolation proof. No destructive tests against persistent preview, Validation or Production. No CI without separate instruction.
- After actual approved qualification and review, request selective transfer of curated tests; no branch-history merge or promotion to main.
