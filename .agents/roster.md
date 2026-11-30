# Dev workstream — branch-local coordination

**Next lease token:** 44

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Dev Worker 1 | 42 | Active — replacement chat continues Journal (Blog and Exhibitions); exhibition settings simplification and current Stage/browser acceptance in progress | Journal Stage, organizer/venue directories, private preview and per-Exhibition presentation; coordinate shared controls and template ownership with Dev Workers 4/2/8 | [dev-1.md](workers/dev-1.md) |
| Dev Worker 2 | 41 | Active — Pages and Custom Pages now use Journal-style New/Selected/Settings with individual selected draft editors; Custom Page Layout is a toolbar Viewer dialog; browser acceptance pending | All Pages/Home page identities, hierarchy, type/template configuration, Page Settings and dialogs, Pages Stage, and Custom Page model/editor/Public composition; explicit transfer from retired Dev Worker 5; coordinate shared Journal, Gallery and controls with owners | [dev-2.md](workers/dev-2.md) |
| Dev Worker 3 | 36 | Active — separated Hero source Gallery row from all expanded candidate rows; source review complete, runtime/browser acceptance pending | Hero Artworks Stage/Public Preview and explicitly requested Hero source-list row ownership correction; coordinate other Hero source actions with Dev Worker 6 | [dev-3.md](workers/dev-3.md) |
| Dev Worker 4 | 38 | Active — original holder explicitly reinstated by user; Gallery source changes retained for verification | Gallery/Artwork and Public video presentation; coordinate shared owner changes | [dev-4.md](workers/dev-4.md) |


| Dev Worker 7 | 37 | Active — scoped cross-workspace editorial length-limit review committed; browser/Testing acceptance pending | General Legal and explicit length-cap cleanup in shared Journal, Custom Page, page metadata and Storage rights consumers; coordinate with workers 1, 2 and 10 | [dev-7.md](workers/dev-7.md) |
| Dev Worker 8 | 40 | Active — shared compact empty-table row styling corrected; dialog X/Submit runtime regression remains open, browser acceptance pending | Restore X at top-right only in affected form dialogs; scope shared dialog action chrome and direct consumers, coordinate overlapping areas with existing owners | [dev-8.md](workers/dev-8.md) |
| Dev Worker 10 | 26 | Active — rights-processing Validation readiness and completion | Media rights preparation/delivery pipeline, queue-worker integration requirements, current Validation activation evidence and safe rollout handoff; no deployments or artist-data changes without explicit approval | [dev-10.md](workers/dev-10.md) |

Only activated Dev workers receive a row and their own `.agents/workers/dev-N.md` record. This roster belongs exclusively to `dev` and must never receive Docs, Testing or Refactor worker entries. Follow the [shared worker protocol](README.md) for atomic registration, takeover and lease updates.
