# Testing workstream — branch-local coordination

**Next lease token:** 11

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Testing Worker 1 | 8 | active | Bootstrap warning correction and grouped Feature verification handoff; awaiting local results | [.agents/workers/testing-1.md](workers/testing-1.md) |
| Testing Worker 2 | 9 | active | Independent browser dialog scroll-lock failure source review and focused evidence handoff; no Feature/bootstrap edits | [.agents/workers/testing-2.md](workers/testing-2.md) |
| Testing Worker 3 | 10 | active | Independent public-gallery JavaScript regression verification and source review | [.agents/workers/testing-3.md](workers/testing-3.md) |

This roster belongs exclusively to `testing`. Follow [the shared worker protocol](README.md); never import active records from another branch.
