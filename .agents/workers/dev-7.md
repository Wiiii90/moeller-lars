# Dev Worker 7 — General Admin Page

- **Branch:** `dev`
- **Lease:** 37
- **Status:** Active; Legal Rich Text selector rebuilt on canonical single-editor model; browser review pending.
- **Scope:** General Legal, shared Stage switcher's optional server-backed mode and Help chrome, central Rich Text framing, direct editable/persisted legal fields.
- **Source baseline:** `9efe4438ccf183224357debf72f5a8d47c4abc74`.
- **Root cause:** Five separately mounted Rich Editors occupied five Filament form positions despite Alpine `x-show`, producing progressive vertical offsets; a composite Help tab gave both wrapper and inner `admin-action` separate selection/hover treatments. General input styling also overrode the intrinsic Rich Text frame.
- **Change:** Single active `AdminRichText` schema selected from one five-field metadata map, server-session-selected tab, previous-field autosave through the existing canonical persistence method, one unified outer tab visual treatment and separate Bulb, no competing General overrides of the shared Editor frame. Legacy text and the five storage keys are preserved. Dev role skill updated with the generalized regression rule.
- **Verification:** Source trace and checked remote commit only; no local application runtime, migrations, browser checks, automated tests, Continuous Integration or deployment.
- **Testing handoff:** Verify selection at all five tabs (especially repeated rightward/leftward switching), stable editor top offset, focus/hover with lightbulbs, full four-sided Editor frame, no duplicate labels, small viewport, save on blur and on switching, unchanged plain-text legacy values, reload/session restoration, Public legal output and inherited copyright plain-text metadata. Test runner and authored tests belong to Testing worker.
