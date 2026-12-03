# Architecture coverage and verification map

This is the **short entry for architectural completeness and evidence**, not a second feature specification or an unbounded task backlog. Application design is owned by [system architecture](../ARCHITECTURE.md); accepted behavior by [product documentation index](../README.md); focused traces and generated references by the [architecture index](README.md).

**Evidence boundary:** This is a current **navigation and verification** guide, not an old-run inventory. Source-versioned audit drafts and detailed test inventories were removed from the working tree; their original content remains recoverable in Git history (e.g. prior documentation commit `2404b774`). An old reported defect or test cannot be assumed current or executed.

## Current integrated evidence and remaining gates

**Application baseline:** `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46` (2 December 2026), subsequent compatible dependency-lock-only correction `dev@12db94d9b706ec6f37a7e7df958a4a9b2b36441c`. The [R08 bounded reconciliation order](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7346785711) supersedes the earlier application baseline `430bcd97`. This is an unqualified integration candidate, not a new successful run. The [owner-authorized integration record](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7333527351) identifies accepted Testing `ed34649e2b7587382b6aecba1d8f61f917d2354c`, final positive WebKit run `46797333202` / artifact `15563894416`, and the separately verified executable-path transfer. The earlier failed clean migration belongs to the superseded candidate; the historical backfill is repaired in source. Neither the accepted targeted runs nor the transfer establishes a freshly executed integrated Dev qualification.

| Deliverable | Evidence and remaining boundary |
| --- | --- |
| System context, container, web component and deployment views | [Architecture](../ARCHITECTURE.md) and [runtime](application-runtime-boundaries.md) explain the integrated application contract; actual platform topology and deployment are separate. |
| Domain UML, lifecycles, behavioral and interface contracts | Existing focused owners and source-linked test assertions reconciled; exact execution claims stay with the Testing evidence. |
| Logical data model, source-derived dictionary and Eloquent/recovery graphs | [Data Model](../DATA-MODEL.md), [Schema Evolution](schema-evolution.md), [Eloquent](eloquent-relations.md) and [Working operations](publication-working-operations.md); do not infer installed constraints from declarations. |
| Physical catalog and ER | Actual paired [source-pinned catalog evidence](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7365359213) from the passing 3 December Schema stage confirms 65 tables, one view and 49 foreign keys. The relationship/cardinality projection remains unchanged; the four Blog state checks now permit optional body. Actual artist-state backup/recovery and diagram rendering remain separate. |
| Structural source inventories and native verification | Operator native preflight regenerated and checked current symbol, relationship and UI outputs (five files); existing ORM, call graph, lifecycle and recovery checks passed. Route manifest and historical import input corrected in source; both corrected checks passed and 22 regenerated files were published at e3e7b8cc. The final native link check covered 76 Markdown files, 1,560 local links and 216 heading references with zero errors. The later migration inventory delta was reconciled from the exact tree; physical catalog evidence is reviewed separately; native rendering remains unverified. |
| Release and final qualification | The obsolete Vite gate, marker, boot/configuration and Pulse grouping source defects are corrected. The [release contract](../operations/release.md) distinguishes permanent verification, isolated image smoke and the [full campaign](../operations/testing.md#consolidated-exact-candidate-campaign). The reported compatible npm lock audit is clean; Composer still has 25 advisory records across eight production packages, pending three strict vendor patch dispositions and trusted compatible resolution/re-audit. No new CI, runtime or deployment acceptance. |

The source-based documentation may be selectively integrated after path and reference review, while explicitly retaining the evidence gaps above. Do not mark the entire maintenance cycle, final release or recovery complete merely because reviewed permanent prose was transferred.

## Why source counts are insufficient

Architecture completeness is about explaining what crosses a boundary and what protects it: entrypoints, authoritative state, publication/preview visibility, persistence, errors/no-ops, permissions, locks, recovery and consumer behavior. File counts, class-import diagrams, ORM relationship extraction and existing assertions are **different evidence types**. They do not establish real execution, PostgreSQL foreign keys, UI behavior or user acceptance. The original extraction grouped nine explanatory diagrams and 34 source-reference artifacts; they remain pinned to their generator source, not refreshed test evidence.

## Architecture boundary and evidence map

The table tells an agent **where to begin and what evidence is insufficient**. It is not a claim that each historical defect remains reproducible today.

| Architecture boundary | Primary explanatory owner | Verification beyond static source |
| --- | --- | --- |
| Runtime layers, HTTP/Filament entrypoints, authentication | [System runtime](application-runtime-boundaries.md), [HTTP/route trace](runtime-entrypoints.md), [authentication](../admin/authentication.md) | Effective routes, middleware, access denial and Preview/Public differences in an isolated application |
| Admin workspace, controls, dialogs, notifications | [Admin UI](../admin/ui.md), [controls](../admin/controls.md), [dialogs](../admin/dialogs.md), [notifications](../admin/notifications.md) | Native changes, no-op/validation, durable audit and Notification count; actual responsive/browser acceptance |
| Home, Custom Page, Layout areas and Rich Text | [Structured components](structured-components.md), [editorial mutations](editorial-mutation-paths.md), [Rich Text](../content/rich-text.md) | Component/area ID integrity, editing under reorder, media reference symmetry and published rendering |
| Journal, Blog, Exhibitions and Map | [Journal lifecycle](journal-content-lifecycle.md), [Exhibition Map](exhibition-map.md), [Exhibition editorial](../content/exhibitions.md) | Active/inactive template publication, dates, media/Map and real editor/display behavior |
| Gallery/Artwork, ordering, eligibility and Viewer | [Artwork publication](artwork-gallery-publication.md), [readiness comparisons](import-boundaries.md), [Public behavior](../public/site.md) | One consistent readiness decision across operations, valid primary media, viewer keyboard/navigation and concurrent change cases |
| Working, LIVE, Activity, Undo, Commit, Restore, Revert | [Publication](publication.md), [recovery/lock operations](publication-working-operations.md), [Activity](activity-undo-lifecycle.md) | Two-session ordering, confirmed-target rechecks, true no-op, rollback and history/media retention |
| Storage, media identity, usages and cleanup | [Media contract](../media.md), [reference/cleanup trace](media-reference-and-cleanup.md) | All reader/writer reference types, byte/variant integrity, retry, queue and historical protection |
| Public SPA, routing, CSP, SEO, privacy and analytics | [Public contract](../public/site.md), [SPA](public-spa-lifecycle.md), [security/privacy](public-security-privacy-boundaries.md) | GET/HEAD/Preview boundaries, actual CSP/network/browser enforcement, consent status and delivery/ingress behavior |
| PostgreSQL schema, Legacy migration and cutover | [Data model](../DATA-MODEL.md), [schema evolution](schema-evolution.md), [migration invariants](../migration/invariants.md) | Disposable migrated database, actual catalog constraints, version-specific restore and cutover rehearsal |
| Build, deployment interface and recovery | [Application runtime](application-runtime-boundaries.md), [Release contract](../operations/release.md), [server baseline](../operations/server-boundary.md) | Built image/runtime behavior and separately authorized infrastructure, backup/restore and release checks |

For an old source-based negative case, inspect the named canonical owner and **recheck the current implementation**; original October audit drafts are in Git history, not live task documents. Do not open a fresh repair task from a historical row alone.

## Test coverage: one dev suite, authored assertions

The [Testing contract](../operations/testing.md) owns the actual discovery, execution and database isolation requirements. An authored or source-reviewed assertion does not prove that the test ran or that a later build still passes. User-facing browser acceptance and release qualification are independent evidence. Historical test-inventory snapshots are in Git history, not today's test report.

A new verification entry must give the checked commit, command/environment where applicable, targeted behavior, outcome and gaps. Never transplant old test totals or branch state into this table.

## Bounded gap check: source versus runtime evidence

For a concrete task, record only:
1. **Requirement/owner:** precisely what observable or persistent invariant matters and where it is defined.
2. **Source evidence:** exact inspected revision and real entrypoint/consumer, including failure and no-op.
3. **Missing evidence:** the smallest still-required isolated test, browser interaction, database query, concurrency case or external runtime check.
4. **Disposition:** accepted, still reproducible, superseded, or unverified. A suspected issue is never silently promoted to an implementation order.

Older gap matrices are preserved in Git history, **not** retained as a permanent bug tracker. Actual unfinished implementation lives in its responsible current task/issue owner.

## Canonical ownership and generated evidence

Keep exactly one normative owner for each durable concern. The [project documentation index](../README.md) is the authority map; architecture traces explain **how** multiple owners compose without redefining their contracts.

The original source review classified nine explanatory A diagrams and 34 source-inventory B artifacts; these counts apply only to their historical generator baseline. The [architecture index](README.md#generated-and-historical-material) is the reader entry. The operator's current source preflight and targeted catalog/generator corrections are recorded in the maintained inventory, route and UI references. The native import outputs were integrated at e3e7b8cc; the explicitly historical audit does not replace them. For each completed cycle, account for every maintained diagram and reference: verify current semantics and source identity, update/regenerate useful outputs, remove obsolete duplicates and correct inbound links. Preserve needed historical evidence with exact Git provenance, not as a substitute for current architecture. The [Docs maintenance method](../../.agents/skills/docs/SKILL.md#complete-maintenance-cycles-and-current-diagrams) owns the cycle and separate execution gates.

## Criteria for completing architectural explanations

An architecture explanation is ready when its maintained diagrams match the selected source baseline and a reader can:
- identify real upstream caller, canonical service/state and downstream consumers without guessing from a class name;
- follow persisted Working/Committed/history state, No-op, validation, publication, failure and recovery paths;
- distinguish public, editor Preview and authenticated Admin trust and media boundaries;
- identify the relevant schema/migration, safe verification method and release/host owner;
- tell **source inspected** apart from **test executed**, **browser verified**, **user accepted** and **deployed**.

Do not extend diagrams or invent a new owner for an unresolved product defect. Accepted requirements live in their single normative contracts; prior audit criteria remain in Git history.

## Previously identified gaps require current verification

The October source review identified specific possible mismatch classes (e.g., stale editor identity, media-reference coverage, publication lock timing and viewer/media readiness). Their original source notes must be re-evaluated against the current implementation before being called bugs. An explanatory diagram cannot itself close them.
