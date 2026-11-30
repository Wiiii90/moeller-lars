# Dev Worker 5 — Code hygiene

- Lease: 44
- Branch: `dev`
- Assignment: find and remove all demonstrably dead application code, obsolete implementation paths and orphaned production files in bounded slices across the repository. No behavior changes or replacement scaffolding.
- Initial source baseline: `36ac9a392f2f1e583e35e26ca74fb2bf2f1bb886`.
- Preserve real persisted schema, snapshots, historical publication and media compatibility; coordinate overlapping active feature ownership. Tests and durable docs remain owned by their respective workers.
- Verification: registration only; no source cleanup yet.

## Next

Inventory current tracked source and references on dev; remove verified dead paths in checked commits, report unresolved dynamic references and runtime checks separately. No CI or deployment authorized.
