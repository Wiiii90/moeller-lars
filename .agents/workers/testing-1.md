# Testing Worker 1 — Dev snapshot reconciliation (2026-11-30)

- **Ownership:** Testing Worker 1, active ChatGPT worker on `testing`, **lease 4**. Begin substantive user replies with **"Testing Worker 1"**. The local Codex executor only performs delegated local runs and scoped authorized fixes; this worker owns test architecture, authored code/test review, acceptance assessment and user reports.
- **Last integrated/green baseline:** `f54041ee4b75140380b543bf1a37185cc5dbd2aa` on Dev, from the qualified Testing source `f0d168b22437668a29485ae308880e09831c4447`. Prior full green suite applied to that **historical** code only.
- **Pinned Dev source snapshot imported in this preparation commit:** `e1218132aa05b8cbb954b97a6f0901bf472220a6` (active Dev, not frozen). Imported current Dev application, runtime/configuration, migrations, public/admin frontend, product documentation and directly affected scripts, while **preserving all Testing-owned tests, roster, worker records, policies and testing-preview scripts**. No tests were run. The old Testing preview continues to pin the old qualification and is not evidence for the new source.
- **Cumulative scope from `f54041ee` to this Dev snapshot:** 465 changed files; app 205, migration 46, Blade 97, CSS 34, JavaScript 19, tests 25. Dev's changed test files remain on Dev and must be curated before adoption; do not blindly overwrite Testing's canonical suite.
- **Status:** Eight registered Dev workers are concurrently active. Product code is still changing. Snapshot parity is preparation, **not** release readiness, database migration execution, browser acceptance, or a request to freeze Dev.
- **Database safety:** Automated database-writing suites run only against a positively verified independently disposable PostgreSQL 17 with isolated files/cache/sessions/temp, never the persistent local Dev/Testing preview database, Validation, or Production. Manual local previews may share the existing local database as accepted. No CI, deploy or Main promotion.

## Bounded work plan / priorities

1. **Migration & publication integrity:** 46 new migrations after the previous baseline introduce schema/content cutovers and identity changes. Inspect the chain for fresh/incremental safety, legacy/history compatibility, user preferences, Exhibition directories, Gallery Hero and Custom Page embedded modules. Publication Commit/Revert has been substantially rewritten (Dev Worker 7); prioritize Working/Committed row parity, atomic rollback, historical checkpoints, media retention and genuine concurrent public reads. Coordinate product defects with Dev Worker 7.
2. **Shared Stages & dialogs:** Gallery, Gallery Hero, Journal/Exhibitions/Blog, Pages/Custom Pages and General share Stage tabs, live preview, AdminPanelControl and AdminDialog. Canonical observable checks: immediate tab switch without waiting for Livewire, correct editor identity and draft preservation, Discard/Submit, focus/Escape, record navigation, no-op/audit/notifications. Dev Workers 6 and 8 own shared behaviors; feature owners still own their pages.
3. **Pages / Custom Pages:** New independent child-page/module model, sidebar hierarchy, Name links, page/component stable identity, nested editing, reordering, deleting and Public display; Dev Worker 2 has open browser and hydration acceptance.
4. **Gallery & media:** Hero Artwork configuration, List/Dense Add Artwork, upload queue, Submit auto-publish preference, partial dates, media/ALT, safe deletion, rights artifacts, audit and preservation; Dev Workers 4, 8 and 10.
5. **Journal/Public/General/Analytics:** Blog and Exhibition Stage/catalogs, public carousel/gallery/list/viewer, accessibility and navigation, General appearance/help/legal, reporting cache availability, settings/permissions and site-wide navigation; Dev Workers 1, 5 and 7.

### Preparation method

- First inspect the **current Dev source** and existing canonical test owner/fixtures; avoid one test per commit or layout-pixel regression tests.
- Compare Dev's 25 changed test paths to the retained Testing suite, adopting only relevant, reliable assertions; retire obsolete tests after preserving valuable contracts.
- Work in finite vertical batches (mutation, persistence, rejection/no-op, publication, user feedback), and record exact source SHA. Coordinate newly observed product bugs with the assigned Dev owner, not Testing app-code patches.
- No new global full test campaign or freeze until the user expressly selects a candidate. Targeted isolated execution with the helper only when appropriate and authorized; owner reviews every correction.
- Before a later transfer, check fresh Dev HEAD, reconcile remaining changes, run the final isolated qualification on the **exact** frozen candidate and obtain user approval for integration. Never copy Testing worker or preview state to Dev.

**History:** Earlier Testing Worker 1 handoff and qualified result are preserved in Git history, notably `46ce889a780598c09794e444c0d0dc5a62dcacbe`.

## Preparation slices completed (2026-11-30)

- Authored a focused Publication commit regression in the canonical integration test: a framework-timestamp-only edit must remain non-pending; after a real edit Commit must copy complete rows across all 16 tracked Working/Committed tables, including timestamps, and produce a restorable checkpoint.
- Authored a migration cutover test for stable Custom Page component identities: separate Working/Committed drafts, identical deterministic IDs, retained content, unchanged immutable checkpoint payload/hash and repeat migration idempotence.
- Replaced the obsolete Exhibition Vernissage visibility test with the accepted permanent-date/legacy-text behavior; removed retired Skip Home and Gallery Artwork divider test files. The features and their persisted columns were intentionally removed on Dev.
- **Verification:** Owner has reviewed the target application and test sources. PHP, database and browser tests have **not** been executed. These tests are provisional until an independently disposable PostgreSQL 17 runtime is used. No application source changes, Dev mutation, CI, deployment or new freeze.
- **Next:** Reconcile the remaining historical test contracts for the new layout/module/gallery identity model, then cover Publication rollback, row insert/delete and concurrent Public reads after Dev Worker 7 finishes the active Publication change. Recheck new Dev HEAD before the next snapshot; do not silently assume source parity.

- **Additional Publication contract:** Both successful Revert integration scenarios now explicitly pass the selected LIVE checkpoint ID. A new stale-selection test verifies that another Commit makes the previously selected Revert invalid without changing Working, Committed, the current LIVE head, Activity or stored checkpoint count. Source reviewed, **not executed**.
