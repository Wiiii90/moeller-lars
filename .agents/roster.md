# Dev workstream — branch-local coordination

**Next lease token:** 56

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Dev Worker 1 | 52 | Active — shared calendar placeholder and clear header action updated; source and state checks passed; browser acceptance pending | Journal Blog and Exhibitions editor, Blog table responsiveness; coordinate common tables with the shared Stage owner when assigned | [dev-1.md](workers/dev-1.md) |
| Dev Worker 2 | 50 | Active — rejected hierarchy decoration removed; invisible receiving seam stabilized and ancestor drop arbitration source-corrected; integrated nesting still unverified | Pages and Custom Pages editor; embedded Gallery/Hero/Journal full child pages, sidebar navigation, Name link and table; coordinate Journal Dev Worker 1, Gallery Dev Worker 4 | [dev-2.md](workers/dev-2.md) |
| Dev Worker 3 | 54 | Active — single-line header source corrected; message completeness and browser acceptance open | Admin Notifications inbox/header and Activity surfaces, audit-to-feedback presentation and dispatch contracts; coordinate shared mutation owners with active feature workers | [dev-3.md](workers/dev-3.md) |
| Dev Worker 4 | 55 | Active — normal/quiet modal popup teardown and historical catalog-name guard source-corrected; runtime acceptance and close-only write boundary pending; Materials next | Gallery/Artwork editor and Public Preview; align shared catalog with Dev Worker 8 | [dev-4.md](workers/dev-4.md) |
| Dev Worker 5 | 53 | Active — shared component media detection and Storage projection; source review only | Explicit repository-wide hygiene mandate, in bounded verified slices; coordinate with active feature owners, preserve persisted compatibility, reconcile directly affected tests in the same slice | [dev-5.md](workers/dev-5.md) |
| Dev Worker 7 | 51 | Active — replacement chat reviewing Publication Commit reliability; source/runtime acceptance open | General/Public Navigation and PublicationService, History and Admin Commit/Revert correctness and performance; coordinate Testing and other feature owners | [dev-7.md](workers/dev-7.md) |
| Dev Worker 8 | 49 | Active — short delete preference labels and shared Help wrapping corrected; browser acceptance pending | Shared Admin dialogs, action chrome, PanelControl, Exhibition Details and catalog selection (explicitly transferred from Dev Worker 1), Settings-only convenience preferences | [dev-8.md](workers/dev-8.md) |
| Dev Worker 10 | 26 | Active — rights-processing Validation readiness and completion | Media rights preparation/delivery pipeline, queue-worker integration requirements, current Validation activation evidence and safe rollout handoff; no deployments or artist-data changes without explicit approval | [dev-10.md](workers/dev-10.md) |

Only activated Dev workers receive a row and their own `.agents/workers/dev-N.md` record. This roster belongs exclusively to `dev` and must never receive Docs, Testing or Refactor worker entries. Follow the [shared worker protocol](README.md) for atomic registration, takeover and lease updates.
