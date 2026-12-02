# Testing workstream — branch-local coordination

**Next lease token:** 13

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Testing Worker 1 | 11 | active | Feature repairs and application defect routing; shared Unit/concurrency/Analyse isolation and combined campaign preparation | [.agents/workers/testing-1.md](workers/testing-1.md) |
| Testing Worker 2 | 12 | active | R03/R05/application R06/UI-content R07 closure; Admin browser and R10 handoff; pending Preview measurement disposition | [.agents/workers/testing-2.md](workers/testing-2.md) |
| Testing Worker 3 | 10 | active | JS, Unit, Integration, Migration, Public browser, concurrency and static quality; cutover integrity; coordinate execution with Testing-1 | [.agents/workers/testing-3.md](workers/testing-3.md) |

This roster belongs exclusively to `testing`. Follow [the shared worker protocol](README.md); never import active records from another branch.
