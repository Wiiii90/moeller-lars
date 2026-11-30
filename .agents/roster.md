# Dev workstream — branch-local coordination

**Next lease token:** 52

| Worker | Lease | State | Claimed work | Own task record |
| --- | ---: | --- | --- | --- |
| Dev Worker 1 | 48 | Active — Blog table responsive action/column cleanup source-implemented; runtime and browser checks pending | Journal Blog and Exhibitions editor, Blog table responsiveness; coordinate common tables with Stage owner Dev Worker 6 | [dev-1.md](workers/dev-1.md) |
| Dev Worker 2 | 50 | Active — embedded editors separated from public Pages hierarchy; Content counts and drag-only Layout dialog source-implemented; runtime/browser and migration qualification pending | Pages and Custom Pages editor; embedded Gallery/Hero/Journal full child pages, sidebar navigation, Name link and table; coordinate Journal Dev Worker 1, Gallery Dev Worker 4 and Stage Dev Worker 6 | [dev-2.md](workers/dev-2.md) |
| Dev Worker 4 | 46 | Active — corrected Dummy Gallery Working Artwork member lookup; public publication gate unchanged; Validation runtime acceptance pending | Gallery/Artwork editor and Public Preview; coordinate Hero Gallery source consumers with Stage owner | [dev-4.md](workers/dev-4.md) |
| Dev Worker 5 | 44 | Active — code hygiene and dead-source elimination | Explicit repository-wide hygiene mandate, in bounded verified slices; coordinate with active feature owners, preserve persisted compatibility, reconcile directly affected tests in the same slice | [dev-5.md](workers/dev-5.md) |
| Dev Worker 6 | 45 | Active — shared Stage orientation and iterative redesign | Shared Admin Stage components, geometry, controls and interaction contracts across pages; coordinate feature-specific changes with existing feature owners and shared dialog/control owners | [dev-6.md](workers/dev-6.md) |
| Dev Worker 7 | 51 | Active — replacement chat reviewing Publication Commit reliability; source/runtime acceptance open | General/Public Navigation and PublicationService, History and Admin Commit/Revert correctness and performance; coordinate Testing and other feature owners | [dev-7.md](workers/dev-7.md) |
| Dev Worker 8 | 49 | Active — continued after context limit; Gallery Submit preference source-integrated, shared dialog review ongoing | Shared Admin dialogs, action chrome, PanelControl and Settings-only convenience preferences; coordinate direct feature consumers with their owners | [dev-8.md](workers/dev-8.md) |
| Dev Worker 10 | 26 | Active — rights-processing Validation readiness and completion | Media rights preparation/delivery pipeline, queue-worker integration requirements, current Validation activation evidence and safe rollout handoff; no deployments or artist-data changes without explicit approval | [dev-10.md](workers/dev-10.md) |

Only activated Dev workers receive a row and their own `.agents/workers/dev-N.md` record. This roster belongs exclusively to `dev` and must never receive Docs, Testing or Refactor worker entries. Follow the [shared worker protocol](README.md) for atomic registration, takeover and lease updates.
