# Dev Worker 7 — General Admin Page

- **Branch:** `dev`
- **Lease:** 37
- **Status:** Active; requested editorial length-limit review implemented; runtime/Testing acceptance outstanding.
- **Claimed scope:** General Legal editorial text plus explicit cross-workspace audit of limits in Blog/Journal, Custom Page, page metadata and Storage media rights. Shared source changes must be coordinated with their active owners.
- **Source baseline:** `88c192eff1425be4ff405105949c57d659dd5f68`.
- **Finding:** Several arbitrary hard caps were present on fields persisted in PostgreSQL `text` or Custom Page JSON: Journal body/Exhibition description 50,000, Custom Page text 20,000, Blog excerpt 1,000, page Meta Description 10,000, Storage rights usage terms 2,000. They could reject user-authored material without a matching domain/storage contract.
- **Change:** Remove each matching editor/domain gate. No migrations or content changes; preserve strict string/safe Rich Text, publication/audit semantics, server request and file limits. Retain justified `varchar`-backed titles/labels/URLs, slug syntax, short metadata labels and inherited copyright visible-text rule.
- **Verification:** Source-level full path/pairing inventory and checked remote commit only; PHP runtime, feature/browser acceptance, CI and deploy not executed.
- **Testing handoff:** Replace any old overlength rejection assertions for Journal description/body, Custom Page Text, Blog excerpt, page Meta Description and Storage usage terms with long-form positive save/reopen cases. Check HTML-heavy Rich Text, unchanged legacy, safe markup rejection, no-op/changed audit, Publication Working/Committed and rights XMP artifact writing (including long terms). The Testing worker owns all test-source updates.
