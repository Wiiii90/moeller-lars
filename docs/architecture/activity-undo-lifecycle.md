# Activity, Undo receipts, and ordering projections

**Current source cross-check:** `dev@50998968a1aeca3eeea8bdff64c4b33d91028960` (1 December 2026), including [`AdminUndoService`](../../app/Domain/Admin/AdminUndoService.php), [`AdminActionReceiptService`](../../app/Domain/Admin/AdminActionReceiptService.php), [`AdminSnapshotReceiptService`](../../app/Domain/Admin/AdminSnapshotReceiptService.php), [`AdminActivityOrderingProjector`](../../app/Domain/Admin/AdminActivityOrderingProjector.php) and [`Activity`](../../app/Filament/Pages/Activity.php). This is an **architecture trace of individual Working-state Undo**, not the normative Publication contract or a successful runtime test. Follow [Activity and Publication](../admin/activity-publication.md) for product semantics, [Notifications](../admin/notifications.md) for user feedback and [Restore/Reset/Revert](publication-working-operations.md) for whole-version staging. Earlier source-pinned tests were **read, not executed**.

## Three data layers and three active inverse paths

**AuditEvent:** Immutable forensic evidence of an actual administrative mutation. [`AdminAuditService::record()`](../../app/Domain/Admin/AdminAuditService.php) can produce an eligible transient Undo receipt; the Audit event itself is not a notification, and [`recordOrdering()`](../../app/Domain/Admin/AdminAuditService.php) suppresses a no-op ordering change. Audit remains visible historically even after an individual receipt expires, is consumed or is removed.

**AdminActionReceipt:** A personal, **time- and count-bounded** license to attempt one inverse of an uncommitted Audit event. The current [`AdminActionReceiptService`](../../app/Domain/Admin/AdminActionReceiptService.php) uses receipt version **1**, a retention period of **365 days** and a maximum budget of **5,000 receipts per user** (subject to pruning and earlier eligibility loss). A receipt tracks actor, Audit event, original and inverse actions, expiration, `undone_at` and (when needed) an atomic set of Before/After row snapshots. Receipt availability ends immediately when its Audit event is linked to a Publication checkpoint, regardless of expiry. It is not a promise that a later conflicting edit can still be reversed.

**Ordering projection:** [`AdminActivityOrderingProjector`](../../app/Domain/Admin/AdminActivityOrderingProjector.php) folds contiguous changes in the **same scope, action and actor** only when the previous `after_state` equals the new `before_state` and its latest Audit event has not been committed. It appends `AdminActivityOrderingEvent` edges, retains a contiguous net sequence, and can become an **identity** if later moves restore the starting order. [`AdminActionReceiptService::recordOrderingProjection()`](../../app/Domain/Admin/AdminActionReceiptService.php) removes older receipts belonging to the sequence and creates at most one current receipt for a non-identity net change whose saved order still matches the projection. No timer- or burst-based grouping model is authorized.

| Active inverse family | Conflict test before mutation | Canonical inverse owner |
| --- | --- | --- |
| **Ordering** | The receipt belongs to the projection's current last Audit event, the projection is not identity, and the actual scope order still equals its expected After permutation | [`AdminOrderingState::restore()`](../../app/Domain/Admin/AdminOrderingState.php) applies the previous order; Undo records the inverse ordering Audit and `admin.undo_applied` |
| **Row snapshot** | The captured **After** rows still exactly match the current rows, read with row locks; a later writer cannot be overwritten by stale receipt content | [`AdminSnapshotReceiptService::restore()`](../../app/Domain/Admin/AdminSnapshotReceiptService.php) deletes rows introduced by the original action, restores deleted rows, restores updated rows, and verifies the complete **Before** snapshot |
| **Artwork/Exhibition lifecycle** | A supported target still exists and its persisted state equals the receipt's `after_state` | [`AdminLifecycleRegistry::applyInverse()`](../../app/Domain/Admin/AdminLifecycleRegistry.php) calls the established Artwork/Exhibition publish/unpublish domain service and checks that the result equals `before_state` |

**Removed media-undo variant:** The older four-family trace described a dedicated Artwork additional-media attach/detach inverse. The current `AdminUndoService` has **no such separate branch** and explicitly rejects legacy `artwork.additional_media_*` receipts as unsupported. These old action keys may remain in the Audit catalog for historical visibility; that does not make their old media Undo flow live. Current supported editorial media changes may be eligible for a **row-snapshot** receipt when the canonical snapshot service recorded them, but the retired specific feature must not be reconstructed.

## Read-time editorial groups have no group Undo receipt

**Source extension through `dev@8ffcc2b1`:** [`AdminActivityFeed::project()`](../../app/Filament/Support/AdminActivityFeed.php) adds `edit_group_key`/`edit_group_title` to ordinary editorial Audit rows. [`AdminActivityPresentation::editGroupKey()`](../../app/Domain/Admin/AdminActivityPresentation.php) accepts only known `*.updated`/`*.slug_changed` keys with valid actor/object identity; `adjacentGroups()` groups only **consecutive** rows. The [Activity Page](../../app/Filament/Pages/Activity.php) applies this to its current filtered/paginated list. The [Blade group header](../../resources/views/filament/pages/activity.blade.php) merely collapses detail rows and toggles their individual selection IDs; its group-level Undo button is intentionally disabled. Undo is still per current valid receipt on each expanded member, and batch selection continues to invoke the existing bounded per-receipt path.

This **UI grouping is not** `AdminActivityOrderingProjection`, not another `AuditEvent`, not a single combined SQL transaction and not a reason to purge identical-looking individual forensic history. The persisted Ordering projection above has its own continuous state chain, Audit representative and net Undo semantics; two edits next to each other on screen do not gain that inverse. [Normative Activity](../admin/activity-publication.md#editorial-edit-display-groups-current-source) owns presentation rules and [Notifications](../admin/notifications.md#dashboard-notification-grouping-adjacent-identity-not-a-time-window-guess) owns the parallel Dashboard projection. Source-only; no group UI or SQL/Undo tests ran.

## One Undo transaction, one lock order

`AdminUndoService::undo(receiptId)` resolves the authorized actor and performs each inverse inside **one `DB::transaction`**. Its lock order is deliberate: first acquire `pg_advisory_xact_lock(PublicationSnapshot::LOCK_KEY)`, **then** lock the selected `AdminActionReceipt` row with `lockForUpdate`. Commit and Storage reclaim use that same Publication lock before modifying receipts; reversing this order would create a possible lock-order inversion.

Before any inverse it checks all of the following:

- the receipt exists, belongs to the current Admin and uses the supported receipt version;
- the source Audit event has **not** been linked to a `PublicationCheckpointEvent`;
- the receipt has not been used (`undone_at IS NULL`) and has not expired;
- the active inverse family validates its own **current** row/order/state preconditions.

The actual inverse runs inside `AdminUndoContext::withoutReceipts()` so undoing a change does not recursively create a fresh eligible Undo receipt. A successful reverse marks `undone_at` in the same SQL transaction. Conflict validation, row restore or post-condition errors roll back the **individual** database operation. A database rollback is not evidence that an external file or SMTP side effect can be rolled back.

```mermaid
flowchart TD
    A["Activity: choose eligible receipt"] --> B["Begin transaction; Publication advisory lock"]
    B --> C["Lock receipt row"]
    C --> D{"Actor, committed link, version, expiry, undone state valid?"}
    D -->|No| X["Reject: no inverse"]
    D -->|Yes| E{"Active receipt family?"}
    E -->|Ordering| F["Check projection identity, last event and current order"]
    E -->|Snapshot| G["Lock/compare current rows against After snapshot"]
    E -->|Lifecycle| H["Lock target; require expected After state"]
    F --> I{"Current state matches receipt?"}
    G --> I
    H --> I
    I -->|No| X
    I -->|Yes| J["Canonical domain inverse under withoutReceipts"]
    J --> K{"Expected Before state restored?"}
    K -->|No| R["Rollback transaction"]
    K -->|Yes| L["Mark undone_at; commit"]
    L --> M["Refresh Activity; owner reports feedback"]
```

## Single Activity Undo versus selected batch

[`Activity::performUndo()`](../../app/Filament/Pages/Activity.php) calls `AdminUndoService::undo(receiptId)` once, then refreshes the Activity projection and reports **Change undone**. A caught `ValidationException` yields **Undo unavailable** with warning status. An Authorization failure or unexpected technical exception is not implicitly a validation warning.

[`Activity::performUndoSelectedActivity()`](../../app/Filament/Pages/Activity.php) orders selected **Audit event IDs descending**, resolves each event's current receipt and executes **a separate `undo()` transaction per eligible item**. Missing receipts and caught `ValidationException` count as `skipped`. The final message contains `undone` and `skipped` counts. A later skipped receipt **does not roll back** an earlier successful undo in that selection. Other unexpected exceptions are not silently classified as skipped. This is intentionally not an all-or-nothing multi-receipt transaction.

## Why Restore, Revert and Commit are different

- **Receipt Undo** reverses one supported, still eligible Working mutation and never publishes a new LIVE checkpoint.
- **Restore** stages a compatible historic Publication snapshot in **Working**, with version-specific context; it does not directly rewrite LIVE.
- **Revert** stages the parent of current LIVE. Unlike the pre-fix trace, its current source **validates the specifically confirmed LIVE checkpoint under the publication advisory lock**, then resolves the parent before mutating Working. The prior pre-lock target race is historical; a genuine two-session regression remains outstanding.
- Only a subsequent **Commit** with a real Working-versus-LIVE semantic difference creates a new LIVE checkpoint. That operation links uncommitted Audit events to the published generation and ends individual Undo eligibility for them.
- Storage reclaim can deliberately release old receipt/snapshot *payloads* under its own retention rules without deleting forensic Audit/Commit metadata.

See [Publication](publication.md), the [normative Activity contract](../admin/activity-publication.md#three-reversal-levels), and the [historical operation traces](publication-working-operations.md) rather than inventing additional Undo/version pipelines.

## Bounded negative tests and evidence

| Scenario | Source expectation | Separate execution gate |
| --- | --- | --- |
| Ordering moves return to the original permutation | Projected identity has no eligible net Undo receipt | Cycles and interleaving different actors/actions in disposable PostgreSQL |
| Snapshot receipt becomes stale after another writer | Current row set must match the captured After state; no overwrite of a later writer | Lock ordering, FK-rejection and rollback with two sessions |
| Commit publishes the source Audit event | Receipt cannot Undo a committed individual event | Race Undo versus Commit on Publication advisory lock |
| Receipt belongs to another Admin or is expired/pruned | Auth/version/expiry/actor guards prevent mutation | Authorization, time/budget and no false UI success |
| Selected batch succeeds once then meets stale receipt | First Undo remains committed, second counts skipped | Exact Undo, Audit, UI and Notification cardinality |
| Artwork/Exhibition inverse depends on changed readiness | Native publish service may reject the inverse despite an earlier eligible receipt | Actual ALT/media/readiness combinations and atomic rollback |
| Retired additional-media Undo receipt | Explicitly unavailable in current source, remains inspectable as historical Audit | Prevent accidentally re-enabling removed feature via old receipt |
| Storage/file side effect accompanies editorial mutation | SQL Undo does not claim generic file-IO rollback | Retry/cleanup integrity and protected media |

Authored examples include [`ActivityHistoryAndAtomicUndoTest.php`](../../tests/Feature/Admin/Activity/ActivityHistoryAndAtomicUndoTest.php), [`ActivitySnapshotUndoTest.php`](https://github.com/Wiiii90/moeller-lars/blob/f69e0e7e3d857e717e9ed86102b0ee830ed9ebb0/tests/Feature/Admin/Activity/ActivitySnapshotUndoTest.php) and [`ActivityUndoRetentionBudgetTest.php`](../../tests/Feature/Admin/Activity/ActivityUndoRetentionBudgetTest.php). The older [`AdminActivitySemanticsArchitectureTest.php`](https://github.com/Wiiii90/moeller-lars/blob/f69e0e7e3d857e717e9ed86102b0ee830ed9ebb0/tests/Architecture/Admin/AdminActivitySemanticsArchitectureTest.php) is source-pinned historical test evidence, not proof it remains present in the current suite. **No tests, concurrency experiments or browser interactions were executed in this Docs review.**
