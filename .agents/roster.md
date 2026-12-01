# Testing workstream — branch-local coordination

**Next lease token:** 7

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Testing Worker 1 | 5 | active | Qualify frozen Dev ddb3f6911e9a: exact-source parity, isolated PostgreSQL/migration/restore and curated full application/browser/media suites; coordinate physical catalog with Docs-3 | [.agents/workers/testing-1.md](workers/testing-1.md) |

This roster belongs exclusively to `testing`. Follow [the shared worker protocol](README.md); never import active records from another branch.
