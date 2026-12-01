# Docs workstream — shared coordination

**Next lease token:** 8

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Docs Worker 1 | 6 | active | Source-verified documentation reconciliation, canonical ownership, worker-method upkeep | [docs-1](workers/docs-1.md) |
| Docs Worker 2 | 5 | active | Admin navigation and hierarchy contract reconciliation (bounded; coordinate shared owners with Docs Worker 1) | [docs-2](workers/docs-2.md) |
| Docs Worker 3 | 7 | active | Migration/release invariants and frozen-candidate physical PostgreSQL catalog/ER qualification | [docs-3](workers/docs-3.md) |

This roster owns **only registration, lease and claimed scope**. Each worker's linked record owns actual progress/next actions, and the reusable [documentation method](skills/docs/SKILL.md) owns how to work. Changes of owner, replacement, retirement and sign-out must follow the [single worker protocol](README.md) on this branch.

Mission: maintain an accurate, layered human/agent manual based on verified current `dev` application source. Give each accepted invariant one normative home, keep implementation/operation boundaries clear, and preserve source-pinned historical evidence without making it today's execution report. Do not import provisional tasks from other workstreams.

Documentation publication to `dev` is a **separately authorized, reviewed transfer of permanent files built on the then-current destination head**. Temporary `.agents/roster.md`, `.agents/workers/`, private investigation notes and this branch's root `AGENTS.md` never cross with it.
