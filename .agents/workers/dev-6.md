# Dev Worker 6 — shared Stages

- Branch: `dev`
- Lease: 45
- State: Active
- Assignment: own shared Admin Stage architecture and revise it progressively in user-directed slices; coordinate with feature owners.
- Current slice: use the common editor/preview frame, vertical scroll owner and field spacing in General Appearance (Global, Title, Menu, Page), preserving existing data, autosave, device preview, tabs and More space. Replace the former absolute/hidden panel layout with Filament client visibility at the actual schema grid item. Ordinary nested editor form grids now use the same row/column spacing; retire Pages' private 0.6rem exception. Compound controls keep their own internal rhythm. Remove redundant General control chrome and use shared decoration for Angle; keep Contact/Legal/Regional behavior and appearance-specific favicon geometry. Prior no-horizontal-scroll and panel alignment changes retained.
- Source baseline: `559447333475236923802e6632ba399d3165c699`. Inspected the shared frame, General schema/preview, responsive rules, Pages and Custom Pages schema grids, control registration and Angle view.
- Verification: source-level only; actual rendered alignment, fixed expanded height, scrollWidth/clientWidth, four-tab switching, dropdowns, preview sizing and gradient controls need browser verification. General data mutations and Legal persistence remain untouched.
- Next: review all editor modes in browser at wide/narrow widths; follow up any remaining intrinsic component geometry with its owner.

- Spacing clarification: the former `.admin-pages-workspace .pages-stage-new-fields { row-gap: .6rem; }` rule and both schema class assignments were removed in `30da2e3`. Rechecked the current Stage/General/Journal/Gallery/Custom Pages CSS. The global and Dev rules now explicitly prohibit consumer-specific Stage field spacing including nested ordinary rows; intrinsic shared compound-control geometry is distinct. Browser verification still pending.

- Editor footer slice: shared Blade component and Stage-owned CSS render Discard All / Submit All on the left and Discard / Submit on the right, with a single loading boundary. Pages and Custom Pages Selected now support both single and batch mutation paths using the same validators, optimistic originals and transaction. Batch submit processes drafts of current selection; discard all clears unsaved drafts as Journal does. Gallery upload and selected tooltips retain their distinct media semantics. Source baseline: `1377760d3f05151bcea01ba22fcd8f2f059884e3`. Runtime and browser acceptance pending; exercise multi-selection, failed batch rollback, draft retention and narrow footer accessibility. No deployments or CI.
