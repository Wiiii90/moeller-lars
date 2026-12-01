# Dev workstream — branch-local coordination

**Next lease token:** 57

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Dev Worker 1 | 52 | Active — shared calendar placeholder and clear header action updated; source and state checks passed; browser acceptance pending | Journal Blog and Exhibitions editor, Blog table responsiveness; coordinate common tables with the shared Stage owner when assigned | [dev-1.md](workers/dev-1.md) |
| Dev Worker 2 | 50 | Active — obsolete component references permit unpublish/removal without blocking sibling edits; 31 isolated PHP checks passed; application acceptance pending | Pages and Custom Pages editor; embedded Gallery/Hero/Journal full child pages, sidebar navigation, Name link and table; coordinate Journal Dev Worker 1, Gallery Dev Worker 4 | [dev-2.md](workers/dev-2.md) |
| Dev Worker 3 | 54 | Active — single-line header source corrected; message completeness and browser acceptance open | Admin Notifications inbox/header and Activity surfaces, audit-to-feedback presentation and dispatch contracts; coordinate shared mutation owners with active feature workers | [dev-3.md](workers/dev-3.md) |
| Dev Worker 4 | 55 | Active — user confirmed dropdown works; performance findings recorded; full browser coverage pending | Gallery/Artwork editor and Public Preview; coordinate shared catalog changes with the Journal feature owner | [dev-4.md](workers/dev-4.md) |
| Dev Worker 5 | 53 | Active — conditional Layout visibility indexing and batched Hero reference projection; source review only | Explicit repository-wide hygiene mandate, in bounded verified slices; coordinate with active feature owners, preserve persisted compatibility, reconcile directly affected tests in the same slice | [dev-5.md](workers/dev-5.md) |
| Dev Worker 6 | 56 | Active — compact shared sidebar geometry committed; browser feedback pending | Shared Admin sidebar navigation presentation, interaction and responsive shell; coordinate embedded editor hierarchy with Dev Worker 2 and preserve public navigation ownership of Dev Worker 7 | [dev-6.md](workers/dev-6.md) |
| Dev Worker 7 | 51 | Active — replacement chat reviewing Publication Commit reliability; source/runtime acceptance open | General/Public Navigation and PublicationService, History and Admin Commit/Revert correctness and performance; coordinate Testing and other feature owners | [dev-7.md](workers/dev-7.md) |
| Dev Worker 10 | 26 | Active — rights-processing Validation readiness and completion | Media rights preparation/delivery pipeline, queue-worker integration requirements, current Validation activation evidence and safe rollout handoff; no deployments or artist-data changes without explicit approval | [dev-10.md](workers/dev-10.md) |

Only activated Dev workers receive a row and their own `.agents/workers/dev-N.md` record. This roster belongs exclusively to `dev` and must never receive Docs, Testing or Refactor worker entries. Follow the [shared worker protocol](README.md) for atomic registration, takeover and lease updates.
