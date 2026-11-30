# Dev workstream — branch-local coordination

**Next lease token:** 49

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Dev Worker 1 | 48 | Active — Blog table responsive action/column cleanup source-implemented; runtime and browser checks pending | Journal Blog and Exhibitions editor, Blog table responsiveness; coordinate common tables with Stage owner Dev Worker 6 | [dev-1.md](workers/dev-1.md) |
| Dev Worker 2 | 47 | Active — complete embedded Gallery/Journal module contract recovered; rejected Gallery two-column mode removed source-only, local module editing/dashed content tree unresolved; browser verification pending | Pages and Custom Pages editor, component layouts, Layout name/heading and table content; coordinate Legal owner Dev Worker 7 and shared Dialog owner Dev Worker 8 | [dev-2.md](workers/dev-2.md) |
| Dev Worker 4 | 46 | Active — cross-Stage instantaneous pane switching integrated for Gallery, Pages, Custom Pages and Journal; global/Dev/Refactor/Testing rules updated; browser acceptance pending | Gallery/Artwork editor and shared Stage interaction performance audit; coordinate Journal, Pages, shared Stage owners | [dev-4.md](workers/dev-4.md) |
| Dev Worker 5 | 44 | Active — code hygiene and dead-source elimination | Explicit repository-wide hygiene mandate, in bounded verified slices; coordinate with active feature owners, preserve persisted compatibility, reconcile directly affected tests in the same slice | [dev-5.md](workers/dev-5.md) |
| Dev Worker 6 | 45 | Active — shared Stage orientation and iterative redesign | Shared Admin Stage components, geometry, controls and interaction contracts across pages; coordinate feature-specific changes with existing feature owners and shared dialog/control owners | [dev-6.md](workers/dev-6.md) |
| Dev Worker 7 | 37 | Active — shared Pages/Home and Custom component Heading override inheritance fix source-implemented; browser/Testing pending | General and Public Navigation; targeted PageHeadingFields, SitePageHeading, Custom Page override compatibility; coordinate with Dev Worker 2 | [dev-7.md](workers/dev-7.md) |
| Dev Worker 8 | 40 | Active — Settings-only Convenience Settings panel for Pages, Custom Pages and Dashboard; existing preference semantics preserved; browser acceptance pending | Restore X at top-right only in affected form dialogs; scope shared dialog action chrome and direct consumers, coordinate overlapping areas with existing owners | [dev-8.md](workers/dev-8.md) |
| Dev Worker 10 | 26 | Active — rights-processing Validation readiness and completion | Media rights preparation/delivery pipeline, queue-worker integration requirements, current Validation activation evidence and safe rollout handoff; no deployments or artist-data changes without explicit approval | [dev-10.md](workers/dev-10.md) |

Only activated Dev workers receive a row and their own `.agents/workers/dev-N.md` record. This roster belongs exclusively to `dev` and must never receive Docs, Testing or Refactor worker entries. Follow the [shared worker protocol](README.md) for atomic registration, takeover and lease updates.
