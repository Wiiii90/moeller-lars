# Publication: Working, LIVE, and public reads

**Source evidence:** [PublicationSnapshot](../../app/Domain/Publication/PublicationSnapshot.php), [PublicationService](../../app/Domain/Publication/PublicationService.php), [PublicationVersionService](../../app/Domain/Publication/PublicationVersionService.php), [PublicationReadContext](../../app/Domain/Publication/PublicationReadContext.php), [CommittedRead](../../app/Domain/Publication/CommittedRead.php), [PublicationPostgresGrammar](../../app/Database/PublicationPostgresGrammar.php), [UseCommittedPublicState](../../app/Http/Middleware/UseCommittedPublicState.php), and `bootstrap/app.php`. Commit, public read and Admin response sequence diagrams were reconciled against the frozen application `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283` (1 December 2026). The subsequent Dev coordination HEAD `ce6df28e` modifies Org/protocol files only, not these application owners. Source inspection is **not** a PostgreSQL concurrency test, browser acceptance or a deployed schema verification. The **normative product contract** is [Admin Activity and Publication](../admin/activity-publication.md); older [source inventories](inventory.md) remain pinned historical evidence.

## Physical and logical states

- **Working:** `public.<tracked_table>` — editable content changes.
- **LIVE:** `committed.<tracked_table>` — only changes deliberately published with Commit.
- **Commit history:** `publication_checkpoints`, immutable logical snapshot rows, manifests and content-addressed shared payloads.
- **Activity/Audit:** `audit_events` and `publication_checkpoint_events` associate changes with Commit; this is forensic evidence, not another content store.
- **Recovery:** Undo receipts and restorable snapshots have separate retention and eligibility rules.

`PublicationSnapshot::TABLES` currently contains **16 tracked application tables**. The identical table names in Working and LIVE do **not** mean that public requests switch PostgreSQL's entire `search_path`. Publication state is a comparison of corresponding Working and Committed rows, with separately tracked selected Media Rights revisions, not a count of Audit events.

## Public GET/HEAD read path

`UseCommittedPublicState` scopes ordinary public reads to the committed representation. Admin, protected Preview, Livewire and health requests retain their intended independent paths. The diagram summarizes the dependency boundaries; SQL grammar rewriting happens during query compilation, not as a separate user-visible phase.

```mermaid
sequenceDiagram
    participant Browser
    participant Middleware as UseCommittedPublicState
    participant Scope as CommittedRead
    participant Context as PublicationReadContext
    participant Handler as Request handler
    participant Grammar as PublicationPostgresGrammar
    participant DB as PostgreSQL

    Browser->>Middleware: HTTP request
    alt Excluded path or method other than GET/HEAD
        Middleware->>Handler: Continue without this committed scope
        Handler-->>Browser: Normal response path
    else Eligible public GET/HEAD
        Middleware->>Scope: run(next request callback)
        Scope->>Context: runCommitted; increment depth
        Scope->>DB: Begin transaction within committed callback
        opt Outermost transaction
            Scope->>DB: SET TRANSACTION ISOLATION LEVEL REPEATABLE READ
        end
        Scope->>Handler: Invoke request callback
        Handler->>Grammar: Compile table references
        alt Unqualified tracked table; not column wrapping
            Grammar->>Grammar: Qualify with committed; preserve alias
        else Other or explicitly qualified reference
            Grammar->>Grammar: Keep original reference
        end
        Handler->>DB: Execute compiled queries
        DB-->>Handler: Query results
        Handler-->>Scope: Response object
        Scope->>DB: Complete transaction
        Scope->>Context: Restore depth in finally
        Scope-->>Middleware: Response
        Middleware-->>Browser: HTTP response
    end
```

`PublicationPostgresGrammar::wrapTable()` qualifies only unqualified tracked table names when the committed scope is active and column wrapping is not in progress; explicit schema references remain untouched and `AS` aliases survive qualification. `CommittedRead` sets `REPEATABLE READ` only when its transaction is outermost and always restores the scoped read context. This is query compilation and transaction scoping, not a global `search_path` swap or a PostgreSQL `READ ONLY` transaction. The middleware covers the request callback, not arbitrary future work after the response object returns.

## Explicit Commit

`PublicationService::commit(actor, message)` is the only explicit Working-to-LIVE publication boundary. It validates the optional message, then rechecks schema parity, semantic Pending and selected rights readiness under the publication advisory lock. The Admin's earlier preflight is not authoritative. This is not a second invocation of every entity-specific editorial publication service.

```mermaid
sequenceDiagram
    participant Admin as Authorized Admin caller
    participant Service as PublicationService
    participant Buffer as AdminMutationSnapshotBuffer
    participant DB as PostgreSQL
    participant Guard as PublicationSchemaGuard
    participant Versions as PublicationVersionService
    participant Rights as MediaRightsPublicationSelections
    participant Cleanup as PublicationMediaCleanupService

    Admin->>Service: commit(actor, message)
    Service->>Buffer: Mark Publication state may have changed
    Service->>Service: Normalize/validate optional message
    Service->>DB: BEGIN; publication advisory lock
    Service->>Guard: assertParity()
    Service->>DB: SHARE lock tracked Working tables
    Service->>DB: Recompute semantic row and rights differences
    alt No semantic pending changes
        Service->>Versions: clearWorkingContext()
        DB-->>Service: COMMIT without new checkpoint
        Service-->>Admin: null
    else Semantic changes exist
        Service->>Rights: assertWorkingReady()
        Service->>DB: Resolve LIVE parent and optional source context
        Service->>DB: DELETE changed/absent committed rows in reverse restore order
        Service->>DB: INSERT missing rows from Working in restore order
        Service->>DB: Create checkpoint
        Service->>Versions: capture(checkpoint, parent, operation, source)
        Versions->>DB: Persist logical snapshots and history manifests
        Service->>Rights: captureCheckpoint(checkpoint)
        Service->>DB: Set-based link of all unassociated Audit events
        Service->>DB: Delete receipts for linked Audit IDs
        Service->>Versions: clearWorkingContext()
        DB-->>Service: COMMIT
        Service->>Cleanup: drain()
        Note over Service,Cleanup: Cleanup exceptions reported;<br/>checkpoint remains committed
        Service-->>Admin: PublicationCheckpoint
    end
    Note over Service,DB: A thrown error inside the transaction rolls back;<br/>post-commit cleanup is outside that boundary.
```

The current LIVE replacement deliberately uses **row-difference DELETE/INSERT**, not the former wholesale `TRUNCATE committed.*`. This avoids unnecessarily taking `TRUNCATE`'s ACCESS EXCLUSIVE/MVCC-disruptive path for committed readers. The complete snapshot representation and its deterministic hash remain intact; even rows with only framework timestamp differences can require a physical replacement when another semantic change triggers Commit.

**Safety and failure boundaries:**

1. Commit, Reset, Restore and Revert share a transactional advisory lock for their protected operations. Commit also locks tracked Working tables in `SHARE MODE`. This alone does not validate any earlier UI/preflight read.
2. **Revert now validates the exact artist-confirmed LIVE checkpoint under that lock** before selecting the parent or replacing Working. The former pre-lock race in [the source-pinned Revert investigation](publication-working-operations.md#historical-revert-race-target-selected-before-locking) describes an obsolete implementation, not a currently open source guard.
3. No semantic difference means **no new Commit**; framework-only `created_at`/`updated_at` differences are excluded from pending comparison.
4. Commit associates all previously unlinked Audit events with the resulting checkpoint using a set-based SQL INSERT and deletes receipts for those linked IDs. The Audit records remain inspectable. Rights selection capture is in the same SQL transaction but independent of the tracked-row snapshot hash.
5. **Restore** loads a compatible historical version into Working, not directly into LIVE. **Revert** stages the parent of current LIVE under the same confirmation and lock rules. Both require a separate later Commit for public effect.
6. A history record may be inspectable without a restorable payload: `snapshot_available` and `schema_hash` remain separate eligibility checks.
7. `PublicationMediaCleanupService::drain()` runs **after** successful database publication. A retryable file-cleanup error must not misreport an already committed website as publication failure or delete media still protected by a historical version.

## Admin Commit: navigation, Livewire, and feedback

The existing Filament Commit navigation action reaches the [panel render hook](../../resources/views/filament/partials/publication-state-control-hook.blade.php), [PublicationStateControl](../../app/Livewire/Admin/PublicationStateControl.php), [PublicationService](../../app/Domain/Publication/PublicationService.php), [AttachPublicationState](../../app/Http/Middleware/AttachPublicationState.php), and one [Livewire response interceptor](../../resources/views/livewire/admin/publication-state-control.blade.php).

```mermaid
sequenceDiagram
    participant Nav as Commit navigation
    participant LW as PublicationStateControl
    participant Pub as PublicationService
    participant Buffer as AdminMutationSnapshotBuffer
    participant Notify as AdminNotifier
    participant Middleware as AttachPublicationState
    participant Interceptor as Livewire response interceptor
    participant UI as Sidebar and Activity

    Nav->>LW: publication-commit
    LW->>Pub: commit(actor)
    Pub->>Buffer: markPublicationStateMayHaveChanged()
    alt New checkpoint
        Pub-->>LW: PublicationCheckpoint
        LW->>Notify: Attempt Website committed success
    else No semantic difference
        Pub-->>LW: null; no success notification
    else Publication error
        Pub--xLW: Error
        LW->>Notify: Attempt safe Publication failed message
    end
    Note over LW,Notify: Notification exceptions reported separately
    Middleware->>Buffer: Pending state may have changed?
    opt Marked request with X-Livewire
        Middleware->>Pub: hasPendingChanges()
        alt Current status read succeeds
            Middleware-->>Interceptor: X-Publication-Pending = 0 or 1
            Interceptor->>UI: Livewire.dispatch(publication-state-changed)
        else Status read fails
            Note over Middleware,Interceptor: Report failure; omit header
        end
    end
```

The Service marks the request-scoped `AdminMutationSnapshotBuffer` **before** its bulk SQL operation because those writes bypass ordinary model observer events. That signal also covers no-op and rejected Commit requests. `AttachPublicationState` attaches the current `X-Publication-Pending` header to eligible Livewire responses when the read succeeds. Its Boolean query short-circuits on tracked row differences and includes selected Media Rights pending state; the fuller `pendingSummary()` remains the detailed count owner.

The Livewire component must **not** dispatch a parallel `publication-state-changed` event or reread Pending solely after Commit. The single response interceptor reads a valid header and uses `Livewire.dispatch` so the existing Sidebar and Activity consumers can synchronize without requiring a manual page reload. A missing header is **not** evidence of zero pending changes: status-read errors are reported without failing an already successful publication or fabricating a false `0`.

A true checkpoint may produce the existing **Website committed** success notification. A no-op produces neither a checkpoint nor that success. A failure produces a safe **Publication failed** danger notification without raw database errors. A failure to send the notification or finish post-commit cleanup must not undo the database success.

### Source and execution boundary

The source path is traceable through the response interceptor; **no native PHP/JS execution, live browser acceptance or concurrent PostgreSQL transaction was performed by this Docs worker**. Required separate checks include a fresh request after a staged edit, Commit without reload, Sidebar/Activity update, disabled Commit state, idempotent retry, status-read failure, a subsequent edit, duplicate clicks and concurrent mutation/preflight races. One shared request-scoped buffer in a test does not prove the real two-request Commit flow. Do not invent polling, timers or another global state event as a workaround.

### Further verification not performed

- Complete database-level FK/index/transaction inspection of the Undo and Publication history tables.
- Actual multi-session PostgreSQL interleavings, rollback and error recovery.
- Browser/database acceptance of Activity Reset/Restore/Revert and their separate pending-state effects; see [current working-operation sequences](publication-working-operations.md).
- External binary-storage error handling and physical cleanup recovery.

## Rights revisions and physical media cleanup

`MediaRightsPublicationSelections` optionally binds prepared immutable rights artifacts to Working, checkpoints and LIVE. Selection and checkpoint capture/restore are performed under the canonical Publication lock and transaction, not in ordinary public HTTP reads. `rights_preparation_enabled` and `rights_delivery_enabled` are **independent opt-in gates**. Editing rights text does not replace original media bytes or automatically make a prepared rights revision public.

`PublicationMediaCleanupService` remains the durable queue/drain owner for reference-aware physical media deletion. A logical Artwork deletion or successful Commit is not proof that its underlying file was synchronously removed; protected historical checkpoints can defer deletion without losing the queued cleanup intent. Database, concurrency and deployment acceptance were not established by this source-only review.
