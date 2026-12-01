# Testing workstream — branch-local coordination

**Next lease token:** 12

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Testing Worker 1 | 11 | active | Feature repairs and application defect routing; shared Unit/concurrency/Analyse isolation and combined campaign preparation | [.agents/workers/testing-1.md](workers/testing-1.md) |
| Testing Worker 2 | 9 | active | Full Admin browser/component/E2E qualification and owner-required Admin→Preview→Commit→Public chains; Admin fixtures/selectors and Playwright config; coordinate isolated run with Testing-1 | [.agents/workers/testing-2.md](workers/testing-2.md) |
| Testing Worker 3 | 10 | active | JS, Unit, Integration, Migration, Public browser, concurrency and static quality; cutover integrity; coordinate execution with Testing-1 | [.agents/workers/testing-3.md](workers/testing-3.md) |

This roster belongs exclusively to `testing`. Follow [the shared worker protocol](README.md); never import active records from another branch.
