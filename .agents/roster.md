# Dev workstream — branch-local coordination

**Next lease token:** 48

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Dev Worker 1 | 42 | Active — replacement chat continues Journal (Blog and Exhibitions); exhibition settings simplification and current Stage/browser acceptance in progress | Journal Stage, organizer/venue directories, private preview and per-Exhibition presentation; coordinate shared controls and template ownership with Dev Workers 4/2/8 | [dev-1.md](workers/dev-1.md) |
| Dev Worker 2 | 47 | Active — Custom Page rich-text pointer area and New/Selected private draft preview source-committed; browser acceptance and Stage Settings gap pending | Pages and Custom Pages editor, component layouts, Layout name/heading and table content; coordinate Legal owner Dev Worker 7 and shared Dialog owner Dev Worker 8 | [dev-2.md](workers/dev-2.md) |
| Dev Worker 4 | 46 | Active — Gallery Between Artworks setting and Public separators retired with Working/Committed migration; Artwork slug help added; runtime/browser and Testing verification pending | Gallery/Artwork editor and Public Preview; align shared controls with Journal owner | [dev-4.md](workers/dev-4.md) |
| Dev Worker 5 | 44 | Active — code hygiene and dead-source elimination | Explicit repository-wide hygiene mandate, in bounded verified slices; coordinate with active feature owners, preserve persisted compatibility, reconcile directly affected tests in the same slice | [dev-5.md](workers/dev-5.md) |
| Dev Worker 6 | 45 | Active — shared Stage orientation and iterative redesign | Shared Admin Stage components, geometry, controls and interaction contracts across pages; coordinate feature-specific changes with existing feature owners and shared dialog/control owners | [dev-6.md](workers/dev-6.md) |
| Dev Worker 7 | 37 | Active — fixing canonical Rich Text autosave, no inline General errors and detailed failure Notifications; browser/Testing acceptance pending | General Legal editor and persistence, central Notification error presentation, direct media copyright consumer | [dev-7.md](workers/dev-7.md) |
| Dev Worker 8 | 40 | Active — Layout Dialog native Sortable geometry stabilized and invalid nested drops rejected; Pages/Custom Page table follow-up separate; browser acceptance pending | Restore X at top-right only in affected form dialogs; scope shared dialog action chrome and direct consumers, coordinate overlapping areas with existing owners | [dev-8.md](workers/dev-8.md) |
| Dev Worker 10 | 26 | Active — rights-processing Validation readiness and completion | Media rights preparation/delivery pipeline, queue-worker integration requirements, current Validation activation evidence and safe rollout handoff; no deployments or artist-data changes without explicit approval | [dev-10.md](workers/dev-10.md) |

Only activated Dev workers receive a row and their own `.agents/workers/dev-N.md` record. This roster belongs exclusively to `dev` and must never receive Docs, Testing or Refactor worker entries. Follow the [shared worker protocol](README.md) for atomic registration, takeover and lease updates.
