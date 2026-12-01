# Publication: Working, LIVE, and public reads

**Source evidence:** [PublicationSnapshot](../../app/Domain/Publication/PublicationSnapshot.php), [PublicationService](../../app/Domain/Publication/PublicationService.php), [PublicationVersionService](../../app/Domain/Publication/PublicationVersionService.php), [PublicationReadContext](../../app/Domain/Publication/PublicationReadContext.php), [CommittedRead](../../app/Domain/Publication/CommittedRead.php), [PublicationPostgresGrammar](../../app/Database/PublicationPostgresGrammar.php), [UseCommittedPublicState](../../app/Http/Middleware/UseCommittedPublicState.php), and `bootstrap/app.php`. Commit, Revert and Admin pending-state source were reconciled at `dev@869f534062c36bb60c3a678711a86a10a867787b` (30 November 2026). Source inspection is **not** a PostgreSQL concurrency test, browser acceptance or a deployed schema verification. The **normative product contract** is [Admin Activity and Publication](../admin/activity-publication.md); older [source inventories](inventory.md) remain pinned historical evidence.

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
    participant Grammar as PublicationPostgresGrammar
    participant DB as PostgreSQL

    Browser->>Middleware: Public GET/HEAD
    alt Admin, Preview, Livewire or health
        Middleware-->>Browser: Normal request path
    else Committed public read
        Middleware->>Scope: run(callback)
        Scope->>Context: runCommitted(callback)
        Scope->>DB: transaction; REPEATABLE READ at outermost level
        Note over Context,Grammar: Scoped committedDepth > 0
        Middleware->>Grammar: Compile Eloquent query
        Grammar->>Grammar: Tracked unqualified table name?
        alt Yes
            Grammar->>DB: SELECT from committed.<table>
        else No
            Grammar->>DB: Preserve explicit table reference
        end
        DB-->>Browser: Read-only public response
        Scope->>Context: Restore read depth in finally
    end
```

`PublicationPostgresGrammar::wrapTable()` qualifies only unqualified names in the tracked-table set; explicit schemas and aliases remain authoritative. `CommittedRead` uses `REPEATABLE READ` when it opens the outermost transaction and always restores the scoped read context. Describing this as a global `search_path` swap would be incorrect.

## Explicit Commit

`PublicationService::commit(actor, message)` is the only explicit Working-to-LIVE publication boundary. It rechecks semantic pending changes and publication readiness under the publication advisory lock; the Admin's earlier preflight is not a permanent authorization.

```mermaid
sequenceDiagram
    participant Admin
    participant Service as PublicationService
    participant DB as PostgreSQL
    participant Versions as PublicationVersionService
    participant Cleanup as PublicationMediaCleanupService

    Admin->>Service: commit(actor, message)
    Service->>DB: BEGIN; advisory lock; schema guard; SHARE lock Working
    Service->>DB: Recompute Working-vs-LIVE pending summary
    alt No semantic pending changes
        Service->>Versions: clearWorkingContext()
        DB-->>Service: COMMIT without new checkpoint
        Service-->>Admin: null
    else Semantic changes exist and rights are ready
        Service->>DB: Resolve LIVE parent and uncommitted Audit events
        Service->>DB: DELETE changed/absent committed rows in reverse FK order
        Service->>DB: INSERT remaining Working rows in forward FK order
        Service->>DB: Create publication checkpoint
        Service->>Versions: capture(checkpoint, parent, operation, source)
        Versions->>DB: Persist logical snapshots and history manifests
        Service->>DB: Associate Audit events with checkpoint
        Service->>DB: Close corresponding Undo receipts
        Service->>Versions: clearWorkingContext()
        DB-->>Service: COMMIT
        Service->>Cleanup: drain() (retryable post-commit)
        Service-->>Admin: PublicationCheckpoint
    end
```

The current LIVE replacement deliberately uses **row-difference DELETE/INSERT**, not the former wholesale `TRUNCATE committed.*`. This avoids unnecessarily taking `TRUNCATE`'s ACCESS EXCLUSIVE/MVCC-disruptive path for committed readers. The complete snapshot representation and its deterministic hash remain intact; even rows with only framework timestamp differences can require a physical replacement when another semantic change triggers Commit.

**Safety and failure boundaries:**

1. Commit, Reset, Restore and Revert share a transactional advisory lock for their protected operations. Commit also locks tracked Working tables in `SHARE MODE`. This alone does not validate any earlier UI/preflight read.
2. **Revert now validates the exact artist-confirmed LIVE checkpoint under that lock** before selecting the parent or replacing Working. The former pre-lock race in [the source-pinned Revert investigation](publication-working-operations.md#historical-revert-race-target-selected-before-locking) describes an obsolete implementation, not a currently open source guard.
3. No semantic difference means **no new Commit**; framework-only `created_at`/`updated_at` differences are excluded from pending comparison.
4. Commit associates uncommitted Audit events with the resulting checkpoint and closes their individual Undo receipts. History remains inspectable.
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
    participant DB as PostgreSQL
    participant Middleware as AttachPublicationState
    participant UI as Sidebar and Activity

    Nav->>LW: publication-commit
    LW->>Pub: commit(actor)
    Pub->>Buffer: markPublicationStateMayHaveChanged()
    Pub->>DB: Lock, validate, and commit or return null
    alt New checkpoint
        Pub-->>LW: PublicationCheckpoint
        LW-->>Nav: Attempt success notification
    else No semantic difference
        Pub-->>LW: null; no success notification
    else Publication error
        Pub--xLW: Error
        LW-->>Nav: Safe danger notification
    end
    Middleware->>Buffer: Pending state may have changed?
    opt Marked Livewire response and successful status read
        Middleware->>Pub: hasPendingChanges()
        Middleware-->>UI: X-Publication-Pending = 0 or 1
        UI->>UI: Livewire.dispatch(publication-state-changed)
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
- Browser/database acceptance of Activity Reset/Restore/Revert and their separate pending-state effects; see [historical working-operations trace](publication-working-operations.md).
- External binary-storage error handling and physical cleanup recovery.

## Rights revisions and physical media cleanup

`MediaRightsPublicationSelections` optionally binds prepared immutable rights artifacts to Working, checkpoints and LIVE. Selection and checkpoint capture/restore are performed under the canonical Publication lock and transaction, not in ordinary public HTTP reads. `rights_preparation_enabled` and `rights_delivery_enabled` are **independent opt-in gates**. Editing rights text does not replace original media bytes or automatically make a prepared rights revision public.

`PublicationMediaCleanupService` remains the durable queue/drain owner for reference-aware physical media deletion. A logical Artwork deletion or successful Commit is not proof that its underlying file was synchronously removed; protected historical checkpoints can defer deletion without losing the queued cleanup intent. Database, concurrency and deployment acceptance were not established by this source-only review.
