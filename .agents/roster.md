# Dev workstream — branch-local coordination

**Next lease token:** 58

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Dev Worker 1 | 57 | Active — Dev Worker 5 support; scope selection | Disjoint bounded code hygiene and performance slices; no overlap with active feature owners or Worker 5's current Pages deletion slice | [dev-1.md](workers/dev-1.md) |
| Dev Worker 5 | 53 | Active — batched Pages deletion prerequisites; source review only | Explicit repository-wide hygiene mandate, in bounded verified slices; coordinate with active feature owners, preserve persisted compatibility, reconcile directly affected tests in the same slice | [dev-5.md](workers/dev-5.md) |
| Dev Worker 7 | 51 | Active — replacement chat reviewing Publication Commit reliability; source/runtime acceptance open | General/Public Navigation and PublicationService, History and Admin Commit/Revert correctness and performance; coordinate Testing and other feature owners | [dev-7.md](workers/dev-7.md) |
| Dev Worker 10 | 26 | Active — rights-processing Validation readiness and completion | Media rights preparation/delivery pipeline, queue-worker integration requirements, current Validation activation evidence and safe rollout handoff; no deployments or artist-data changes without explicit approval | [dev-10.md](workers/dev-10.md) |

Only activated Dev workers receive a row and their own `.agents/workers/dev-N.md` record. This roster belongs exclusively to `dev` and must never receive Docs, Testing or Refactor worker entries. Follow the [shared worker protocol](README.md) for atomic registration, takeover and lease updates.
