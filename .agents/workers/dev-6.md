# Dev Worker 6 — shared Stages

- Branch: `dev`
- Lease: 45
- State: Active
- Assignment: own shared Admin Stage architecture and revise it progressively in user-directed slices; coordinate with feature owners.
- Current slice: use the common Editor heading in both Journal templates; align the shared panel header in its actual grid cells and hide the complete configuration grid item through Filament client visibility, retaining state and existing disabled semantics. Restore one thin native scrollbar for Gallery, Journal, Pages and Custom Pages editor forms, including Settings and selected/staged forms, with a stable inner gutter and no obsolete editor fade or Gallery-owned hidden-scrollbar rules.
- Source baseline: `3fe7fa926edd986df8b7c5fe6f96e2fddc15003a`. Checked Filament 5.7.6 Group, Schema, component wrapper and client visibility implementations against locked dependencies.
- Verification: source comparison and direct consumer markup checked; runtime and browser acceptance pending. Testing should cover open/closed and enabled/disabled panel geometry, retained form state, all editor modes, dropdown placement and fixed Stage height.
- Next: user browser review and next concrete Stage slice. General, Hero, other Stage panes, document and dialog scrollbar policies remain unchanged.
