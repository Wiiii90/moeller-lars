# Dev Worker 7 — General Admin Page

- **Branch:** `dev`
- **Lease:** 37
- **Status:** Active; unsupported Legal text-length gates removed in source; browser/Testing acceptance pending.
- **Scope:** General Legal, shared Rich Text/tab and persisted media-rights consumers.
- **Baseline:** `041aeb322dc3818034bf3065246938912093f07d`.
- **Finding:** The 20,000-character limit was duplicated in the Legal editor metadata and PublicContentSetting model but has no matching text-column constraint. The model measured serialized rich-text HTML length instead of visible copy. The separate default media copyright limit of 500 visible characters belongs to the media metadata policy.
- **Change:** Remove 20,000-character gates in the four long-form Legal fields and the unrelated raw markup limit on inherited copyright. Preserve legal storage keys, safe markup and type checks, 500-visible-character copyright rule, user-authored data, audit and public rendering.
- **Verification:** Source trace and checked remote commit only; no runtime, migrations, tests, browser review, CI or deployment.
- **Testing handoff:** Replace obsolete 20,001-character rejection in GeneralSettingsPersistenceTest with positive long-form persistence and reload, verify formatted markup and clean validation of unsupported syntax, repeat tab switch/blur, confirm no-op versus real audit and inherited 500-visible-character media copyright.
