# Class import diagrams by module

The detailed Mermaid diagrams derive from the [native PHP symbol inventory](generated/php-symbols.json), not the historical October import audit. The complete application tree at `dev@9cae29e7bc01b17877781331568f28942163dd6c` contains 295 PHP files in 21 module groups. The operator's native inventory check at that source confirmed 295 declared types. The native revised generator `--write` and `--check` both reported **1,181 resolved imports, 21 module diagrams and zero unresolved App imports**; the aggregate contains 84 cross-module pairs and 983 cross-module imports. Published generated outputs: `dev@e3e7b8cc906d4b9b1ada8abc9bd6d85660595747`.

**Edge semantics:** An arrow `A -->|import| B` represents an explicit namespace-scope type import from A to a declared application type B. Grouped imports and aliases resolve to their declared targets; function and constant imports are excluded. Unresolved application imports are reported separately rather than turned into fabricated type edges. An arrow does not prove a runtime call, instantiated object or container binding. The [aggregate module graph](generated/app-module-imports.mmd) summarizes the same resolved declarations.

## Module views

| Module | PHP files at the checked source | Diagram |
| --- | ---: | --- |
| `Console` | 1 | [Mermaid](generated/class-imports/console.mmd) |
| `Database` | 1 | [Mermaid](generated/class-imports/database.mmd) |
| `Domain/Admin` | 26 | [Mermaid](generated/class-imports/domain-admin.mmd) |
| `Domain/Analytics` | 8 | [Mermaid](generated/class-imports/domain-analytics.mmd) |
| `Domain/Artwork` | 15 | [Mermaid](generated/class-imports/domain-artwork.mmd) |
| `Domain/Contact` | 2 | [Mermaid](generated/class-imports/domain-contact.mmd) |
| `Domain/Content` | 59 | [Mermaid](generated/class-imports/domain-content.mmd) |
| `Domain/Media` | 18 | [Mermaid](generated/class-imports/domain-media.mmd) |
| `Domain/Migration` | 3 | [Mermaid](generated/class-imports/domain-migration.mmd) |
| `Domain/Publication` | 8 | [Mermaid](generated/class-imports/domain-publication.mmd) |
| `Domain/Storage` | 2 | [Mermaid](generated/class-imports/domain-storage.mmd) |
| `Filament` | 90 | [Mermaid](generated/class-imports/filament.mmd) |
| `Http` | 19 | [Mermaid](generated/class-imports/http.mmd) |
| `Jobs` | 3 | [Mermaid](generated/class-imports/jobs.mmd) |
| `Livewire` | 3 | [Mermaid](generated/class-imports/livewire.mmd) |
| `Mail` | 1 | [Mermaid](generated/class-imports/mail.mmd) |
| `Models` | 29 | [Mermaid](generated/class-imports/models.mmd) |
| `Notifications` | 1 | [Mermaid](generated/class-imports/notifications.mmd) |
| `Providers` | 2 | [Mermaid](generated/class-imports/providers.mmd) |
| `Routing` | 1 | [Mermaid](generated/class-imports/routing.mmd) |
| `Support` | 3 | [Mermaid](generated/class-imports/support.mmd) |

## Reproducibility

Use the existing inventory generator first and then the import diagram generator. Both run without Laravel, a database or network.

```sh
php scripts/generate-architecture-inventory.php --check
php scripts/generate-architecture-import-diagrams.php --write
php scripts/generate-architecture-import-diagrams.php --check
```

The check compares each current module diagram and aggregate against the same inventory and rejects unexpected extra module files. Regenerate the inventory itself when stale. The native run and actual Mermaid rendering are distinct checks.

The original 248-file/900-import audit remains historical: [source audit](php-source-audit.md), [historical machine-readable input](generated/app-source-audit.json) and the [pinned October diagrams](https://github.com/Wiiii90/moeller-lars/tree/9cae29e7bc01b17877781331568f28942163dd6c/docs/architecture/generated/class-imports). The [import boundary analysis](import-boundaries.md) explains why strongly connected source-import components do not establish runtime dependency cycles.
