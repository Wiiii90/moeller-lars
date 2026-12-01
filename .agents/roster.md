# Testing workstream — branch-local coordination

**Next lease token:** 7

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Testing Worker 1 | 5 | active | Reconcile active Dev snapshots, curate canonical tests for changed functionality and prepare the next isolated qualification after a future freeze | [.agents/workers/testing-1.md](workers/testing-1.md) |
| Testing Worker 2 | 6 | active | Public media authorization, reference visibility and rights-related regression coverage; coordinate shared fixtures with Worker 1 | [.agents/workers/testing-2.md](workers/testing-2.md) |

This roster belongs exclusively to `testing`. Follow [the shared worker protocol](README.md); never import active records from another branch.
