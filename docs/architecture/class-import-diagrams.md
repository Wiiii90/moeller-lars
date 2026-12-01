# Class import diagrams by module

The **20** [detailed Mermaid diagrams](generated/class-imports) cover all **248** classes, traits and enums declared under `app/` in the historical input, together with **900** internally resolved PHP import declarations. Each module view shows its own types and the types imported from other modules through `use App\...`.

**Edge semantics:** An arrow `A -->|import| B` means only that PHP source file A **declares** an import of B. It does not prove that A instantiates B, invokes a method, resolves a container binding or loads the class file at runtime. The [aggregate module graph](generated/app-module-imports.mmd) summarizes the same edges; [call sites](admin-publication-calls.md) and [UI traits](ui-surfaces.md) have separate, stronger evidence.

**Historical evidence boundary:** The 20 diagrams still represent `app-source-audit.json@ca162bcd5e5bbaf50bc6bdb9c6bc01640269d027` (248 types, 900 imports / 717 cross-module). Previously reviewed import deltas are recorded as historical intermediate states in the [PHP audit](php-source-audit.md). Native extraction at `docs@8c9bd0a0` counted 249 types and 896 internal imports; it did not replace the historical input or its diagrams. There is no verified current aggregate of 901/718. These artifacts are not an inventory of the frozen December candidate.

## Module views

| Module | Own types | App imports | Diagram |
| --- | ---: | ---: | --- |
| `Database` | 1 | 2 | [Mermaid](generated/class-imports/database.mmd) |
| `Domain/Admin` | 21 | 55 | [Mermaid](generated/class-imports/domain-admin.mmd) |
| `Domain/Analytics` | 8 | 8 | [Mermaid](generated/class-imports/domain-analytics.mmd) |
| `Domain/Artwork` | 10 | 42 | [Mermaid](generated/class-imports/domain-artwork.mmd) |
| `Domain/Contact` | 1 | 1 | [Mermaid](generated/class-imports/domain-contact.mmd) |
| `Domain/Content` | 40 | 81 | [Mermaid](generated/class-imports/domain-content.mmd) |
| `Domain/Media` | 10 | 48 | [Mermaid](generated/class-imports/domain-media.mmd) |
| `Domain/Migration` | 7 | 22 | [Mermaid](generated/class-imports/domain-migration.mmd) |
| `Domain/Publication` | 7 | 11 | [Mermaid](generated/class-imports/domain-publication.mmd) |
| `Domain/Storage` | 2 | 7 | [Mermaid](generated/class-imports/domain-storage.mmd) |
| `Filament` | 88 | 515 | [Mermaid](generated/class-imports/filament.mmd) |
| `Http` | 16 | 63 | [Mermaid](generated/class-imports/http.mmd) |
| `Jobs` | 1 | 1 | [Mermaid](generated/class-imports/jobs.mmd) |
| `Livewire` | 2 | 7 | [Mermaid](generated/class-imports/livewire.mmd) |
| `Mail` | 1 | 0 | [Mermaid](generated/class-imports/mail.mmd) |
| `Models` | 26 | 11 | [Mermaid](generated/class-imports/models.mmd) |
| `Notifications` | 1 | 0 | [Mermaid](generated/class-imports/notifications.mmd) |
| `Providers` | 2 | 24 | [Mermaid](generated/class-imports/providers.mmd) |
| `Routing` | 1 | 2 | [Mermaid](generated/class-imports/routing.mmd) |
| `Support` | 3 | 0 | [Mermaid](generated/class-imports/support.mmd) |

## Reproducibility

The manual local script [`scripts/generate-architecture-import-diagrams.php`](../../scripts/generate-architecture-import-diagrams.php) reads the versioned [`app-source-audit.json`](generated/app-source-audit.json). It derives exactly 20 modules from the source paths in that input, deterministically generates each module's own classes and referenced import targets, and also detects unexpected extra diagrams in `--check` mode.

```sh
php scripts/generate-architecture-import-diagrams.php --write
php scripts/generate-architecture-import-diagrams.php --check
```

**Recorded verification on 19 October 2026:** Native `--check` in the complete `docs@8c9bd0a0` worktree passed with PHP 8.3.33: 248 historical source files, 900 import edges and exactly 20 diagrams, with no output changes. The [20 module views above](#module-views) link every file as a historical import reference. The recorded decision was to retain the versioned reference inventory. The historical aggregate graph was also checked read-only against the same JSON (20 modules, 71 cross-module pairs, 717 references). This verifies reproducibility of the pinned input only, not current Laravel calls. No generator or native checker was run during the December freeze review.

The [import boundary analysis](import-boundaries.md) also demonstrates that even a strongly connected module import component is not proof of a runtime dependency cycle.
