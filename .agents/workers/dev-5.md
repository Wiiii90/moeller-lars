# Dev Worker 5 — Code hygiene

- Lease: 44
- Branch: `dev`
- Assignment: find and remove all demonstrably dead application code, obsolete implementation paths and orphaned production files in bounded slices across the repository. No behavior changes or replacement scaffolding.
- Initial source baseline: `36ac9a392f2f1e583e35e26ca74fb2bf2f1bb886`.
- Preserve real persisted schema, snapshots, historical publication and media compatibility; coordinate overlapping active feature ownership. Tests and durable docs remain owned by their respective workers.
- Verification: tracked-tree inventory (1,110 files at registration); initial bounded scan of JavaScript modules, stylesheet entry imports, domain services and selected Admin workspaces/traits. First source slice removes 75 unused namespace imports from 8 files; no runtime behavior or persistent compatibility changed. Source-only lexical verification; runtime not available.
- Second slice: removed unused private Custom Page parent-options query after checking the workspace, all composing traits and its Blade views; deleted four orphaned Custom Page toolbar/dialog style blocks after checking the dynamic layout classes and shared dialog/Settings owners. Also removed remaining confirmed unused imports in the checked workspace files. 44 source lines deleted; no new implementation. Browser/runtime and test execution not available.
- Removed two unreferenced Custom Page action aliases and the retired whole-list sorting endpoint plus its exclusive domain implementation (67 lines). Current table and layout canvas use native sorting methods and existing movement operations. Checked all Custom Page workspace traits and views, settings resource, ordering/audit owners, routes, relevant runtime modules and scoped tests. Testing follow-up: `tests/Feature/Admin/Pages/CustomPageOrderingTest.php` still calls `reorderComponents` four times; migrate those cases to the actual native sorting/movement contracts, including filtering, pagination and invalid locators. Do not retain retired production endpoints solely to satisfy those tests. The Dev worker does not edit Testing-owned tests.
- Removed the retired Pages inline creation workflow (six Livewire state properties, three public handlers, six exclusive private helpers), the unused independent placement dialog, and their obsolete imports in `SitePages.php` (196 deleted source lines). The active New Stage and Add Page dialog both continue to call the existing `createPageFromDialog` owner; the current Edit Page action and selection Settings remain intact. Checked all composing traits, Blade entrypoints and Pages Feature/browser tests for old names; no additional test references found in that slice.

## Next

Inventory current tracked source and references on dev; remove verified dead paths in checked commits, report unresolved dynamic references and runtime checks separately. No CI or deployment authorized.
