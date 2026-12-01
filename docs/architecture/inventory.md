# Application source inventory

This reference identifies the source inventory methods and the engineering boundaries they support. It is not a second application specification. Use [system architecture](../ARCHITECTURE.md), [Data Model](../DATA-MODEL.md) and the [architecture index](README.md) for the maintained design.

**Selected application source:** `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283` (owner-declared freeze, 1 December 2026). The current native exhaustive symbol/relationship inventory and derived diagrams still require the authorized complete maintenance batch. Do not equate older path counts with current code coverage.

## 1. Domain modules and authoritative owners

The original source inventory identified nine domain namespaces. The following navigation map describes their responsibilities, not independent processes, bounded contexts with separate databases or an exhaustive class list.

| Namespace | Responsibility and current explanatory owner |
| --- | --- |
| `Domain/Admin` | Audit, Undo receipts, Activity grouping and Notifications — [Activity and Undo](activity-undo-lifecycle.md), [Notifications](../admin/notifications.md) |
| `Domain/Analytics` | Matomo reporting and operational metrics boundary — [system runtime](application-runtime-boundaries.md) |
| `Domain/Artwork` | Gallery collection, Artwork lifecycle, media readiness and publication — [Artwork and Gallery](artwork-gallery-publication.md) |
| `Domain/Contact` | Contact submission, persistence and delivery — [runtime entrypoints](runtime-entrypoints.md) |
| `Domain/Content` | Native SiteSection types/templates, Journal editorial state, Home identity, structured components and navigation — [structured components](structured-components.md), [Journal lifecycle](journal-content-lifecycle.md) |
| `Domain/Media` | Canonical originals, variants, rights, usages, eligibility and deletion — [Media reference and cleanup](media-reference-and-cleanup.md) |
| `Domain/Migration` | Legacy import and reconciliation — [migration invariants](../migration/invariants.md); not the current runtime model |
| `Domain/Publication` | Working/LIVE comparison, Commit, checkpoints, restoration and retention — [Publication](publication.md) |
| `Domain/Storage` | Capacity, reclamation and storage accounting — [Media](../media.md), [Admin performance](../admin/performance.md) |

Filament, HTTP controllers and middleware, and Livewire are entrypoints/adapters; they do not define additional authoritative editorial stores. Source import or service-locator edges alone do not prove runtime interaction. The [import analysis](import-boundaries.md) owns the distinction.

## 2. Models, persistent relationships and SQL

The [Data Model](../DATA-MODEL.md) now distinguishes the four native Page/node types, Gallery and Journal templates, protected Home identity, component-owned Pages, independent media usages and publication/history state. The [Eloquent relationship catalog](eloquent-relations.md) describes selected declarations and their limitations. Neither the old 26-model inventory nor a Model class name establishes current physical table presence.

`PublicationSnapshot::TABLES` defines the **16 current** tracked application tables at the selected source. [Schema evolution](schema-evolution.md#current-16-table-workinglive-set) owns their exact membership and restore order. The original 15-member set, including the retired `home_presentation_settings`, is historical; it must not be used as the current comparison or SQL inventory. `CvEntry` is a retained compatibility class, not an active `cv_entries` table. `history_payloads`, `publication_version_row_manifests` and the `publication_version_rows` View demonstrate why physical persistence cannot be inferred from Model declarations alone.

The [physical schema and ER qualification](schema-evolution.md#physical-schema-and-er-qualification) owns the actual installed columns, foreign keys, cardinalities, indexes, constraints and Working/LIVE parity. A source scan cannot establish those facts. The frozen candidate's reported clean migration failure must be resolved and an authorized isolated complete catalog captured before physical qualification.

## 3. HTTP and browser entrypoints

Current route definitions belong to [routes/web.php](../../routes/web.php); their trust boundaries and controller entrypoints are described in [runtime entrypoints](runtime-entrypoints.md). The old route list in this inventory was not a registered `route:list` result and has been superseded. The frozen source additionally includes the native Home Journal path, TDM reservation, protected Stage Preview, resumable Admin media uploads and revision-aware media routes. Do not maintain a second route table here.

The following **source-level composition** is checked against [resources/js/app.js](../../resources/js/app.js) at the frozen source, not a measured browser asset or call graph.

```mermaid
flowchart TD
    E["Public app.js"] --> D["DOMContentLoaded / existing document"]
    E --> L["Livewire navigation lifecycle"]
    D --> I["Initialize current #content"]
    L -->|navigated| I
    L -->|navigating| X["Dispose page-local resources"]
    L -->|onSwap| M["Apply public layout from metadata"]
    I --> V["Viewer, Gallery loading, Hero and playback"]
    I --> J["Journal presentation"]
    I --> H["Header, navigation and Gallery batches"]
    I --> A["Matomo tracking"]
    I --> R["Reveal linked legal section"]
    E --> S["One-time SPA link delegation"]
    E -->|hashchange| R
```

The current content identity guard prevents reinitializing the same content node; page disposers run before new initialization and during Livewire navigation. `revealLinkedLegalSection()` is also called on hash changes. The Public module does not own every Admin script or the dynamic framework asset graph. [Public SPA lifecycle](public-spa-lifecycle.md) owns detailed initialization, disposal and trust/visibility semantics; this inventory points to that owner rather than attempting to define new behavior.

## 4. Historical baseline and reproducibility

**Original source inventory:** `82879135c0ab18dd88b07663c1e214a4ade0e45b`, a complete non-truncated Git tree: **763 tracked files, 26 Model paths and 73 migration files**. No application, database, test suite or CI execution formed part of that snapshot. Its exact original 26 model names, 15 tracked table names, source-era HTTP routes, 12 JavaScript paths, initial call chains and four documented mismatches are preserved in the [original inventory text before this normalization](https://github.com/Wiiii90/moeller-lars/blob/40e08080db215265157a3af533a321bb7d642b9f/docs/architecture/inventory.md). Those include retired Home routing, legacy CV persistence, reference-aware media deletion and Notification fan-out. Treat historical interpretations as source-era observations, not current product requirements.

The later native extraction at `docs@8c9bd0a0f0fca46b1aa5637049372726d6970c4c` recorded 249 types, 896 internal imports and 675 structural edges. Exact counts, extraction differences and historical deltas belong to [PHP source audit](php-source-audit.md); the old independent 248/900 import audit is not interchangeable with that extraction.

| Reference | Scope and reproduction |
| --- | --- |
| [PHP symbols](generated/php-symbols.json) | [Inventory generator](../../scripts/generate-architecture-inventory.php): PHP tokenizer, declared types, fully qualified names, source anchors, imports and migration paths |
| [PHP relationships](generated/php-relationships.json), [module relationships](generated/module-relationships.mmd) | [Relations generator](../../scripts/generate-architecture-relations.php): explicit inheritance/interface/trait, constructor, Eloquent and service-locator references; not runtime call frequency |
| [Class import diagrams](class-import-diagrams.md) | Import-only source inventory, derived from the separately recorded input |
| [Lifecycles](lifecycles.md), [lifecycle input](lifecycles.json) | [Lifecycle generator](../../scripts/generate-architecture-lifecycles.php): curated states and source-anchored transitions, including distinct persisted and time-dependent predicates |
| [Publication call sites](admin-publication-calls.md), [call-site input](admin-publication-calls.json), [call-site diagram](generated/admin-publication-calls.mmd) | Selected explicit methods and anchors, not an exhaustive runtime call graph |

The initial lifecycle artifact recorded five models and 35 transitions; the original call-site review recorded 21 direct calls. Both figures are historical evidence rather than current completeness counts.

## 5. Completion boundary

The source inventory must be updated as part of the [complete maintenance cycle](../../.agents/skills/docs/SKILL.md#complete-maintenance-cycles-and-current-diagrams). Use the existing generators and check modes in an authorized coherent isolated checkout of the exact selected source. Review their actual coverage, source identity and all retained outputs; update or remove obsolete duplicates and reconcile their consumers. Preserve needed historical evidence through Git rather than a second current inventory. The current [coverage and verification map](completion-criteria.md) owns the completion criteria.

A named class, import, route declaration, SQL migration or authored test is not a verified runtime behavior. The generator and physical database gates remain separate. This Docs pass did not run native generators, tests, database operations or CI.
