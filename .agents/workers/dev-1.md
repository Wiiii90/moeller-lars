# Dev Worker 1 — code hygiene support

- Branch: `dev`
- Lease: 57
- Assignment: The user activated a new Dev worker to share Dev Worker 5's workload.
- Checked source base: `11fa3d54e9d4cf74ee635dab8d1f6cce069c0e7a`.
- Completed slices:
  - `333b8e3ce303d890b57178d95b292bd8e439a9f8`: Removed the obsolete `CustomPageComponentPageService::workspaceUrl()` method and Filament import. Custom Page projection calls the existing presentation owner directly. Focused callers inspected; connector code search was not exhaustive. Testing: verify embedded Gallery/Hero/Blog/Exhibition Name links and invalid/missing child references.
  - Admin Blog metrics: `JournalWorkspace::loadPostMetrics()` now reads grouped database counts by raw state instead of materializing all BlogPost models, transferring only one row per distinct state. Missing states are zero, counts are integers, and the total includes every state as before. Empty sections yield zero. No change to labels, analytics requests, refresh cadence, search/status filter behavior, ordering, publication or mutations. Database query count remains one for this projection; reduced row transfer/model hydration is a source-level finding, not a measured latency claim.
- Evidence: Inspected the model casts, existing Journal load/refresh paths, metrics and empty-state Blade consumers, and relevant Journal tests. No state accessor or cast changes the grouping. Source diff restricted to the Blog metrics method and coordination records. Runtime/browser checks not executed.
- Testing handoff: Verify empty Blog, all four Working states including scheduled/published timestamps, section isolation, search/status filters retaining unfiltered counters, and refresh after mutations. Confirm one grouped query and no full BlogPost model read for the metrics projection; existing list reads remain independent. No test changes in this slice.
- Coordination: Worker 5 owns remaining Public/Preview presentation candidates. Avoid navigation, publication, rights and active worker scopes. No takeover of Worker 5's lease.
- Next: Choose another disjoint bounded hygiene candidate after checking fresh roster and Worker 5 record. Historical module/heading/dummy-gallery compatibility requires persisted-state and history evidence before removal. Live Preview refresh optimization requires actual browser/request measurements.
- Boundaries: No routine test or general documentation edits, workflow runs, deployments or branch promotion.
- Out-of-scope findings: Exhibition date-state counts still require canonical partial-date evaluation; no change made to those semantics.

## Refactor Worker 1 — candidate handoff 2026-12-01 (Dev-1)

Checked `dev@25e5626c6bbc20cec9eefbfc15562a780bd3b53c` (read-only). These are **disjoint, bounded future hygiene candidates**, not permission to change public navigation, persist a new schema or run CI. Preserve current lease 57 and the worker's own chosen Next. Confirm the direct consumers before touching code.

1. **Custom Page save validation repeated (confirmed, candidate for next isolated slice).** `CustomPageEditorialService::persist()` normalizes blocks and invokes `assertEditableComponents()` before checking an unchanged fingerprint; on changed writes `$settings->save()` also runs the `CustomPageSetting::saving` hook, which again normalizes and `validateBlocks(false)`. Each pass inspects all blocks; `validateMediaComponent` queries `MediaAsset::find(id)` for each media block, so unchanged sibling media can cause per-item DB reads *twice* on one changed edit. Determine whether validation can be performed exactly once for a changed write **without weakening the model save invariant or changing no-op validation/error behavior**. Avoid skip-validation flags, a secondary validator/compatibility adapter or a cross-request asset cache. Trace all save entrypoints and stale transactions; only implement if a coherent owner-preserving correction is established.
2. **Journal Blog rank read (separate candidate, not the metrics slice).** `JournalWorkspace::loadPosts()` still executes an unbounded ordered `pluck('id')` for *all* posts in the Section to compute rank/up/down, even though table/media results are paged. Investigate whether the rank/order affordances can be computed without materializing every ID on each list refresh, preserving unfiltered canonical position under search/status and page changes. This is separate from the **already completed** Dev-1 Blog metrics aggregation; do not redo that improvement or copy Exhibition chronology logic. Coordinate with Dev-5 if its current Public/Preview scope changes.
3. **Evidence:** source-level repeated passes/query shape verified; actual query count, latency, request/refresh frequency and saving edge cases not measured. Keep release/testing gate and update own task record with any validated correction.

Dev-5 receives a different Public read-side candidate; no overlapping file edits are intended.
