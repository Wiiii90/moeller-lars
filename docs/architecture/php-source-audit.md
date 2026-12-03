# PHP source inventory and import audit

This reference explains the extraction methods and records their historical results. It is not a current exhaustive inventory of the frozen application candidate. The [architecture index](README.md) leads to maintained explanations; the [complete maintenance cycle](../../.agents/skills/docs/SKILL.md#complete-maintenance-cycles-and-current-diagrams) requires current useful inventories and diagrams, not merely historical labels.

## Native extraction on 19 October 2026

**Source:** `docs@8c9bd0a0f0fca46b1aa5637049372726d6970c4c`, PHP 8.3.33, complete local worktree, without later Dev imports. The Inventory and Relations generators were executed with `--self-test`, `--write` and `--check`. The current [coverage and verification map](completion-criteria.md) describes the evidence requirements; the original detailed results remain in Git history.

| Native measurement | Result |
| --- | ---: |
| App PHP files / declared types | 249 / 249 |
| Classes / traits / enums / interfaces | 218 / 24 / 7 / 0 |
| Model files / migration files | 26 / 76 |
| Internal file import declarations (prefix `App\\`) | 896 |
| Static internal relationships / skipped files | 675 / 0 |

[php-symbols.json](generated/php-symbols.json) records declarations and file imports; [php-relationships.json](generated/php-relationships.json) records source positions of explicit structural relationships. [module-relationships.mmd](generated/module-relationships.mmd) aggregates those relationships. The 675 edges comprise **171 constructor_type, 48 eloquent_relation, 7 extends, 423 service_locator and 26 trait_use**. The 896 figure counts internal file imports from the native tokenizer, not runtime calls or the cross-module subset of the earlier independent audit.

This native extraction and the earlier regular-expression audit use different edge definitions. Neither proves framework discovery, dynamic call edges, database foreign keys or complete syntax coverage. No Laravel, database or browser execution was part of this extraction.

## Historical complete import audit

**Source:** `docs@ca162bcd5e5bbaf50bc6bdb9c6bc01640269d027`. The [machine-readable audit](generated/app-source-audit.json) and [historical module import graph](https://github.com/Wiiii90/moeller-lars/blob/9cae29e7bc01b17877781331568f28942163dd6c/docs/architecture/generated/app-module-imports.mmd) describe that revision.

| Source measurement | Recorded value |
| --- | ---: |
| Files under `app/**/*.php` | 248 |
| Named classes | 214 |
| Named traits | 27 |
| Named enums | 7 |
| Named interfaces | 0 |
| Internal `use App\\...` imports | 900 |
| Cross-module imports | 717 |
| Module groups | 20 |

The original worker recorded reading all 248 PHP files through authenticated repository access and comparing them with the complete recursive Git tree. Each declared type was unique; each of the 900 imported application symbols resolved to one declaration. The audit includes file, fully qualified type, declaration kind and line, imports, explicitly declared public methods and separate raw `::class` references.

The conservative independent scanner was not the native PHP tokenizer generator. Imports do not prove instantiation, service consumption, Laravel binding or method calls. The current [class import diagrams](class-import-diagrams.md) now derive from the native inventory; the historical 20-module diagrams remain in Git.

### Historical incremental source checks

| Checked source | Recorded change and evidence boundary |
| --- | --- |
| `dev@1ca4014cae997b0b4a40422944b90a0328524f53` (14 October) | Complete trees still contained 248 PHP paths; exactly two blobs differed from the audit. `JournalWorkspace.php` retained its type, 20 App imports and 39 public method names; `SecurityHeaders.php` retained its type, no internal imports and `handle()`. Thus the type/import graph still matched that revision. This was an incremental source comparison, not generator execution; stored line anchors, byte counts and raw references were not refreshed. |
| `dev@2cd299354e42f565144b4b13752f6ec8e3192fe1` (14 October) | Seven App PHP files changed. `JournalSettingsService` removed the AdminAuditService import; `SiteSectionEditorialService` and `CustomPageWorkspaceLifecycle` each added PublicContentSetting. Four other files retained their internal imports. The net +1 implied 901 internal / 718 cross-module imports, with unchanged named type/path counts for that checked change set. The earlier graph still described 900/717. |
| `docs@597559f93bc0f5031273291d6a0f12bf644a75e4` after integration of `dev@b6fa7a461331e73bb30ea4debaeb26bfeeffdbe9` | The Git tree contained 245 PHP paths. Three traits were removed: `CustomPageWorkspaceChildOrdering`, `CustomPageWorkspaceChildProjection`, `CustomPageWorkspaceListContactActions`. The workspace used seven direct internal traits rather than ten; its Concerns directory held 23 files rather than 26. The inferred 214 classes / 24 traits / 7 enums was not an independent full type inventory. Total imports were not recounted. |

The old 900/717 and intermediate 901/718 totals are not current. The later native extraction is an independent result at its own revision, not a new run of the earlier audit. Historical file contents and exact observations are recoverable from the [prior full audit](https://github.com/Wiiii90/moeller-lars/blob/40e08080db215265157a3af533a321bb7d642b9f/docs/architecture/php-source-audit.md).

### Historical cross-module imports

| Source module → imported module | Explicit declarations |
| --- | ---: |
| `Filament` → `Models` | 135 |
| `Filament` → `Domain/Content` | 78 |
| `Domain/Content` → `Models` | 53 |
| `Domain/Admin` → `Models` | 45 |
| `Filament` → `Domain/Admin` | 42 |
| `Domain/Media` → `Models` | 29 |
| `Filament` → `Domain/Artwork` | 29 |
| `Filament` → `Domain/Media` | 29 |
| `Http` → `Models` | 26 |
| `Domain/Artwork` → `Models` | 23 |
| `Http` → `Domain/Content` | 20 |
| `Domain/Migration` → `Models` | 15 |

These are declaration counts from the original audit, not service call frequencies. [Import boundary analysis](import-boundaries.md) separates the historical eight-module strongly connected component from actual Gallery/Undo publication calls. Re-evaluate candidate cycles and concrete call sites against the selected current source before asserting a defect.

## Current maintenance and reproduction

**Selected application source:** `dev@9cae29e7bc01b17877781331568f28942163dd6c`. Operator native extraction on 2 December 2026 reported 295 PHP files/types, 29 models, 162 migrations and 801 structural relationships with zero skipped files. The revised import generator's native write/check both reported 1,181 resolved imports and 21 module diagrams with no unresolved application imports. The 22 regenerated files were published at `dev@e3e7b8cc906d4b9b1ada8abc9bd6d85660595747`. The 3 December candidate `dev@f7c84251b5d0cbc9ce9333a45af4cdf04095469b` contains one additional forward migration (163 total). The four changed application files retain the same declared types, line anchors and file-level imports. The symbol inventory path/count delta was reconciled directly against the complete Git tree; this is not a new native generator run.

| Evidence | Maintained owner / method |
| --- | --- |
| Source symbols and structural edges | [Inventory](inventory.md), [inventory generator](../../scripts/generate-architecture-inventory.php), [relations generator](../../scripts/generate-architecture-relations.php) |
| Module/class imports | [Class import diagrams](class-import-diagrams.md); the existing generator now consumes the native symbol inventory and writes both current class and aggregate module diagrams |
| Explicit Eloquent methods | [Eloquent relationships](eloquent-relations.md), separate from physical SQL constraints |
| Concrete Admin/Publication calls | [Call sites](admin-publication-calls.md); update source anchors when behavior changes |
| Filament trait and action composition | [UI surfaces](ui-surfaces.md); dynamic registration requires separate evidence |
| Physical SQL relationships | [Schema evolution and physical ER qualification](schema-evolution.md#physical-schema-and-er-qualification); not inferable from a PHP type graph |

For an authorized isolated native documentation batch, use the existing inventory and relation generators against the exact selected application tree, review their output, then run their documented checks. Reconcile retained import-only artifacts with the same source or remove superseded duplicate artifacts after preserving unique evidence and checking inbound links. No current-source import graph may be certified by re-rendering an outdated input. The native tokenizer and structural relationship run above is actual operator evidence; current import aggregate contains 84 cross-module pairs and 983 imports (verified in the published graph). The installed catalog and affected Blog checks have since been reviewed in [schema evolution](schema-evolution.md#physical-schema-and-er-qualification); native diagram rendering remains unverified. Framework/vendor behavior, JSON references, Livewire events and PostgreSQL foreign keys require their respective verification methods.
