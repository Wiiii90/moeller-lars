# Org — current project state

This is the compact live organizational state for the single `org` chat on `dev`. It is not a transcript. Replace superseded facts instead of appending history.

## Completed historical milestone — v0.4.0

**Accepted on 2026-11-19 with a retrospective technical handoff boundary of 2026-11-09.** The project owner accepted the sufficiently stable v0.4 core and the previously reviewed Testing qualification without a repeated full-suite run on the later, rapidly evolving `dev` head. The exact tested snapshot was `f0d168b22437668a29485ae308880e09831c4447` on Testing; the reviewed application/test transfer to `dev` was commit `f54041ee4b75140380b543bf1a37185cc5dbd2aa` on 2026-11-09.

All 17 v0.4 issues now have zero open issues. #198 functional signoff, #199 historical qualification (Unit/Integration/Feature/Migration/JS/Browser/PHPStan/Pint evidence) and #214 milestone notes were closed **completed on 2026-11-19** with explicit evidence-limit comments. The technical milestone summary is in #214; these closures do not claim a historical Production release or an exact `main` verification. No Dashboard deployed-release announcement, Git tag, `main` promotion, history rewrite, workflow dispatch or Validation mutation was performed for this closeout.

**Milestone container closed, release not yet finalized:** on 2026-11-19 the operator confirmed Milestone #13 `v0.4.0` is closed with 17 closed / 0 open issues. The user later chose to establish a **new official v0.4 code/release boundary on a current integrated Dev candidate**, rather than promoting the 2026-11-09 historical marker. That marker remains the earlier Testing evidence, not the planned `main` target. When the final candidate is selected and qualified, reconcile the existing #198/#199/#214 closeout records and release notes to its exact source/evidence; do not silently represent the 2026-11-09 qualification as covering later commits. This decision does not reopen the GitHub milestone by itself.

## Active development milestone — v0.5.0

v0.5 preparation and artist-feedback development have overlapped with the as-yet-unshipped v0.4 code release. By the owner's 2026-11-19 decision, the integrated current candidate and the Testing/Refactor improvements selected for the upcoming `main` promotion will form the **official v0.4 release boundary**. Treat post-2026-11-09 Home/Pages/Gallery changes as part of that final v0.4 source once selected; do not categorize them exclusively as v0.5 merely because they occurred after the historical Testing handoff. The eight v0.5 Production-readiness Issues remain open. No v0.5 release candidate or Production cutover is authorized.

Eight currently open v0.5 completion gates:
- #31 protected Biography/Exhibitions/profile reconciliation;
- #34 exact-candidate public/editorial regression comparison;
- #38 authoritative matching DB/original-media backup and isolated restore proof;
- #39 exact v0.5 Production-candidate GO/NO-GO, including prior v0.4 main promotion;
- #57 Analytics against real aggregate data;
- #59 Storage capacity/quota in the target runtime;
- #122 real Contact mail-delivery acceptance;
- #209 artist-approved Validation-source clean Production target, with source accounting/content freeze and sanitization.

**Cutover boundary:** v0.5 ends with reproducible Production target and exact candidate GO/NO-GO under #209/#39. Artist editorial approval #40, application-side Production traffic-switch validation #41 and post-cutover stabilization #42 are assigned to a **different later cutover milestone**. Platform owns the actual traffic switch and rollback separately (platform #11 and related gates). Do not conflate a Validation refresh, v0.5 candidate approval, editorial approval and Production cutover.

## Validation

Protected Validation is an active pre-release/editorial environment whose database and canonical originals must be preserved across ordinary preview updates.

For a requested new Dev preview, resolve the exact fresh `dev` SHA and use the established two-stage release contract:
1. `scripts/validation-preview.ps1 <exact-sha>` builds/publishes the exact preview image;
2. the platform Validation update consumes that same exact SHA.

Do not record private host/access details here. On 2026-11-20 the operator supplied the successful first Validation update output after using the preview/update sequence targeting Dev `18361ba874896a3b3078bacc4ac2b9cf4d1f3c46`. The running app and Pulse images matched digest `sha256:bf3002bbf8facb6430bcecf119bd52cf842502807c9556963fb5ca2caac1ec09`. The app and database reported healthy, Pulse and authenticated ingress were active, and the database container had stayed up across the update. The output alone does not prove the embedded Git source SHA, migration/media verification, or a matching recoverable backup. This is the first preview, not the final qualified `main` release.

## Local artist-state mirror from Validation

**Completed rehearsal, 2026-11-18 (user-supplied operator output):** Validation's logical PostgreSQL dump and private media archive were transferred with matching SHA-256 checksums, then imported into the persistent local preview database/media mount. The import reported 768 extracted media files. Local `dev@5889f6bd56f5e47984f70e74e31053866b767397` started successfully, all listed forward migrations through `2026_11_18_000002` were marked Ran, and `php artisan media:verify` reported `ok: true`, 269 MediaAsset rows checked, zero failures. Preview startup/health passed; **artist/browser acceptance is not yet confirmed**.

The source Validation database/media remain unchanged by this read-only export. The local mirror is a development/migration rehearsal, not a cutover candidate or a substitute for the independent Production backup/restore gate #38. Later Validation edits require a fresh matching data/media copy before an exact rehearsal; deployment still applies forward migrations independently to then-current Validation data.

**Cleanup outstanding:** after the user verifies the local health and the staged cleanup command succeeds, confirm deletion of only the temporary transfer archive, redundant local-playground backup and former local media directory. Do not assume deletion from a command being provided. Server-side temporary export cleanup was prescribed but is not independently confirmed.

## Main / repository-history gate

Before the next approved promotion to `main`, remove the historical public ADR infrastructure material from reachable Git history. The user decision is made: the old ADR content should be removed from history, not merely deleted from the current tree.

Do **not** interrupt ordinary active worker development for this now. Perform the coordinated history rewrite only at the later pre-main write-freeze, covering all relevant branches/tags/refs and follow-up clone/cache reconciliation. The current release contract owns the mandatory reminder.

The shared protocol now also forbids concrete private operational topology/access details in the public application repository so this class of exposure is not repeated.

## Retired shared Stage worker — coordination handoff

Dev Worker 6 (lease 45) retires by explicit owner instruction at source baseline `37033ee2a4ee10e14d4d60e27e91f6ff4257a11a`. Its temporary record and active roster row are removed atomically; earlier source commits and the previous record remain in Git history. Shared Stage ownership is now unassigned. Org owns coordination of these outstanding gates with the project owner; the following existing scopes identify the appropriate counterparts, not new worker assignments or authorization to begin work.

- Pages and Custom Pages (Dev Worker 2 scope): complete the remaining positional component actions, batch placement/identity conflict review, dirty-draft parity and unsaved Pages Preview; re-evaluate the current implementation before changing it. The component identity migration and protected preview snapshots are already committed.
- Shared Stage interaction and geometry (future explicitly assigned owner): reconcile the selection/active-editor/Auto-focus contract, same-document focus versus actual content reload, pinned draft identity, session retention and common editor frame. Preserve browser-local tab switching and the intentionally independent Hero source selection. Check selection marks, rapid selection, disabled Auto-focus, scrolling, popup clipping, heading spacing and Hero toolbar.
- Shared controls (Dev Worker 8 scope; Journal Dev Worker 1 and Gallery Dev Worker 4 for direct consumers): verify independent disabled-panel disclosure, initial hydration and resets, disabled rich-text/media interactions, shared Help alignment and deliberate activation, catalog popup visual parity. The final PanelControl accessor regression correction is `eb781ad`; actual Exhibition Edit acceptance was not established. Do not revive the getter/setter or consumer-specific compensations.
- Testing workstream: qualify the exact accepted integrated candidate, including forward migration and historical checkpoint restoration, ordering undo and duplicate-component identity, draft retention and atomic batch failure, the above browser cases and scroll-edge fade with native scrollbar variants. Dev Worker 6 performed source review, not runtime acceptance.
- Docs workstream: reconcile accepted contracts against current source at its normal publication gate. Durable disclosure and Help invariants are captured in the existing Dev skill; avoid duplicating them in new manuals.

No deployment, test execution, branch promotion, or new task assignment is authorized by this retirement.

## Retired Pages and Custom Pages worker — coordination handoff

Dev Worker 2 (lease 50) retires by explicit owner instruction on 2026-12-01 at checked Dev baseline `1a95bc30a39376e93227f80232910634afce7de0`. The temporary record and roster claim are removed atomically; its exact prior contents and all implementation commits remain in Git history. Pages and Custom Pages feature ownership is now unassigned. Org owns coordination of remaining gates with the project owner. The named existing scopes below are coordination counterparts, not new assignments or authorization to begin work.

- **Pages / Custom Pages, future explicitly assigned owner:** preserve real owned Gallery, Hero Artworks and Journal child Pages, dashed Admin-sidebar connectors, Name-only editor links without underlines, muted child identities, and no embedded editor nodes in ordinary Pages ordering or public navigation. Keep the Layout dialog drag-only, Full width as an explicit root choice, Empty Space with Name/Height/Unit and no heading or mobile override. Source changes are committed, but native child lifecycle and ownership-aware ancestor-tree deletion, stale draft/area conflicts, direct rendering endpoints and full Preview/Public parity remain to be qualified. No same-Gallery continuation across Layout areas was authorized.
- **Hierarchy acceptance (future Pages owner, shared sidebar counterpart Dev Worker 6):** user confirmed first-child nesting from below and placement after a group now work after `a76840e2c6`. From above, root placement is acceptable. Preserve the invisible native receiver and actual receiving group; only the existing horizontal line for sibling placement and the opening for nesting are permitted. Final divider correction `9831ee4bea` is source-verified, not user-accepted. No left stripe, caption, extra frame or second drag owner.
- **Legacy component cleanup (future Pages owner, Publication counterpart Dev Worker 7):** `bad5afbd0f5` permits retaining/unpublishing an existing unavailable reference and removing the document entry without deleting historical module content or unrelated pages. New/published references must remain valid; no automatic recovery of unavailable editors. The user's actual historical Hero entry has not been inspected or changed, and the final fix has not been accepted in the running application. A data-safe cutover must account for preserved historical local-module records and checkpoint restoration before removing their schema. Native child content deletion protections remain mandatory.
- **Journal / shared controls (Dev Workers 1 and 4 for direct consumers, Dev Worker 6 for sidebar/related shared presentation, Dev Worker 3 for notification contracts):** retain free-text catalog entry, immediate filtering and full-list chevron, no example-domain placeholder, Venue-first whole address and independent Website with Organizer fallback, manual overrides, central Help alignment and smooth accent glow. Preserve accepted changes from subsequent owners. Vernissage supports date-free civil time without invented dates, immediate commit rather than Apply; `8f42834aae` introduced a forward-only PostgreSQL migration for Working/Committed. Verify actual current migration and checkpoint compatibility with Dev Worker 7 before release; the retiring worker did not run it.
- **Testing workstream:** qualify the exact integrated candidate, including all four embedded page types, nested ownership, publish/unpublish/delete (single/bulk, invalid and no-op feedback, legacy fixtures, rollback), Empty Space validation/default 80 px and 1–2000 px / 1–100 vh limits, Stage placement and dirty drafts, Layout resizing/last Layout removal, root and populated/empty-child drag gestures, same-gesture last-child removal and persistence on reload, date-free Vernissage migration and old checkpoint restore, and catalog/Help browser interactions. Adjust existing ordering driver to the actual receiver geometry and existing validation expectations to the central error notification contract. Isolated checks recorded in the historical worker file are not integrated application, browser or database qualification.
- **Docs workstream:** reconcile existing `docs/admin/tables.md`, `docs/admin/ui.md` and relevant component/date/publication sections against current accepted source; retire stale Image-child/module-table instructions. No new parallel documents. The reusable hierarchy feedback rule is consolidated in the existing Dev skill.

No deployment, database mutation, migration execution, test-suite execution, branch promotion, or new worker assignment is authorized by this retirement.

## Retired Admin Sidebar and confirmation worker — coordination handoff

Dev Worker 6 (lease 56) retires by explicit owner instruction at checked Dev baseline `280b3e4bee1a42f1f2075f4106b8b71293e38070`. The temporary record and active roster row are removed atomically; implementation commits and the former record remain in Git history. Shared Admin Sidebar and confirmation presentation ownership is now unassigned. Org owns coordination with the project owner; the following existing workstream scopes are counterparts, not new assignments or authorization to begin work.

- **Sidebar:** compact spacing (`9614225c`), recursive connector-column correction (`6a85476e`). Testing should verify the parent-icon center and connector origin coincide at every depth, including active and inactive ordinary/embedded child pages, and preserve root alignment, icon/row sizes, disclosure controls and solid/dotted distinctions. No real application browser verification was completed by this worker.
- **Confirmations:** consequence content (`48cd98a8`), concise text and named child impact (`139cf444`), shared native body below header divider (`fdd07599`). User approved the final presentation. Testing owns qualification of the integrated candidate: no heading-only confirmations, body text and cascade list below the divider, no duplicate description, retained existing reference review and form controls, single/bulk ordinary and embedded deletions, stale references, conversion, bypass preference with and without actual owned child pages, and domain validation/rollback. User approval is not an automated regression result.
- **Docs:** the directly superseded confirmation-header rule and sidebar geometry are consolidated into their existing Dev-side product owners at sign-out. Reconcile these targeted changes with the active Docs branch before its eventual publication; no new parallel manual.
- **Org / future explicitly assigned feature owner:** indirect cascade communication beyond owned child pages, including Gallery unpublish removing Hero source memberships, was identified but not comprehensively reviewed or implemented. Coordinate with the relevant Gallery and publication owners only if the owner assigns that scope.

No test execution, deployment, branch promotion, data mutation or new worker assignment is authorized by this retirement.

## Retired Journal worker — coordination handoff

Dev Worker 1 (lease 52) retires by explicit owner instruction at checked Dev baseline `55315872be3502a7af0f471912ac4f77131efa80`. The temporary record and roster claim are removed atomically; implementation commits and the former record remain in Git history. Journal feature ownership is now unassigned. Org coordinates outstanding gates with the project owner; these are coordination counterparts, not new assignments.

- Testing workstream: qualify the current integrated Journal candidate, including the shared date picker and Help lifecycle (opening, switching, repeated opening, clearing, selection and single native change event), date-free Vernissage and checkpoint restoration, catalog and override details, shared Gallery media editing, Stage drafts and publication eligibility. Check Blog alternating layout without synthetic decorations (commit `09adab40`), Exhibition gallery lane, stable Carousel arrows and three/five visible positions. The retired worker's source and isolated interaction/layout checks do not establish full application or browser acceptance.
- Docs workstream: incorporate the latest targeted Dev-side corrections in the existing controls, Exhibition and Public contracts at source synchronization. Reconcile remaining Journal settings, directory and editor details against actual source; do not reintroduce the retired Blog ornaments, Vernissage cutoff or old Carousel thresholds.
- Org / future explicitly assigned Journal owner: resolve only subsequently reported implementation defects. Gallery counterpart Dev Worker 4 retains its own catalog consumers; Publication counterpart Dev Worker 7 retains migration/checkpoint coordination. No new assignment or deployment, test-suite execution, database mutation or branch promotion is authorized by sign-out.

## Retired Notifications and Activity worker — coordination handoff

Dev Worker 3 (lease 54) retires by explicit owner instruction at checked Dev baseline `76121aae352280c6d28fb7f58d9f022fd56b122b`. Its temporary record and roster claim are removed atomically; the implementation and former record remain in Git history. Notifications and Activity feature ownership is now unassigned. Org coordinates the remaining gates with the project owner; the following counterparts are not new assignments or authorization to begin work.

- **Delivered source changes:** fixed-height single-line header across statuses (`59eb3534`), font-relative icon alignment (`572d52c9`), consecutive identical non-audit message grouping and removal of the nine-audit context cap (`4e702198`), complete linked Activity viewer (`764d6c19`), confirmed partial-outcome and independent Storage feedback semantics (`05867b66`, `a060706a`), and ordering groups using the canonical Activity projection (`1a95bc30`). Isolated Chromium typography geometry checks used representative icons; actual application browser acceptance and integrated runtime are unverified.
- **Testing workstream:** qualify the exact integrated candidate: four header statuses, real icons/font baseline, long and narrow messages, modal and navigation/queue/dismiss lifecycle; consecutive identical errors/warnings/info versus differing reason/entity/recipient/status or intervening entry; pinned rows, page boundaries and individual/group open/read/pin/delete/select; canonical ordering projection boundaries; single/multiple and greater-than-nine audit IDs, one action message and event, lazy aggregate details for every surviving reference (including missing history and recipient isolation); actual Gallery/Journal/Pages/Storage partial outcomes, rollback/no-op and post-commit cleanup, independent capacity warnings and failed deletion-preference persistence. Test stable source ID header repeat behavior separately from mailbox idempotency. No full application suite was run by this worker.
- **Docs workstream:** reconcile the targeted current Dev notification contract with the active Docs version and the existing architecture transport and Activity contracts; retain the three Activity-context policies, exact-message grouping (not deduplication), linked detail projection and canonical ordering identity. Avoid resurrecting the retired multiline error layout or nine-audit cap. No parallel manual.
- **Org / future explicitly assigned Notifications and Activity owner:** comprehensive mutation coverage and semantic edit classification beyond the current suffix rules remain open. Verify every relevant action's change/no-op/rejection/partial/bulk outcomes; complete failure reasons and stable semantic target context, especially Custom Page placement failures (Pages ownership currently unassigned). The screenshot's repeated titles did not establish identical targets/reasons or duplicate gestures. Legacy identical payloads group as messages only. Audit linkage for upload feedback across requests and stable-source repeated header emissions still need source/runtime review. Coordinate Gallery/Storage/Publication with existing Dev Workers 4, 5 and 7 only within their actual scopes and the project owner's authorization.

No test execution, deployment, branch promotion, database mutation or new worker assignment is authorized by sign-out.

## Cross-workstream / live-file hygiene

Org does not duplicate active worker assignments; inspect the owning branch roster when needed.

Current audit (2026-11-03, later pass):
- **Dev Worker 2:** materially improved to about 7.7k characters and organized around current media invariants plus one grouped Testing handoff. Durable media lifecycle rules reached the Dev skill. One final dated cross-worker startup note can disappear once handed off; otherwise healthy.
- **Dev Worker 3:** correctly retired. Roster row and `.agents/workers/dev-3.md` are both gone, so slot 3 is actually reusable. Durable Rich Text lessons/tests were handed to Testing before retirement.
- **Dev Worker 4:** mostly healthy and current, but contains a concrete contradiction: top/state says the local Artwork migration was reported successful (Batch 76), while final `Next` still says “Migration not executed.” The same file also names retired Dev Worker 3 in ownership/deferred text. Must reconcile these stale statements on its next write. Content size (~9k) is acceptable only if duplicate implementation bullets continue to collapse as acceptance advances.
- **Testing Worker 1:** clearly improved to about 5.4k characters and consolidated old reconciliation history. Current source-parity evidence, media handoff and Rich Text handoff are distinguishable; execution limits are explicit. It still has two current handoff sections, but both are genuinely active acceptance groups rather than old chronology. Healthy for now.
- **Docs Worker 1:** remains the largest unresolved token sink (~14.6k) and has not been compacted since 31 October. It still carries completed October transfer history, obsolete setup milestones and old source baselines. Its durable work itself is strong; before new Docs work the owner must promotion-aware compact to current reconciled baseline, unpublished durable deltas, verification limits and next publication gate.
- **Refactor Worker 1:** healthy and compact (~2.3k). It now collects user-supplied future-sweep observations explicitly as unverified examples, not established bugs; current Refactor skill captures the general schema-evolution/compatibility lesson. No application refactor is falsely claimed.

**Protocol propagation:** the promotion/compaction method is present on `testing` and `dev` but pending on `docs` and `refactor`. The **source-first worker onboarding rule** is now published on `dev`: new workers with a named area must inspect current feature code after registration, before giving substantive advice; this is read-only orientation rather than an automatic task. Branch-local `testing`, `docs` and `refactor` protocol snapshots have not yet received that rule. Publish through the reviewed, branch-safe method synchronization before claiming it applies across every role branch.

## Repository language hygiene

Project rule: **all repository-authored prose is English only**. German is acceptable only as intentionally preserved product/source content, locale data, proper names or verbatim artist text, never as explanatory documentation/process prose.

Audit on current `dev` found a real violation, not just isolated wording:
- `.agents/workers/dev-1.md` contains extensive German live-state prose and must be translated/compacted by its owning worker on its next substantive write.
- Dev Worker 2, Dev Worker 4, current shared skills/protocol, Org state and the sampled main product/operations documents are English.
- `docs/admin/dialogs.md` contains a mixed German section.
- Numerous permanent `docs/architecture/*.md` reports are predominantly or materially German, including Activity/Undo, notification transport, publication calls/working operations, runtime boundaries/entrypoints, Artwork/Gallery publication, Eloquent relations, Exhibition map, import boundaries, inventory, Journal lifecycle, lifecycles, media cleanup, PHP source audit, Publication, schema evolution, structured components, UI surfaces and Public security/SPA lifecycle.
- `docs/public/rights-privacy.md` contains at least a mixed German subsection; `docs/migration/invariants.md` has at least one German heading-fragment dependency.

This is now a **Docs normalization gate**: translate in place to English, preserve technical/source meaning, update heading-fragment links where necessary, and do not create duplicate English copies. Because the active Docs branch owns durable documentation, Org records the gate rather than rewriting that branch's canonical corpus itself. The English-only rule is published on `dev`; the Docs branch must receive the reviewed shared-method update as part of its next synchronization.

## Immediate organizational objective

**Approved two-pass Validation and official v0.4 release sequence (2026-11-19):**
1. **First preview update completed on 2026-11-20** with the operator-requested Dev source `18361ba874896a3b3078bacc4ac2b9cf4d1f3c46`; successful platform health and immutable image digest are documented above. This is not a final freeze; newer `dev` commits are not implicitly deployed.
2. **First-pass follow-up:** verify exact embedded source, forward migrations, media integrity and one matching independently recoverable Validation database/original-media point. Platform health alone does not prove those requirements. Keep checks bounded and preserve the artist's PostgreSQL/media state.
3. The user will perform short manual Validation/browser/editorial checks while Testing catches up on the chosen source. Integrate reviewed Testing changes and any approved Refactor corrections via the branch-safe workstream protocol; those changes may create a **different final source SHA**. No extra CI/workflows without separate approval.
4. Freeze the integrated and reviewed final v0.4 application SHA; reconcile release notes and previous #198/#199/#214 closeout claims to exact final evidence. Before `main` promotion execute the separately agreed history-sanitization gate in a controlled write freeze, with preserved branch ancestry and independently verified refs; **never** reset `main` or promote the obsolete 2026-11-09 source instead.
5. Promote the **entire exact final integrated source** to protected `main` through the approved promotion-branch/PR process. After final qualification on `main` and immutable image publication, update Validation a **second time** to that final main/release image digest, and verify health, migrations/media and the requested short checks. Production and actual cutover are not part of this operation.

**Current state:** The first protected Validation preview is operator-confirmed healthy on 2026-11-20 with the digest above and requested Dev source `18361ba874896a3b3078bacc4ac2b9cf4d1f3c46`; exact source marker and migration/media checks remain unverified by this output. No final freeze, Testing integration, `main` promotion, history rewrite or final release workflow execution has been performed as part of this plan. Validation editorial data/media are protected. The older local artist-state mirror was verified on `5889f6bd56f5e47984f70e74e31053866b767397`, not on the later irreversible Home/Gallery Hero migration. `scripts/local-preview.ps1` still injects local Analytics demo data, so do not use its unchanged seeding behavior against the artist mirror.

**Open policy constraint:** Pre-`main` sanitization of public ADR infrastructure history is already user-agreed but **not yet implemented**. No silent force updates, no loss of Dev branches/worker ancestry and no History rewrite without the separately approved and coordinated preservation steps.
