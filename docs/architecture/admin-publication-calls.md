# Admin, Audit, Undo and Publication: source-anchored method calls

**Current source cross-check:** `dev@430bcd9746a253ce75b577a668c4508b81aed6f8` (2 December 2026), read-only. This is a focused technical trace of **which owner calls which other owner**, not a second feature specification or proof that a call is reached at runtime.

**Current curated catalog:** The [call manifest](admin-publication-calls.json) and [Mermaid call graph](generated/admin-publication-calls.mmd) describe the integrated `dev@430bcd9746a253ce75b577a668c4508b81aed6f8`: **35 literal call sites among 18 classes in 6 source files**. Every exact line/anchor was checked remotely; the new lifecycle edges delegate Artwork transitions to the canonical ArtworkPublicationService and Exhibition transitions to ExhibitionEditorialService. The Mermaid text matches the generator's sorted-output format, but no native PHP execution or rendering was performed. [Prior frozen graph](https://github.com/Wiiii90/moeller-lars/blob/d9d5df54dc093353bddab74116f20ea47dc3fb6e/docs/architecture/admin-publication-calls.json) and older historical samples remain in Git. Neither a runtime graph nor exhaustive coverage.

## A method call is not a dependency, event or result

A constructor parameter such as `__construct(AdminAuditService $audit)` establishes a typed dependency. A line such as `$this->audit->record(...)` establishes a **source-level call-site**. Neither proves which user action reaches that line, that the call succeeds, that a new row is created, or that a user notification appears. The historic generator records only explicitly named direct calls; framework callbacks, dynamic bindings, Livewire browser dispatch and conditional transaction outcomes need separate inspection.

## Audit to Activity and eligible Undo receipts

```mermaid
flowchart LR
    Caller["Canonical editorial mutation"] --> Audit["AdminAuditService::record"]
    Audit --> Event["Persist AuditEvent"]
    Event --> Suppressed{"Undo receipts suppressed?"}
    Suppressed -->|Yes| Discard["Discard pending snapshot"]
    Suppressed -->|No| Receipt["AdminActionReceiptService::recordForAuditEvent"]
    Event --> Context["AdminActivityNotificationContext::push"]
    Context -. "No automatic delivery" .-> Notify["AdminNotifier::notification"]
```

[`AdminAuditService::record()`](../../app/Domain/Admin/AdminAuditService.php) verifies that an authorized actor and registered action/entity pair are used and that Audit metadata contain only permitted keys and values. It writes the append-only Audit event, marks the Publication-state mutation buffer for tracked content, and either records an eligible retention-bounded receipt or discards pending snapshot evidence when `AdminUndoContext::withoutReceipts()` is active. Ordering actions follow the separate `recordOrdering()` branch: it first verifies a genuine non-identity order change, creates an Audit event, updates [`AdminActivityOrderingProjector`](../../app/Domain/Admin/AdminActivityOrderingProjector.php) and conditionally replaces the net-ordering Undo receipt.

**Audit is not Notification.** [`AdminActivityNotificationContext`](../../app/Domain/Admin/AdminActivityNotificationContext.php) buffers presentation of recorded events during the request. An explicit [`AdminNotifier::notification()`](../../app/Domain/Admin/AdminNotifier.php) selects one of three Activity policies. Canonical consumes recorded Activity on success and discards pending presentations on non-success. ActionSummary consumes recorded Activity regardless of severity, retaining authored copy and all recorded Audit IDs even for one Audit; Independent leaves the context untouched. A single Canonical success may use its factual Activity presentation. Several recorded Audits produce one action-level Notification with full ordered Audit IDs, not one message per Audit. See [Notification transport](admin-notification-transport.md#exact-activity-context-selection). Recipient selection, `AdminNotification::firstOrCreate()` deduplication and Livewire/session delivery further distinguish persisted inbox rows from transient toasts. Do not equate one saved row, one Audit event, one receipt and one visible notification.

## Undo dispatch: current inverse families

[`AdminUndoService::undo()`](../../app/Domain/Admin/AdminUndoService.php) acquires the shared Publication advisory lock **before** the receipt `lockForUpdate` inside a SQL transaction, checks actor/expiry/version/committed-event status, and invokes one of **three** current inverse owners:

| Active inverse family | Source-level call and invariant |
| --- | --- |
| **Ordering** | `AdminOrderingState::restore` requires the current last projection and actual order to match the receipt. The inverse records ordering Audit and `admin.undo_applied`. |
| **Snapshot** | `AdminSnapshotReceiptService::restore` compares a locked After row set, reverses created/deleted/updated rows, and verifies the Before state. |
| **Artwork/Exhibition lifecycle** | `AdminLifecycleRegistry::applyInverse` calls the existing publication-state Domain operation; it must return the receipt's Before state. |

The historical generated trace also contained a separate **Artwork additional-media** inverse. The current `AdminUndoService` **explicitly rejects retired `artwork.additional_media_*` receipts** and has no corresponding active fourth branch. Historical Audit action keys can remain visible; that is not permission to reintroduce a removed media editor. The inverse runs under `withoutReceipts` to avoid an Undo-of-Undo receipt loop, then marks `undone_at` only after successful mutation.

[Activity Undo architecture](activity-undo-lifecycle.md) is the owner of the detailed lifecycle, net ordering projection, selected batch semantics and negative tests; do not copy it into another parallel method catalog.

## Publication: stage Working, then explicitly Commit LIVE

[`PublicationVersionService`](../../app/Domain/Publication/PublicationVersionService.php) owns `stageVersion` (Restore), `resetStagedChanges` (Reset), and `stageRevertOfCurrent` (Revert). All work in **Working**, under the same advisory lock and schema guard. Current Revert receives the artist-confirmed LIVE checkpoint ID from Activity, resolves LIVE/parent and **verifies that ID under the lock** before staging; the old pre-lock race in historical source catalogs is not the current method behavior.

[`PublicationService::commit()`](../../app/Domain/Publication/PublicationService.php) is the only explicit Working-to-LIVE boundary. It checks Pending under lock, including optional Media Rights selected revisions, and publishes **only a real semantic difference** across the currently **16 tracked application tables**. Current committed-row replacement uses ordered **DELETE/INSERT**, not the old `TRUNCATE committed.*`. Snapshot capture, checkpoint-to-Audit links, Undo receipt closing and deferred physical-media cleanup keep their distinct owners. A no-op Commit returns null and does not fabricate a new checkpoint.

The Domain service additionally marks the request-scoped publication mutation buffer; [`AttachPublicationState`](../../app/Http/Middleware/AttachPublicationState.php) produces an eligible Livewire `X-Publication-Pending` response header from a current status read, and the one [Livewire response interceptor](../../resources/views/livewire/admin/publication-state-control.blade.php) dispatches the existing `publication-state-changed` event to Sidebar/Activity. Do not add a second polling or browser state synchronization channel.

Restore, Revert and Reset remain staging operations. A Revert of current LIVE **does not directly delete the old checkpoint or rewrite LIVE**; it stages the parent's compatible rows and keeps the original LIVE checkpoint as the new publication's lineage parent when the later Commit succeeds. See [Publication architecture](publication.md), the [Working-operation trace](publication-working-operations.md) and [normative Activity and Publication](../admin/activity-publication.md).

## Generator reproducibility and testing boundary

The repository-owned generator reproduces the curated source-anchored catalog in an authorized coherent checkout of the exact source:

```sh
php scripts/generate-architecture-call-graph.php --write
php scripts/generate-architecture-call-graph.php --check
```

It checks exact source lines and anchors and writes the deterministic Mermaid graph. A former run on **19 October 2026** using PHP 8.3.33 at `docs@8c9bd0a0` passed for the old 14 nodes, 21 call-sites and 5 source files, including one isolated stale-anchor fixture described in the original history. **This Docs reconciliation did not run the script.** It independently resolved the current selected anchors using repository source and constructed the sorted Mermaid text; native byte comparison and rendering remain open. A call graph or native extractor result cannot substitute for authenticated Livewire execution, SQL rollback, History correctness or browser observations.

Final native verification requires separately authorized execution against the exact selected source. The graph deliberately samples Restore and Commit; [the Working-operation sequences](publication-working-operations.md) cover the corresponding Reset/Revert paths, and dynamic Actions, browser events and queue boundaries require their own source/acceptance evidence. The [architecture index](README.md#generated-and-historical-material) is the single entry for dated generated artifacts; do not grow a speculative global graph without a concrete missing contract.
