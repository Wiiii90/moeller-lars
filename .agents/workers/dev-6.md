# Dev Worker 6 — shared Stages

- Branch: `dev`
- Lease: 45
- State: Active
- Assignment: own shared Admin Stage architecture and revise it progressively in user-directed slices; coordinate with feature owners.
- Current slice: user browser evidence exposed horizontal editor overflow, a five-pixel date-label baseline mismatch and excessive vertical row spacing after the previous Stage scrollbar change. Correct the shared icon-only move/delete action rail and media repeater column budget, align their responsive threshold, normalize label Help line height, and centralize the Stage form row and top inset rhythm. Stage RichEditor tools wrap rather than expose horizontal scrollbar chrome. Vertical scrolling remains native; horizontal overflow is not an allowed layout mode.
- Source baseline: `0e98f655052d239637e0cc3d38f43e4bb63b12dc`. Inspected current Journal schema, shared media repeater view/table contracts, partial-date label and Filament field wrapper styles, shared Stage scroll owner and direct consumers. Previous Editor heading and panel grid visibility correction retained.
- Verification: source-level review only; user browser screenshots apply to the previous implementation. Actual geometry, scroll width, expanded panel contents and dropdown placement require browser review. No runtime tests or deployment.
- Next: verify no horizontal overflow with populated Gallery and expanded rich-text panels, matching date baselines and Stage row spacing across editor modes and widths. The Dev skill now records the no-horizontal-scrollbar and geometry gate.
