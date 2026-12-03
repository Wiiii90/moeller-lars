# Activity to Working: Restore, Revert, and Reset

**Current source cross-check:** `dev@50998968a1aeca3eeea8bdff64c4b33d91028960` (1 December 2026), read-only: [`Activity`](../../app/Filament/Pages/Activity.php), [`AdminPublicationHistory`](../../app/Filament/Support/AdminPublicationHistory.php), [`PublicationVersionService`](../../app/Domain/Publication/PublicationVersionService.php), [`PublicationService`](../../app/Domain/Publication/PublicationService.php), [`PublicationSnapshot`](../../app/Domain/Publication/PublicationSnapshot.php), and [`PublicationMediaCleanupService`](../../app/Domain/Publication/PublicationMediaCleanupService.php). **Neither a two-session PostgreSQL test nor a Livewire/browser action was executed here.** The current normative [Activity and Publication contract](../admin/activity-publication.md) owns eligibility, terminology and user-facing behavior; this document explains the SQL, version lineage, historical race and verification boundaries.

**Current sequence evidence:** The [operation manifest](publication-working-operations.json) and [three sequence diagrams](generated/working-operations) now describe the integrated `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46` source. All 52 manifest anchors were resolved against that exact source (one moved after the all-table read-only comparison refactor). Complete Git trees establish identical blobs for all three source paths on `dev@3aa227d236f2191211e565a6fce1535f3ada3987`; no anchor or sequence change is justified by that correction transfer. The [operator's native preflight](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7348641144) reported three flows and 52 anchors; the [campaign disposition](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7352223527) reported all ten Docs checks and Publication concurrency 10/10 passed at `997f7af4`. Preserve the current Dev generated artifacts. Docs did not execute a generator, renderer or runtime test. The former implementation and diagrams remain available at [the historical revision](https://github.com/Wiiii90/moeller-lars/blob/5e2e8ac3da2438f00b998674f2e21817582623ab/docs/architecture/publication-working-operations.json).

## Operation ownership and eligibility

Restore, Revert and Reset are **Working-state replacements**, not individual [Activity receipt Undo](activity-undo-lifecycle.md) and not a public Commit. The current `committed.*` LIVE state remains unchanged by these staging operations; publishing their resulting Working document requires a separate explicit Commit with a nonzero semantic diff.

| Operation | UI entry and selected identity | Canonical locked operation |
| --- | --- | --- |
| **Restore** | Exactly one compatible non-LIVE checkpoint with an available restorable snapshot. `Activity` rechecks selection through `AdminPublicationHistory` before dispatch. | `PublicationVersionService::stageVersion(checkpoint, actor)` refreshes checkpoint eligibility **under lock**, compares the current Working state to that snapshot, replaces Working and records Restore provenance. |
| **Revert** | Only the **artist-confirmed current LIVE checkpoint**, whose parent is restorable. The selected ID is passed to the Domain owner, not discarded at the UI boundary. | `PublicationVersionService::stageRevertOfCurrent(actor, expectedLiveCheckpointId)` resolves LIVE and parent **under the lock**, rejects a changed LIVE head before replacing Working, and records the reverted LIVE ID as source. |
| **Reset** | Explicit **Reset changes?** confirmation; no historical version selection. | `PublicationVersionService::resetStagedChanges(actor)` compares Working to **current LIVE** (including selected rights revisions), replaces Working only when needed, and clears stale Restore/Revert context. |

A stale UI projection is not a security or concurrency guard. The Domain validates schema parity and the selected checkpoint's restorable payload. All mutation paths require an authorized Admin actor and use the shared Publication transaction/advisory lock.

## Transaction and representation boundaries

Each operation opens a `DB::transaction` and acquires `pg_advisory_xact_lock(PublicationSnapshot::LOCK_KEY)` before its protected version selection and mutation. That serializes participating Publication operations against each other; it does **not** prove that arbitrary earlier user-interface reads were current. Complete SQL replacement and audit/context writes are transactionally tied; media file cleanup is not.

**Working replacement still uses `TRUNCATE public.<tracked_tables>`, followed by ordered INSERTs** into the Working schema. The current [`PublicationVersionService::replaceWorkingFromCheckpoint()`](../../app/Domain/Publication/PublicationVersionService.php) reads `publication_version_rows`, constructs typed rows in `PublicationSnapshot::RESTORE_TABLES` order and uses exact stored row payloads for matching schema hashes. For recognized historical schema mismatches, the service projects supported legacy fields and component documents (including the legacy `grid`/Image-child model) using `HistoricalCustomPageBlockCanonicalizer`; current-schema blocks are not re-canonicalized. The historical Artwork/Exhibition date projection also uses its explicit version-era conversion path rather than inventing fields. `replaceWorkingFromSchema('committed')` performs the equivalent Working rebuild from LIVE.

This is **different** from current [`PublicationService::commit()`](../../app/Domain/Publication/PublicationService.php): the Working-to-LIVE operation no longer uses wholesale `TRUNCATE committed.*`. It computes a semantic pending diff under lock, deletes only changed/absent committed records in reverse FK order, then inserts missing Working records in forward order. The current tracked set has **16 tables**. The distinct SQL strategies must not be conflated. The [Publication architecture](publication.md#explicit-commit) owns the current Commit sequence.

| Domain operation | Under the shared Publication lock | After the SQL transaction |
| --- | --- | --- |
| **Commit** | Assert schema parity; additionally `SHARE`-lock Working; recompute semantic Pending, including rights selections; choose parent and source; update LIVE rows and checkpoint/Audit/receipts only for actual change | Drain eligible deferred media cleanup when a real checkpoint was published; no-op returns null |
| **Restore** | Refresh selected checkpoint; verify restorable snapshot/schema; compare Working to target; queue abandoned Working media; replace Working; restore rights selection; record context `restore` and Audit | Drain cleanup; return selected checkpoint and count of rows different **from the prior Working** |
| **Revert** | Verify confirmed LIVE ID is still current; find its parent; assert restorable; compare Working to parent; queue abandoned media; replace Working; restore rights; set context `revert` with source **LIVE ID** and Audit | Drain cleanup; return parent target, reverted LIVE checkpoint and count |
| **Reset** | Compare Working with current LIVE including rights selections; if no diff, clear Working context without new Audit; otherwise queue abandoned media, rebuild Working, restore rights selection, clear context and Audit `publication.stage_reset` | Drain cleanup only for changed Working rows; report **Nothing staged** on no-op |

**Counts and rights:** `PublicationVersionService::pendingCount()` and `pendingCountAgainstCheckpoint()` aggregate row deltas across the currently tracked tables plus `MediaRightsPublicationSelections` differences. The reported `changed` from Restore/Revert compares the *old Working* with the chosen target, **not** necessarily the final Working-versus-LIVE pending count. Likewise, a changed working-context or staged Audit event alone cannot force a new public Commit when its semantic Working-versus-LIVE diff is zero.

## Restore: historical checkpoint to Working

[Current Restore sequence](generated/working-operations/restore.mmd).

1. The selected checkpoint ID is rechecked in the Activity action; the Domain refreshes the checkpoint model under the Publication lock and verifies `snapshot_available`/schema compatibility.
2. The service measures differences from the existing Working state, queues media that the replacement would abandon, rebuilds Working using the historical row payloads and applies explicit source-era projections only for recognized compatible schema changes, preserving exact current-schema payloads. Missing historical Artwork description visibility defaults to true; both absent Exhibition override flags project to true together, while explicit flags are preserved. The exact predecessor Vernissage timestamp schema hash is recognized for the type-only transition. Original checkpoint integrity and projected shape validation remain mandatory.
3. It restores the matching Working rights revisions, sets `publication_working_context` to `operation=restore` and `source_publication_checkpoint_id=<selected target>`, and audits `publication.version_restored`.
4. Database commit precedes media cleanup. On successful staging, Activity recomputes pending against LIVE and reports **Version restored to working state**. The public website and existing checkpoints remain unchanged until a later explicit Commit.

**Zero-difference nuance:** `stageVersion()` has no early return for `changed=0` against the selected historical snapshot: it still records the staged Restore context and its Audit event if the operation is otherwise valid. The final public Pending value might be zero. A later semantic no-op Commit clears the context without creating a checkpoint; do not infer automatic deletion of the earlier staged Audit event.

## Revert: confirmed LIVE to its restorable parent

[Current Revert sequence](generated/working-operations/revert.mmd) — confirmed LIVE identity is rechecked under lock.

Current `Activity::performRevertSelectedCommit()` and the single-commit Revert action recheck the selected checkpoint, then call `performRevertCurrentCommit(confirmedCheckpointId)`. The latter explicitly passes the ID to `PublicationVersionService::stageRevertOfCurrent(actor, expectedLiveCheckpointId)`.

Inside the advisory-locked transaction the service **chooses the current LIVE checkpoint**, compares it with the confirmed ID, then loads and validates the parent snapshot. A newer LIVE revision **between UI confirmation and the lock** causes a validation error **before** Working, context or staging Audit are changed. This closes both previously source-identified target-selection windows: (a) UI selection versus Domain target and (b) Domain target versus acquisition of the lock. The artist must refresh and explicitly confirm the new LIVE version rather than silently reverting a different one.

On accepted Revert, the restorable **parent** replaces Working; `publication_working_context` records `operation=revert` with the **reverted LIVE checkpoint ID**, and `publication.commit_revert_staged` captures the selected parent as source metadata. A subsequent real Commit creates a **new checkpoint** in the history lineage; the original LIVE and its parent remain historical records. The Revert operation does **not** delete the original checkpoint or publish the staged parent instantly.

### Historical Revert race: target selected before locking

The following is a **counterexample for old `dev@337da15`**, not an executable current trace. The previous `stageRevertOfCurrent()` loaded LIVE `H` and parent `P` *before* acquiring the advisory lock and did not verify an artist-confirmed H ID. An interleaving with another Commit could therefore stage P after a newer LIVE `H2` had been published, yet attribute the Revert context to old H.

```mermaid
sequenceDiagram
    participant R as Old Revert request
    participant C as Concurrent Commit request
    participant DB as PostgreSQL

    R->>DB: Read current LIVE -> H outside lock
    R->>DB: Read H parent -> P outside lock
    C->>DB: BEGIN; publication advisory lock
    C->>DB: Publish Working as new LIVE H2 (parent H)
    C->>DB: COMMIT; release lock
    R->>DB: BEGIN; publication advisory lock
    R->>DB: Validate old parent P only
    R->>DB: Replace Working from P
    R->>DB: Store revert context source H
    R->>DB: COMMIT; release lock
```

This was a **hypothetical** concurrency failure from dated source inspection, not proof it occurred in Production, Preview or a real two-session test. The required correction—select LIVE/parent and compare the confirmed target ID **under the same lock**—is now present at `dev@50998968`. The [old generated Mermaid](https://github.com/Wiiii90/moeller-lars/blob/5e2e8ac3da2438f00b998674f2e21817582623ab/docs/architecture/generated/working-operations/revert.mmd) remains available in Git history, not as a current implementation diagram.

## Reset: Working to current LIVE

[Current Reset sequence](generated/working-operations/reset.mmd).

After **Reset changes?**, the service computes current Pending under advisory lock. If Pending is zero, it restores the rights Working selection to the current LIVE reference, clears any staged working context and returns **0** without creating a `publication.stage_reset` Audit event or draining media cleanup. Activity shows **Nothing staged**.

When Pending is nonzero, the service queues abandoned Working media, truncates/reloads the **Working** tracked tables from current `committed.*`, restores rights selection, clears the context and appends the single `publication.stage_reset` Audit event. After successful SQL commit, deferred cleanup may drain. Activity shows **Staged changes reset** with a Working-row difference count. No previous Audit event or historical checkpoint is removed by Reset.

## Commit after staging, race checks and recovery

A staged Restore/Revert is a **shared global Working state**, not an actor-private draft. A different Admin can invoke a later Commit; the first successful meaningful Commit under the lock uses the then-current Working rows and current parent/source context, and clears that context. A second Commit with no remaining semantic diff returns null. This is a separate multi-user review/intent policy risk from the now-closed pre-lock Revert-target bug.

**Current-source counterexamples to execute only in a disposable isolated test environment:**

- Confirm LIVE **H**, then publish **H2** from another transaction **before** `stageRevertOfCurrent()` acquires the lock. Revert must reject stale confirmation and preserve Working, context and Audit/receipts; no new Revert checkpoint should appear.
- Commit **H2** while a Revert request is blocked waiting on the Publication advisory lock. After the lock, Revert must read H2 and reject the earlier confirmed H; a pre-lock parent must never be reused.
- Restore/Revert a snapshot already equal to Working, both when it equals and differs from LIVE. Distinguish staged Audit/Context, Pending and later no-op Commit behavior.
- Trigger a schema/FK or historical snapshot restoration failure inside the DB transaction. Verify rollback of tracked Working rows, rights state, working context and Audit—not an assumed file-side rollback.
- Stage a Revert, then let another permitted actor Commit it. Verify the intended notification/review behavior, parent/source version and subsequent zero-diff Commit.
- Exercise cleanup queue, protected historical media and retry after SQL commit; do not treat a file-cleanup error as proof the Publication transaction rolled back.

**Evidence classification:** Historic [`PublicationVersioningTest.php`](https://github.com/Wiiii90/moeller-lars/blob/337da15bc7d4fcbae45f0bb3ed38a99fa4a5e4b7/tests/Integration/Publication/PublicationVersioningTest.php) and later source-pinned `testing@14af6804` Restore/Commit/VersionHistory assertions describe sequential paths, history/source relationships and some no-op behavior. They **do not** execute or prove the concurrent interleavings above in this Docs review. The current curated manifest's anchors were checked by remote source inspection and source-blob parity; the operator's native generator check is independently pinned above. Actual diagram rendering and affected final-candidate runtime qualification remain separate gates.

The single normative [Activity and Publication contract](../admin/activity-publication.md#transactions-and-locks) remains the owner of the actual product requirements. No parallel publication system, extra session-local Revert queue or duplicate Pending channel is authorized.
