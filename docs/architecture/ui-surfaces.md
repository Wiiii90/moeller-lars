# Filament and Livewire composition: source-pinned inventory and current boundaries

This technical reference combines the current generated UI inventory with source-checked orchestration; historical observations are explicitly labeled. Use [Admin UI](../admin/ui.md), [Admin Dialogs](../admin/dialogs.md), [Admin Tables](../admin/tables.md), [Structured Components](structured-components.md) and [Publication](publication.md) as the current normative owners; a source-composition graph does not establish a runtime route or permission model.

**Historical extraction:** `docs@8c9bd0a0f0fca46b1aa5637049372726d6970c4c`, run 19 October 2026 using PHP 8.3.33: **9 Filament Pages, 23 Concerns, 2 Livewire components**, 34 units in all. `--write` and `--check` at that checkout found 23 internal trait edges and 73 literal Actions. These numbers are historical. The operator's native `--write`/`--check` at `dev@9cae29e7bc01b17877781331568f28942163dd6c` on 2 December 2026 confirmed **9 Filament Pages, 23 Concerns, 3 Livewire components, 23 trait uses and 68 literal Actions**. The refreshed [UI inventory](generated/ui-surfaces.json) and [composition graph](generated/ui-composition.mmd) were published at `dev@e3e7b8cc906d4b9b1ada8abc9bd6d85660595747`. No browser or database execution is implied.

## Historical Page declarations and routes

The table records **the former classes and their literal `$slug` declarations**, not a list of present editor entrypoints or complete URLs.

| Historical Page | Former class slug | Interpretation at the pinned revision |
| --- | --- | --- |
| Dashboard | `''` | Feed, selection, notifications |
| General | `general` | Appearance, account-facing General settings, social links |
| SitePages | `pages` | Navigation and Page hierarchy |
| HomePresentation | `pages/home` | **Retired standalone Home editor**, absent from current `dev` |
| GalleryWorkspace | `pages/gallery/{gallery}` | Gallery and Artwork editor |
| CustomPageWorkspace | `pages/custom/{section}` | Structured Custom Pages |
| JournalWorkspace | `pages/journal/{section}` | Blog and Exhibition journals |
| Activity | no explicit literal slug | Publication history, Undo and recovery |
| Analytics | no explicit literal slug | Reporting and filters |

The Admin panel's own route prefix is provided by its panel provider. Literal slug fields are not an exhaustive route inventory, and dynamic framework route generation requires its own safe, separately authorized runtime check. **Current Home** is the fixed protected root [`SiteSection`](../../app/Models/SiteSection.php) at `/` and uses the native Page editor matching its current template; the removed standalone Home entry must not be re-created from this inventory.

## Historical composition graph

```mermaid
flowchart TD
    Pages["Filament Admin Pages, October 2026"] --> Gallery["GalleryWorkspace"]
    Pages --> Custom["CustomPageWorkspace"]
    Pages --> Site["SitePages"]
    Pages --> Home["HomePresentation — retired"]
    Gallery --> G["Historical GalleryWorkspace concerns"]
    Custom --> C["Historical CustomPageWorkspace concerns"]
    Site --> S["Historical ManagesSitePageDialogs"]
    Home --> H["Historical HomePresentationChildren — retired"]
    Site -. "Delegated traits" .-> Other["Earlier ManagesSitePage concerns"]
    Livewire["Separate Livewire controls"] --> Publication["PublicationStateControl"]
    Livewire --> Storage["SiteStorageReclaimControl"]
```

The historical extractor found **19 direct Page-to-Concern edges and 4 Concern-to-Concern edges**. A trait-use edge represents PHP composition, not a runtime callback, public route or permission boundary. Earlier deleted `CustomPageWorkspaceChildOrdering`, `CustomPageWorkspaceChildProjection` and `CustomPageWorkspaceListContactActions` are historical refactor evidence; likewise later Image-child-specific owners are not today's component model. The current [`CustomPageWorkspace`](../../app/Filament/Pages/CustomPageWorkspace.php) composes the active forms, lifecycle, projection, selected Stage and component action concerns around **one Layout-based ordered document**.

## Current Livewire ownership

- [`PublicationStateControl`](../../app/Livewire/Admin/PublicationStateControl.php) owns the explicit user-triggered Commit UI. [Admin Activity and Publication](../admin/activity-publication.md) owns the response pending-header and Sidebar/Activity synchronization, not the generated Action count.
- [`SiteStorageReclaimControl`](../../app/Livewire/Admin/SiteStorageReclaimControl.php) owns the Storage reclaim action. Its Filament Action name is not an independent HTTP route.

## Extractor contract and regeneration boundary

The manual, repository-owned [generator](../../scripts/generate-architecture-ui-surfaces.php) produces [`generated/ui-surfaces.json`](generated/ui-surfaces.json) (declared classes, direct trait-use, literal Actions and source lines) and the [Mermaid composition graph](generated/ui-composition.mmd). The pinned extraction is **syntactic**: computed Action names, inherited framework methods, dynamic closures, UI events and actual handler lifecycles are not fully represented.

```sh
php scripts/generate-architecture-ui-surfaces.php --write
php scripts/generate-architecture-ui-surfaces.php --check
```

The operator executed both commands successfully against the 2 December source above. The previous 34-unit catalog is historical; the generated outputs were transferred and will be rechecked in the full qualification. The actual registered routes, interaction and diagram rendering remain separate gates.

## Pages Edit: title, navigation label and true no-op

**Current source cross-check, `dev@50998968a1aeca3eeea8bdff64c4b33d91028960` (1 December 2026), source only:** [`SitePages::sectionLabel()`](../../app/Filament/Pages/SitePages.php) still prefers a nonempty `navigation_label` for **table/sidebar presentation**. That is intentionally **not** the editor's title source. [`ManagesSitePageEditDialog::editPageAction()->fillForm()`](../../app/Filament/Pages/Concerns/ManagesSitePageEditDialog.php) now puts the actual saved `SiteSection.title` into editable `data.name`. The current save path locks and reloads the persisted record, compares the full persisted `pageDialogOriginals` snapshot, and passes `data.name` to the canonical `updateDialogIdentity()`. It does not silently turn the *display label* into the page title.

For non-Gallery Pages (including the protected Home), `updateDialogIdentity()` reads the existing `navigation_label` independently. If it is nonempty and differs from the old page title, the exact custom label is passed as `SiteSectionIdentityService::update($section, $name, $slug, $customLabel)`. A label that previously followed the old title is allowed to follow a **genuine** title rename. The central Identity service remains the single persistence owner for the title, navigation label and slug. The Page Heading fields are a **different axis**: they govern optional public content headings and use their existing `SiteSectionEditorialService::updatePageHeading()` field callback, not a second title store.

The Gallery-specific branch uses the existing `GalleryEditorialService::update($gallery, ['name' => $name])` and canonical slug owner. That service synchronizes the Site Section title and only updates `navigation_label` when it is absent or still equals the previous Gallery name; a separately authored label stays independent. The protected Home uses the **same current `editPage`** with the fixed `/` route, first root position and no Group Node conversion; its navigation visibility and optional public-site gate are separate controls, not the retired `HomeSettingsDialog` or `editHomeAction`.

**Older source defect, not today's implementation:** The 2026-10-31-era source review of this document found that a previous `fillForm()` reused `sectionLabel()` as `data.name`, while the subsequent save did not preserve the independently authored navigation label. Thus an unchanged Pages Edit could overwrite a Journal title or a Gallery name and fabricate a mutation/notification. This was an appropriate **source-only** negative finding at the pinned old revision but is **not** a presently open defect in the current implementation. Do not copy the former failure text or old Home actions into a current architecture rule.

| Source-checked current invariant | Independent acceptance still needed |
| --- | --- |
| With `title=Journal`, `navigation_label=News`, an unchanged Pages Edit must leave both untouched. | A real Livewire Save, close/reopen, unchanged Audit/Notification counts and both values in database. |
| Changing only slug, position or template keeps a separately authored `navigation_label` distinct. | Publication, rerouting and No-op/real-difference transitions in a disposable database. |
| A genuine title change updates the canonical title and only follows a label that was still tied to the old title. | Journal listing-title coupling, Gallery title synchronization and URL redirects across Save/Preview. |
| Home retains the canonical `/` slug, first position, protected type/publication rules and independent menu choice. | Home Edit with independently customized title/navigation label, including concurrent edits. |
| A stale opened Edit form is rejected if the full persisted baseline changed. | Two-session interleaving with expected validation and no partial unrelated mutation. |

Authored tests, older source links and static comparison alone do not prove these runtime/browser cases. [Admin Dialogs](../admin/dialogs.md#pages-and-general-social-media-dialog-identities) owns the current editor lifecycle; [Public Site](../public/site.md#site-navigation) owns navigation/public eligibility. A second identity mechanism or duplicate Home Page editor is not authorized.

## Native Page hierarchy and Custom Page Layout placement

**Current source cross-check: `dev@50998968a1aeca3eeea8bdff64c4b33d91028960` (1 December 2026), read-only.** Two different domain relationships use native Livewire sorting and the shared Admin Table grammar; they must never be treated as the same parent/child model.

| Relationship | Native entry and state | Persistence authority and limits |
| --- | --- | --- |
| **Pages / Site Sections** | [`site-pages.blade.php`](../../resources/views/filament/pages/site-pages.blade.php), `wire:sort:group="site-pages"`, root or persisted parent ID; [`SitePages::sortSection()`](../../app/Filament/Pages/SitePages.php) | [`SiteSectionOrderService`](../../app/Domain/Content/SiteSectionOrderService.php) owns actual parent/position and protected Home position. Ordinary navigation nesting follows its own domain guards, not the Custom Page Layout model. |
| **Custom Page components** | [component sequence](../../resources/views/filament/pages/partials/custom-page-workspace-sequence.blade.php) and [component rows](../../resources/views/filament/pages/partials/custom-page-component-row.blade.php), one `custom-components` sortable group with root and `layout:{id}` receiving targets | [`CustomPageEditorialService`](../../app/Domain/Content/CustomPageEditorialService.php) owns one ordered `CustomPageSetting.blocks` document with stable component IDs, optional `layout_area_id` and native Layout areas. No nested `Image.children`, List-item or Divider-child rows exist in this active model. |

An ordinary component can be positioned **Full width** (`root`), **Before/After a Layout** at full width or inside a real Layout Area. Before/after is a canonical sequence-order operation, **not** a persisted fake area. A Layout component remains top-level. The Placement selector is visible but disabled when no Layout exists; the Layout canvas action is disabled when no Layout component exists. The canvas only moves existing content. These are current controls, not additional data stores. [Structured Components](structured-components.md#layout-validation-and-public-projection) owns schema and public projection; [Admin Tables](../admin/tables.md#component-sequences) owns real gestures, selection and responsive rows.

**Source/runtime boundary:** The old deleted `admin-hierarchy-drag.js` pointer engine and decorative Image-child sorting model are historical. The browser still needs isolated checks for valid root/area drops, empty Layout areas, simultaneous selection, cross-device drag/focus, stale target and rollback. A test or a source-level `wire:sort` declaration is not an accepted browser interaction.

### Current Livewire hydration and edit targets

[`CustomPageWorkspaceLifecycle::hydrate()`](../../app/Filament/Pages/Concerns/CustomPageWorkspaceLifecycle.php) validates the *shape* of the component projection, including current `workspace_url`, `component_id`, `layout_area_id`, `layout_id`, `target` and current action keys. Incomplete older component rows are reprojected. That check does **not** establish semantic freshness for an otherwise valid target after a concurrent reorder.

The mounted [`CustomPageWorkspaceComponentActions::editComponentAction()`](../../app/Filament/Pages/Concerns/CustomPageWorkspaceComponentActions.php) still takes an action target expressed as **absolute index plus component type**. Its ordinary Edit path records `editingComponentOriginal` when the action is mounted and passes that expected block to [`CustomPageEditorialService::updateBlock()`](../../app/Domain/Content/CustomPageEditorialService.php). Inside the locked transaction, `assertUnchangedBlock()` compares the saved component against that expected block using [`AdminOrderingState::fingerprints()`](../../app/Domain/Admin/AdminOrderingState.php). The recursively canonicalized hash includes the existing **stable component ID and complete block payload**, so an otherwise same-type swapped component with a different ID is rejected on this ordinary Edit path; the old claim of **type-only Edit validation** is no longer accurate. The updated block retains the canonical persisted ID even though the form itself does not contain an editable ID.

The protected Stage draft-preview boundary is separate. [`PublicSiteSectionController::stagedCustomPage()`](../../app/Http/Controllers/PublicSiteSectionController.php) checks the selected component's stable ID, type and original index before overlaying draft content, and uses the same pure placement helper for relative Layout position. It never writes Working or LIVE. A stale/removed Layout destination is not silently projected as Full width. [Structured Components](structured-components.md#layout-validation-and-public-projection) retains the detailed projection contract.

**Do not generalize the ordinary Edit guard to every command.** The current `setComponentPublished()`, individual Delete, Type Change, table placement and some bulk operations still accept positional `index:type` targets, and some service calls omit an explicit `expectedBlock` snapshot. Domain locks and type validation protect atomicity and legal transitions, but an independently re-ordered **same-type** row can require a stronger stale-target identity/revision check. Whether the exact negative case can occur in real mounted Livewire sessions is **not established by source reading**. Do not claim that all component actions are fully concurrency-safe or that all are vulnerable.

### Historical Home/Image-child evidence — not current editors

At earlier source snapshots (including `dev@4efcfba3` and `dev@21e907f`), an Image-child Repeater, `editImageChildAction()`, `CustomPageWorkspaceTargetHelpers`, `HomePresentation` and `HomePresentationEditorialService` supported a different component model. Their former `imageIndex.childIndex:type` and index/type-only mutations produced legitimate historical race questions, especially when two same-type children could be swapped. **Those classes/actions are removed from current `dev`**; they cannot be cited as current UI or used as evidence that the present Custom Page Editor retains Image/List/Divider children.

Current Home is the protected root [`SiteSection`](../../app/Models/SiteSection.php) at `/`. Depending on its native Page type, it uses the standard Gallery, Journal or Custom Page editor; it is **not** a second HomePresentation component store. The dedicated public Hero Artworks Page uses the existing Gallery/Hero template owner rather than the removed Home component editor. Historical source and old assertions remain in Git revisions; do not generate compatible parallel UI paths to keep these dated notes alive.

## Identity, stale edits, and serialization

**Current source-reconciled conclusions; no native concurrency/browser execution.** Distinguish the following protections and remaining checks rather than assigning a single blanket status to “concurrency.”

| Boundary | Source-verified behavior | Independent negative test |
| --- | --- | --- |
| **Pages Edit identity** | [`ManagesSitePageEditDialog`](../../app/Filament/Pages/Concerns/ManagesSitePageEditDialog.php) fills editable Name from `title`, and its identity update preserves an independently authored `navigation_label`. The old label-as-title collision is historical. | Two sessions, separate title/label, unchanged Edit and actual title edit; no false Audit/Notification. [Current identity review](#pages-edit-title-navigation-label-and-true-no-op). |
| **Normal Custom Page component Edit** | Index/type lookup, **then** full expected-block fingerprint inside a locked update. An otherwise same-type swapped ID is rejected by the ordinary mounted Edit write. | Mount Edit A → reorder A/B with same type in session B → save A; expect field conflict, unchanged B, no false success. Check edit media callback and remount as separate paths. |
| **Custom component command, selection, placement and type conversion** | A number of direct actions still use positional `index:type` without a complete expected-block snapshot, even though component IDs exist. Bulk move/delete uses the shared canonical service; delete/publish now have genuine `changed` guards, unlike prior descriptions. | Preselect → same-type reorder elsewhere → Publish/Delete/Convert/Placement/Move; verify identity, transaction rollback, Audit/Notification cardinality and correct post-mutation projection. |
| **Historic Image-child and Home component Actions** | The old sources were removed. The active component model is Layout with one flat ordered block document and a protected Home Site Section. | Historical assertions remain evidence of old behavior only; do not run them as claims about current removed classes. |

The full source-level race investigation at earlier `dev@45ec3a0d` and historic `testing@636f4972` belongs to Git history, **not** a presently open Image-child/Home implementation defect. New concurrent tests must use the single current `dev` suite and disposable, isolated PostgreSQL sessions; they have **not** been run here. Canonical component editors must preserve identity and must not silently mutate another same-type record. Do not add a separate action executor or another component data store to implement the guard.

## Historical nine-workspace source audit: mutations and feedback

**Pinned historical audit: `dev@25bc40144f315189d6768fa698a624f280c9f95f`, source only.** This section records why the individual workspaces were investigated; **it is not a present-tense inventory of every current Filament Action or current defect**. The previously independent Testing assertions were later merged into the single `dev` test suite. No current implementation, browser run or database concurrency test is implied by that merge. Current product rules are in [Notifications](../admin/notifications.md#admin-mutation-feedback-integration), [Admin Dialogs](../admin/dialogs.md) and [Admin Tables](../admin/tables.md).

| Investigated workspace | Canonical responsibility | Historical source-review questions and current boundary |
| --- | --- | --- |
| **Dashboard** | `DashboardFeed`, pinned/read/unread entries, user preferences and contact notifications | Read/pin actions are intentionally silent; Contact Delete feedback differs between explicit dialog and row/bulk actions in the **historical** trace. Confirm policy in the current notification owner before changing anything. |
| **General** | `AdminSettingsService` and `PublicContentSetting`; individual Social edit workflow | Source guards included row lock, expected former social list and dirty-field checks. An older missing expected-argument description was later obsolete; avoid rewriting the service from that trace. |
| **Pages** | `SitePages`, `SiteSectionEditorialService` and `SiteSectionOrderService` | Individual row placement, state and delete actions have domain guards. Historical bulk operations had per-record results; review the current exact transaction before promising all-or-nothing. The former title/navigation-label conflation was corrected at current `dev@50998968` (see [identity](#identity-stale-edits-and-serialization)). |
| **Home (historical)** | Former `HomePresentation`/`HomeSettingsDialog`/`HomePresentationEditorialService` | The former Home component selection/Delete notification issue and Home child hierarchy are **retired source evidence**. Current Home is a protected Site Section using the native Page editor; do not carry over removed Action/Component bugs as live. |
| **Gallery** | `GalleryWorkspace`, `ArtworkDraftService`, `ArtworkPublicationService`, `GalleryEditorialService` | Artwork publish/unpublish batches and source-specific Remove/Delete/Reassign have distinct persistence and notification paths. The current Materials dialog is a per-change viewer, not the old batch Apply Repeater. |
| **Journal** | `JournalWorkspace`, `BlogEditorialService`, `ExhibitionEditorialService` and entry order | Historic traces distinguished one-entry state changes and transactional batch behavior. The newer Exhibition Details/Hide and date-free Vernissage controls are documented in [Exhibition Editorial](../content/exhibitions.md), not in this dated matrix. |
| **Custom Page** | `CustomPageWorkspace` and `CustomPageEditorialService` | The old Image-child parent/child bulk ordering is retired. Current Layout-root component actions now use the single component sequence; normal mounted Edit uses a full expected-block fingerprint but not every direct action shares that guard (see [identity](#identity-stale-edits-and-serialization)). |
| **Storage** | `MediaIngestService`, `MediaAssetEditorialService`, `SiteStorageReclaimService` and reference-aware cleanup | Metadata changes, upload duplicates/errors and per-asset logical Delete differ from durable **physical file** cleanup. Never infer an all-files atomic cleanup from a bulk action label. |
| **Activity** | `AdminUndoService`, `PublicationVersionService`, `PublicationService` and Audit | Undo, Reset, Restore and Revert differ in mutability and notification. The previous confirmed-Revert target race was fixed in current source; [Publication](publication.md) and its [historical operations trace](publication-working-operations.md) own that distinction. |

### Focused acceptance questions — not executed here

1. **Dashboard Contact Delete feedback:** compare one explicit dialog Delete with equivalent row/bulk Delete, including persistence, count, failures and intended notification. Do not equate silent Read/Pin actions with an editorial Delete contract.
2. **Bulk transaction differences:** place an invalid item between valid entries for Pages, Journal, Storage and Activity in a disposable database. Confirm whether each owner is intentionally per-record, all-or-nothing, independently recoverable, or a staged mutation; never infer global atomicity from a common “Delete selected” label.
3. **General social concurrent update:** mount two editors with distinct expected `social_links` revisions; the canonical service must compare expected state under row lock and report an actual conflict without a false success.
4. **Custom Page same-type stale identity:** distinguish full-snapshot guarded mounted Edit from positional Type Change, direct state, Table Placement and selection commands; assert target ID, domain rollback and Audit/Notification counts across two sessions. Do **not** retest the removed Image-child/Home component controllers as if current.

The completed historical nine-workspace breadth trace is not a completeness proof of the current application. Current Livewire and Filament registration involves dynamic framework code outside that source selection. The contemporary native inventory was regenerated as recorded above; its source-only scope does not replace the registered-route and interaction gates.

## Source-reviewed Admin composition after the pinned inventory

Later source changes incorporated the shared [`AdminRichText`](../../app/Filament/Support/AdminRichText.php) and `RichTextEditorPlugin`, native Storage media selection, [Admin language/RegionalFormats](../admin/ui.md), unified Admin controls, native Stage and Live Preview, [Gallery/Artwork editing](../admin/dialogs.md#gallery-artwork-editcreate-and-materials) and [Exhibition field/date semantics](../content/exhibitions.md). The [cross-feature composition reference](cross-feature-compositions.md) records specific shared risks without becoming a second normative UI manual.

Current Gallery and Journal editing, General Appearance, Dashboard release communication and nested modal ownership have continued to evolve since that historical audit. Source-gated contracts must be followed at their owning documents; old generated UI counts and former Home component diagrams must **not** be presented as a fresh source inventory. This historical evidence does not establish browser acceptance. Current native generator/check evidence is recorded at the beginning of this file.
