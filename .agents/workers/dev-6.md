# Dev Worker 6 — Admin sidebar navigation

- Branch: `dev`
- Lease: 56
- State: Active
- Checked registration base: `764d6c19f9e8ccd98ff84efff7b0d910d13058be`

## Assignment

Own the shared Admin sidebar navigation presentation, interaction and responsive shell. Coordinate embedded editor hierarchy and navigation data changes through Org; public navigation and publication remain with Dev Worker 7. Preserve shared shell contracts and avoid parallel renderers or local workarounds.

## Current state

- Sidebar: compact shared geometry from `9614225c8e2d7eef434afd55d67cbe608fde57b0` retained (2.2rem step, unchanged icons and row height). User browser screenshot showed inner solid and dotted trunks displaced right of their parent icon centers. Replace the former negative-offset connector geometry with a recursive two-column child grid: each connector column starts at its parent row origin, and the child row and descendants share the next column. Active and inactive nodes use the same grid; root icon axis and solid/dotted treatments retained. Source base: `8ffcc2b1a9df9e5d2bfa5fd5e7e221683b01d114`. Real application browser acceptance pending.
- Dialogs: user explicitly extended the assignment to remove heading-only dialogs. Reviewed project-owned Admin confirmation entrypoints across Pages, Custom Pages, Gallery/Hero, Journal, Dashboard, Activity, Storage and the shared dialog adapter. Added consequence descriptions to single/bulk Custom Page component and Page deletion, including when there are no child pages, and shared Dashboard deletion. Existing Storage delete forms already always include explanatory text; keep it in the body without duplicating it in the header. Require callers of `AdminDialog::confirm()` to explicitly provide the description argument; null is reserved for an always-visible explanatory body. Following user feedback, shortened both Custom Page component deletion descriptions to one sentence about removal from Working. Existing conditional bypass, content, validation, mutations and modal geometry are unchanged. Checked source base: `98f9187a6e433b90216d2b9892d9fc030bc5f6fa`. No runtime or browser test performed.
- Pending durable consolidation: Docs should update `docs/admin/dialogs.md` to require meaningful content in every confirmation, including the no-child case; existing controls/viewer content need no redundant explanatory prose. Testing should cover single/bulk component/page deletions (with and without child pages), Dashboard deletion and Storage confirmation bodies, plus the required description argument. Testing should also verify each connector x-coordinate equals its parent icon center, at multiple depths, both active/inactive and solid/dotted, not merely uniform indentation. No tests edited by Dev.

- Cascade confirmation follow-up: actual embedded child pages are resolved with the same ownership/type-checked `CustomPageComponentPageService::resolve(..., required: false)` used by deletion; single/bulk component deletion and component type conversion reuse the existing Pages named child-impact view. A resolved child page forces confirmation even with Delete without confirmation enabled, consistent with ordinary Pages. Missing/stale references do not claim a child deletion. Ordinary deletion descriptions are concise; Pages retains its existing named child list. No domain mutation changed. Base: `6a85476e0c792c15547911ec7ff0526cc6ea28c8`. Existing Gallery/Journal guards prevent deleting populated child workspaces; other indirect effects (e.g. Gallery unpublish removing Hero source memberships) need separate scoped review, not claimed covered. Testing: named child lists, stale references, ordinary component, mixed bulk, conversion and bypass preference with/without real child; verify unchanged mutation guards.

## Next

Await browser feedback on sidebar and cascade confirmation; verify remaining indirect effects separately when assigned.
