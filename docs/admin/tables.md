# Admin Table Contract

This document is the canonical ordering, alignment and typography contract for ordinary editorial tables and table-like hierarchies in the authenticated admin.

`docs/admin/ui.md` links here rather than duplicating ordinary-table roles or action-order rules. `resources/css/admin/table-contract.css` is the shared implementation authority for that geometry.

## Scope

Apply this contract to ordinary admin tables and table-like editorial hierarchies.

Do not force it onto task-specific visual surfaces such as Gallery contact sheets, media grids, maps, charts or other visual stages merely for uniformity.

A table only renders roles that actually exist for its task. A storage table without ordering does not gain fake Position or Drag columns. Where Position and Drag coexist, keep them visible on the same row at every width; supporting columns yield first.

## Canonical role order

From left to right:

```text
Position + Drag | primary identity | secondary data | Actions | Selection
```

Rules:

- Position comes before Drag.
- Position and Drag share one `Position` header when both exist.
- Position is a human-readable 1-based rank; persistence values remain an implementation detail.
- Actions are the last semantic work column.
- Selection / multi-select is the final utility column on the far right when present.
- The header selection checkbox and every row selection checkbox occupy the same trailing column.
- Omitting Position, Drag or Selection must not create placeholder columns.

## Alignment grid

Wide desktop composition uses a six-unit alignment grid as a geometry reference:

```text
1 unit = 1 / 6 of the shared workspace width
```

This grid is independent of whether the metric strip is visible. Metrics may later be user-configurable or hidden entirely without changing table geometry.

Recommended allocations are task-dependent, for example:

```text
Position + Drag   0.5 unit
Primary identity  1.5 units
Secondary data    2 units
Actions           2 units
```

These are composition tools, not mandatory filler. A table should merge or omit roles rather than invent data solely to consume six units.

`resources/css/admin/table-contract.css` owns the shared alignment-unit helpers.

## Typography and fitting

Use meaningful punctuation in generated labels and summaries, not decorative middle dots: for example `Exhibition: Labyrinthe` and `194.9 MB, 19 files`. Preserve authored titles.

Ordinary table, hierarchy and adjacent control-bar typography is shared UI grammar. Feature/page CSS does not choose a smaller font merely because a local column is tight.

The semantic sizes for control labels/values, table headers, table body text, table identity/meta text and compact table utilities are owned by the shared admin theme/table contract. Consumers use those shared tokens or inherit the shared primitive. In particular:

- table and hierarchy headers use the shared table-header typography;
- ordinary row actions inherit `.admin-action` typography;
- search/filter/tool-bar labels and values use the shared control typography;
- table body/identity/meta roles use the corresponding shared table typography;
- responsive rules must not reduce any of these font sizes just to recover a few pixels.

Ellipsized titles and references keep the full text available on hover. In Storage List and Dense, Used in shows one reference line and, where needed, a second line for the remaining count. The hover text lists the full references without changing row height.

When content does not fit, solve geometry first: redistribute grid tracks, remove avoidable gaps/padding, allow the canonical ellipsis behavior, remove genuinely secondary columns, or switch actions to icon-only at an explicit responsive breakpoint while preserving accessible labels. Do not create page-local `font-size` overrides or media-query font shrinkage as a fitting technique.

If a genuinely new semantic text size is needed across the admin, add or change the shared theme/token intentionally and apply it by role. Do not introduce an unexplained literal in one table or toolbar.

The embedded Hero candidate table and Gallery List share the artwork-row insets, thumbnail column and compact media sizing. Hero keeps its rank, media, identity, optional Chance and direct Actions; it has no drag or selection column. The compact action pair holds state (Enable/Disable) first and Remove second, independently of missing actions.

## Row presentation and status-marker alignment

Ordinary tables use **one canonical header row**, with identical column axes through every body row. Child rows in a single editorial hierarchy share those axes; a nested child table must not introduce a redundant independent header or floating columns. Action cells have one consistent right edge and share their slots with the table heading. If a row has fewer applicable actions, do not remove its leading action slot and shift all following icons.

Use an elastic primary identity track: ellipsize long identity/supporting content **before** it displaces essential action or selection columns. One or two **meaningful** text lines per cell may be appropriate where the secondary line adds real context, but avoid dense stacks of four or five redundant fragments. Status markers/dots in one semantic column have a stable marker axis through all rows even when supporting values (for example a commit hash) appear on a second line. Desktop row-action labels do not wrap opportunistically: use the shared intentional responsive icon-only/overflow transition. Do not introduce vertical cell borders merely to visualize a metric or column alignment that existing Admin tables express through spacing and track geometry.

Do not add vertical separators merely to make the six-unit alignment ruler visibly obvious where the accepted table presentation uses spacing rather than borders. This entire rule applies through the shared table/task primitives and is not an invitation to add page-local `font-size` or pixel-fix overrides.

## Control-to-table boundary

When a search/filter/control row directly precedes a table or hierarchy header, there is one separator only. The table/header boundary owns it.

Do not add a second bottom border to the controls row and do not compensate for duplicate separators with page-local margins, overlays or matching colors. The shared table contract removes that duplicate boundary for canonical task controls.

The shared table empty state is **content**, not another framed surface. Inside `x-admin.table` or its hierarchy, `x-admin.empty-state` adds **no top or bottom borders**: the table header owns the top separator and the next `x-admin.add-row` or pager owns the lower transition. This applies equally to truly empty and filtered-empty tables (Custom Page, Pages, Dashboard, Home, Journal, General, Activity and Analytics). Outside tables, standalone empty states may keep their own borders; when such a state directly precedes `x-admin.add-row` (for example empty Storage), the add row suppresses its duplicate top border. These boundaries are implemented centrally in `resources/css/admin/data-workspace.css`, not with feature-local border or spacing overrides.

## Position and Add Row

A Position rank is a **1-based editorial display value**, not the sparse/zero-based stored order. Compact labels such as `01`, `02`, `03` are valid when legible. Add Position intentionally to reviewed ordered tables, not as an unrequested global presentation rewrite. The Gallery Artwork **Edit** dialog may also expose the same human one-based rank as an editable numeric field in **Manual** order only, using the existing Gallery reorder owner to translate it to a zero-based internal index. In an automatically date-sorted Gallery the displayed Position is read-only; do not create a competing manual sequence or mutate ordering through a locally stored integer.

The Position indicator and the leading `+` square of `x-admin.add-row` share one canonical square geometry and leading inset.

This gives ranked tables a stable left axis from header through rows to the persistent add action.

Do not compensate this alignment with page-local margins or padding.

## Component sequences

**Current Custom Page table and actual page hierarchy (source reviewed through `dev@c7625993`, 30 November 2026):** Custom Page uses the shared `x-admin.table`/hierarchy primitives but has a **distinct** role order: **Position + Drag | Name | Component | Placement | Content | Actions | Selection**. The first header spans the rank and drag cells, while `Name` and `Component` are separate columns. The Component selector is available independently of sorting. For non-Layout rows, `Placement` offers **Full width** (explicit `root`), **Before/After each Layout (full width)** and **Inside each named Layout area**. A before/after choice reorders the **same canonical flat block sequence**, without storing an invented Layout area; `root` persists as no area assignment. The normal row Placement select is disabled when there is no Layout to choose. At Minimal pressure its column yields to a readable Name/Content identity and the still-editable Component column; Placement remains editable in the row’s Edit dialog. Ordinary rows retain their native action, selection, and 1-based position roles. Do not copy a retired six-column Image-child schema onto the current Custom Page table.

A **Layout** is an actual structured component with named, stable areas, configurable rows/columns, gaps and widths. The separate **Layout dialog is currently a drag-only canvas** for moving existing components among the root and valid Layout areas. Its handles and area labels do not create, edit or publish components; no extra "Add new Layout" canvas action or in-canvas Layout settings inspector is part of that dialog. Both the toolbar Layout action and its underlying Filament Action are disabled when no Layout components exist. Component creation and property editing remain with their existing editor/table actions. The Custom Page table renders real component rows under their owning Layout, not fake Gallery/Journal mini-configuration rows. `custom-page-workspace-sequence.blade.php` gives the root and Layout receiving groups one native `wire:sort:group="custom-components"` with distinct `group-id=root` or `group-id=layout:{id}`; empty Layout targets remain usable. The same canonical `CustomPageEditorialService`/workspace action family owns reorder and placement. **Integrated Testing correction (`dev@430bcd97`):** both the table and the drag-only Layout canvas use the stable component ID for `wire:key` and `wire:sort:item`. The table calls `sortComponent(componentId, position, groupId)` with `root` or `layout:{id}`; the canvas calls `sortStageComponent(componentId, position, groupId)` with `root` or the stable area ID, in the separate `custom-layout-canvas` group. Neither sends the retired `index:type` locator. The shared `placeLayoutComponent()` resolves the component ID on the locked current document, validates the receiving Layout/area and rejects missing or invalid IDs without a successful mutation. A table Layout receiver resolves the insertion seam to an area (first area when empty); the canvas targets an exact area. Table sorting remains disabled for filtered/incomplete projections. Unchanged placement returns false and does not emit a success notification. A Layout cannot be deleted while it still owns retained component placements, and all selected components must first be unpublished. See the [interface contract and test trace](../architecture/structured-components.md#mutation-and-read-invariants). No retired `Image.children[]` collection, Image-child Repeater, Image-child sortable group or second pointer engine may be reintroduced as a substitute.

**Complete embedded templates are real child Pages, not table-only children:** A component of type `gallery`, `hero_artworks`, `blog` or `exhibitions` stores a `page_id` for a template-matched `SiteSection` under its **owning** Custom Page. `CustomPageComponentPageService` creates/links it through the canonical Gallery/Journal/Hero and Site Section order services, retains stable page/slug identity on a Name edit, and applies the established state/delete guards. The existing Admin **sidebar** shows the child as an independently navigable Page with dashed connector strokes (ordinary Page children retain solid connectors). **Only the Name cell** becomes a link to that child's **full native editor** via `workspace_url`. Component, Placement, Content and Actions cells remain their actual table roles; there are no duplicate child editor links, faux dashed subrows or settings mini-dialogs. **Ordinary Pages still permit only one public child level.** A component-owned editor is a different relationship: a newly created, type/template-matched embedded child may belong to a Custom Page that is itself an ordinary nested Page. This is intentionally allowed through `SiteSectionOrderService::attachComponentPage()`, not through arbitrary Pages drag or reparenting. The Admin sidebar shows these editor children (with dashed connectors even at the deeper level), while the Pages management table excludes them from ordinary hierarchy ordering and the public menu excludes them entirely. A component-owned child cannot be moved, converted, published or deleted through the ordinary Pages controls; its owning Custom Page and native template services retain those guards. This exemption does **not** create a third level of ordinary public submenus.

**Content-cell semantics:** Complete Gallery and Journal rows summarize their linked native Page content with an Artwork, Post or Exhibition count, including zero; Hero Artworks reports the configured Manual, Semi-automatic or Automatic selection mode, or a configuration-unavailable state. Empty Space reports its saved Height and Unit (`px` or `vh`) in that same `Content` cell, and uses the existing row selection/order/placement Actions. Its form places Name and Component on one row, followed by Height and Unit on one row with a shared Help bulb for the unit meanings; no separate inline canvas inspector exists. `Content` is not a second `Component` type-label column. These values come from the current `CustomPageWorkspaceProjectionState` linked-Page projection, not a separate embedded-module store.

**Other component ownership:** Contact stays one component row with its enabled Email/Social/Form options edited inside the component editor, not independently sortable table rows. The old HomePresentation/ComponentListEditor and nested Image/List/Divider UI are **not current source owners**; the active Page, Layout, Gallery Hero and Journal workspaces use the current component and Stage contracts. Publication and selection still follow domain transaction/guard checks: inapplicable or mixed actions cannot silently partially mutate unrelated targets. Earlier Image-child concurrency experiments are dated historical evidence, **not** the live model. Source and authored browser regressions are reconciled with the integrated Testing candidate; final integrated-source execution, artist acceptance and untested geometry remain separate gates.

**Accepted Pages root/child drag boundary (browser decision 21 October 2026; rechecked against `dev@dee05e4d` source):** The user accepted working first/middle/last root insertion and deliberate nesting under any eligible root, including the last, followed by a **minimal horizontal root-insertion separator** (commits `f7b79d4`, `5b53e9fe`). Preserve both gesture and preview while refactoring shared sorting. Root sibling reorder must never silently reparent because an empty child's invisible receiving list captured a drop; deliberate root-to-child, child-to-root, child reordering and moving between allowed parents remain possible. Home remains the fixed first root; filters and incomplete paging disable ambiguous sorting, not ordinary row actions.

**Current native implementation (source checked through `dev@139cf444`):** [Pages rows](../../resources/views/filament/pages/site-pages.blade.php) share one `wire:sort:group="site-pages"` with receiving `group-id=root` or the persisted parent ID. The [shared table wrapper](../../resources/views/components/admin/table.blade.php) sets vertical sorting, `animation: 0` and `emptyInsertThreshold: 0` for the hierarchy configuration, not just empty child lists. Its native handle and closest-item filter distinguish descendant drags from ancestor drags. Every non-Home root has a child receiver while sorting is enabled; only a nest-eligible dragged row may enter it, and a row cannot enter its own descendant receiver. The [Pages row projection](../../app/Filament/Pages/SitePages.php) marks Home, Group Nodes and rows with ordinary children as ineligible to nest. While the pointer is over a valid nested receiver, the native `onMove` guard prevents the containing root receiver from stealing its insertion opening; Home cannot be displaced from first position.

[Shared table styling](../../resources/css/admin/table-contract.css) uses a **1.25rem** landing seam at the parent's bottom edge during a nest-eligible drag into an otherwise empty child receiver. Its top padding and negative top margin cancel, its leading edge is inset by Position + Drag width, and the inset is compensated on the inserted ghost so the actual row axes remain aligned. No overlay or left-hand insertion rail is needed. A `.sortable-ghost` directly in the root receiver hides its row contents and reveals only a one-pixel horizontal top divider at the actual insertion position. A ghost in a child receiver retains the native nesting opening; do not paint the root separator there. The receiving group, not a row's appearance or hover alone, determines the operation. [SiteSectionOrderService](../../app/Domain/Content/SiteSectionOrderService.php) revalidates the parent and dragged identity under database locks, applies the zero-based sibling position, protects Home and excludes component-owned editor Pages from ordinary sibling indices. An unchanged order returns false; sidebar refresh follows an actual persisted navigation change. Do not revive a separate pointer engine or enlarge empty-sort proximity at the expense of root insertion. Browser regression must independently exercise first/middle/last root insertion (after Home), nesting under first/middle/last eligible root, child-to-root, child-to-child, ineligible nesting and the distinction between root divider and child opening. Source inspection does not prove that the visual hit targets work in a browser.

**Cross-feature preservation:** Pages root sibling reordering and deliberate child-page placement remain separate native gestures; do not normalize them into Custom Page's Layout-based placement. The **same** Livewire sort primitive is reused with two distinct domain models: Pages targets true `SiteSection.parent_id` through `SiteSectionOrderService`, while Custom Page components target root or an existing Layout area within `CustomPageSetting.blocks` through the canonical Custom Page editorial owner. A complete embedded child Page's *navigation parent* is a real Site Section; a component's *Layout placement* is a structured content relationship, not another navigation tree level. For the database model, distinguish the persisted relational parent column from the application-validated `blocks[].page_id` and `layout_area_id` references inside the JSON document. The latter must not be drawn as additional physical SQL foreign keys or independent tables in a catalog-derived ER diagram. The [Data model](../DATA-MODEL.md#site-structure) and [Structured Components ownership](../architecture/structured-components.md#ownership-and-identity) describe the persistent identity and application validation boundaries; the installed PostgreSQL catalog, not this UI contract, determines actual key constraints.

- Keep native `wire:sort`/handle ownership, the single `custom-components` sort group and valid `layout:{id}` receiving targets. Drag and selected-item operations require the actual unfiltered, complete identity projection; Move up/down is disabled at the real sibling boundary. Do not revive the removed pointer engine, `Image.children[]` receiving group or row-local staging bridge.
- `Name` text is not universally a link: only component Pages with a verified `workspace_url` navigate to their full Editor. A Custom Page `Layout`, Text, Image, Video, Contact or Legal component remains a table component rather than a second Site Section.
- Selection and deletion must respect the validated component targets, active Layout areas and real child Page deletion constraints. No action may delete a populated Gallery/Journal child or flatten a Layout with dependent components by skipping the canonical guard.
- Shared row typography, action slots, native drag affordances and mutation-feedback rules remain cross-feature primitives; the actual current Gallery, Journal and Pages editors retain their own domain-specific ordering.

**Implementation sources:** [Custom Page rows](../../resources/views/filament/pages/partials/custom-page-workspace-sequence.blade.php), [Component row/Name link](../../resources/views/filament/pages/partials/custom-page-component-row.blade.php), [real child Page service](../../app/Domain/Content/CustomPageComponentPageService.php), [Custom Page editorial owner](../../app/Domain/Content/CustomPageEditorialService.php), [Public Layout projection](../../resources/views/pages/partials/component-sequence.blade.php). The protected Stage draft uses the existing domain `placeRelativeToLayout()` operation for non-persisted before/after previews; its selected component identity must match the saved component ID, and an invalid or removed area may not silently turn into a Full width preview. Source reviewed through `dev@50998968`; live drag, form validation, Stage navigation and persistence acceptance are independent from source inspection.

## Action order

**Exhibition Gallery media is a ranked AdminTableRepeater consumer (source `dev@12c65a27`).** Each media row shows a one-based Position and a native drag handle followed by the canonical media picker and existing edit/delete controls. Its explicit column geometry and drag hit rail belong to the shared `admin/table-flow.css`/table primitives, not a page-only table or independent JavaScript sortable engine. The persisted order is applied through the one mounted Exhibition Edit Action, retaining the exact media row keys and per-usage options such as video playback controls. Do not unconditionally add Drag/Position to non-media repeaters, where ordering is not part of the task. Browser drop-target/scroll/accessibility and actual store/reopen behavior remain acceptance gates.

Use a stable semantic order when the actions exist:

```text
Move up | Move down | Edit / View | state / workflow | other task actions | Delete
```

Not every table has every action.

Rules:

- movement comes first because it belongs to ordering;
- Delete is last;
- state/workflow actions keep stable slots where row-state variation would otherwise make controls jump. Reserve only the longest real label (including icon and padding), not arbitrary spare width: shorter labels necessarily leave some whitespace so their icon axis and subsequent Delete axis stay aligned across rows;
- the Actions heading, table column and stable button rail derive their widths from the same semantic recipe; static rails must not reserve extra unused space before the first button;
- desktop may use icon + label when space supports it;
- compact responsive modes may hide action labels while retaining the same DOM/action order, icon, accessible label and keyboard order;
- action labels are never made smaller on one feature to force them into their slots.

Operational/history tables may have a different canonical leading action. When `Details` is that action, keep `Details` first on every row and append contextual actions such as Undo, Restore or Revert after it rather than shifting the leading slot.

**Geometry regression gate:** Verify actual button and icon positions across rows with different labels and missing actions, including Publish/Unpublish and Pin/Unpin, at wide and compact densities. Preserve established semantic axes before considering cosmetic gap changes. Equal adjacent button-edge distances alone are not acceptance evidence and must not replace cross-row alignment checks.

**Availability is a capability projection, not merely an icon state (source inspected through `dev@478bccc1`):** A row action or selected-items command stays visible in its existing semantic slot but is disabled when the current record, selected set, filter/sort state or publication state makes it inapplicable. The disabled attribute, accessible label and actual server mutation guard must agree; hiding a row command or leaving a clickable no-op is not an alternative availability policy. For bulk operations, derive permitted actions from the **actual selected records**, with no fabricated eligibility when the selection is empty. A mixed set cannot partially execute a destructive or state-dependent operation that the domain requires to be uniform. A correct enablement check must not change the persisted mutation, audit or notification owner.

Concrete consumers: Gallery movement is available only in Manual sort with the required complete/filtered view and actual movable positions; Publish/Unpublish and Remove/Delete use each Artwork's effective state, and the Gallery selection trigger is disabled when empty. Blog entry reordering additionally requires its canonical unfiltered, one-page view and valid entry IDs; Exhibitions have automatic date ordering with no manual reorder actions (see [Exhibition chronology](../content/exhibitions.md#automatic-exhibition-chronology)). Blog/Exhibition bulk state/delete capabilities come from the chosen active template and selected entry states. Home and Pages selection actions cannot be enabled when their proposed operation is redundant or its targets are ineligible. Dashboard Feed pin/unpin and read-state actions check the whole selected set rather than the trigger alone. `Clear` on Search/Filter toolbars remains visible but disabled when there is nothing to reset. **Browser interaction and action authorization** require separate verification; source review alone is not user acceptance.

## Selection

Selection is a trailing utility, not row identity. **Source review through `dev@0a1c11f3`:** The visual selected frame on shared Admin tables and hierarchies follows the **actually checked native input** (`:has(... input:checked)`) rather than a separately maintained `.is-selected` row marker, which can lag behind Livewire. The accent is inset so selection does not alter row sizing. Gallery cards likewise use their checked checkbox for the selection frame; the reusable table contract in `table-contract.css` owns this paint, not the previously duplicated inactive `task-surfaces.css` rules. Selection appearance is a projection, never a second selection state machine.

For the Custom Page hierarchy, stable `component_id` keys identify the rendered component across reorder, while positional targets remain the existing canonical mutation arguments and must still be validated. The select-all checkbox derives checked/indeterminate/disabled/`aria-checked` from the intersection of **currently displayed** row targets and the selected target set; total selection count alone is insufficient if filtering or pagination hides members. An ordinary filter/page change must not force a new Selected editor or invalidate an unrelated draft merely to correct the header; an explicit selection change can activate Selected through the existing feature owner. [Shared Stage/Preview behavior](responsive.md#editorial-editorpreview-stages-current-source-through-deve1218132) owns the distinct preview-focus and tab lifecycle.

When bulk selection exists:

- the row checkbox is the far-right column;
- the select-all checkbox is directly above it;
- the control-bar multi-action trigger remains the corresponding bulk-action affordance;
- the circular selected-count badge is centered on the **same horizontal axis** as the trailing select-all and row checkboxes below it; its usual placement is in the Selection trigger;
- **Accepted Dashboard feed exception:** [dashboard-feed.blade.php](../../resources/views/filament/pages/partials/dashboard-feed.blade.php) renders the `Selected` trigger with icon/label **without an internal count badge** and a separate sibling `span.admin-selection__count` immediately after the trigger's anchor, inside the one terminal Selection group. This distinct composition keeps the **same badge/checkbox axis**; moving the count into the button is not a required normalization;
- `x-admin.controls` keeps Selection as its terminal toolbar slot, and the shared table contract reserves `--admin-table-selection-width` in the ordinary Selection trigger or, for Dashboard feed, in its terminal Selection-group count slot. Page/feature CSS must not recenter or offset that axis with local margin, padding or duplicate grid rules;
- this is a hard cross-surface axis: while the surface remains a table, redistribution of Search, filters, data columns or Actions may never move the Selection centerline; the toolbar count circle, select-all checkbox and every row checkbox stay exactly aligned;
- when sibling toolbar groups use visible role labels such as `TYPE`, `STATUS`, `FILTER` and `PAGES`, the bulk group uses the same `SELECTION` label so the toolbar hierarchy stays consistent;
- the checkbox column itself does not receive redundant visible `Selection` text; an accessible label on the select-all checkbox is sufficient;
- destructive bulk behavior retains the same domain safeguards as row actions.
- the header checkbox operates on the current visible set: from **none or some**, select all visible; from **all**, clear all visible. Turning it off does not restore an earlier subset. Filtering/paging must never show a selected header for zero selected rows;
- the header's native `checked` and `indeterminate` properties and accessible `aria-checked` state come from the same reactive visible-ID/selected-ID projection. Do not cache these states separately in server booleans or static Blade attributes; individual `wire:model.live` checkboxes have Livewire as their sole checked-state owner.

This count-to-checkbox axis applies to ordinary tables and table-like hierarchies, including views that preserve the same toolbar while switching between table modes. Activity and Commits are concrete examples: both keep the same terminal Selection rail while their multi-action menu exposes only actions valid for the active history table and current selection. A contact-sheet/card surface such as Gallery, which has no single trailing table Selection column, does not invent a fake axis merely to satisfy this rule.

At an intentional responsive breakpoint where controls or the table stack/reflow into a different composition, exact cross-row pixel alignment may relax. Before that breakpoint the desktop/table axis is invariant.

## Responsive direction

Tables use the shared semantic width states **Wide**, **Compact**, **Narrow** and **Minimal**, but transition according to the table container's actual available width rather than a device label or a metric breakpoint.

Supportive columns declare their pressure priority with the shared table classes rather than feature-local hide rules:

- `.admin-table__yield--compact` disappears at Compact pressure;
- `.admin-table__yield--narrow` disappears at Narrow pressure;
- `.admin-table__yield--minimal` disappears only at Minimal pressure.

Apply the same declaration to the matching `<col>`, header cell and body cells so one semantic column changes atomically. Feature CSS may still size surviving content columns, but must not duplicate the visibility breakpoint. Actions and the terminal Selection rail never use a yield class.

- Wide: full important data and action labels.
- Compact: supportive data may merge into primary cells; actions may become icon-only.
- Narrow: optional columns disappear; identity, essential state/actions and Selection remain.
- Minimal: retain the smallest semantically complete table; lower-priority actions may move into a `…` overflow action.

Ordinary tables must fit without horizontal scrolling. Do not reserve horizontal-scrollbar space and do not hide scrollbars while leaving overflow underneath. If a table would overflow, reduce supportive/optional columns or action chrome before that point.

Shared pagination is part of the same table surface and remains exactly one row at every supported width: page-size control left, range centered, Previous/Next right. It may tighten gaps and button padding, but it does not stack into a second row.

Selection is invariant while the surface remains a table: the toolbar count/trigger, select-all checkbox and row checkboxes stay on the same terminal rail at every state. Other content yields before that rail drifts.

Responsive reduction must preserve semantic DOM/action order. Do not visually reorder cells with CSS while leaving keyboard/screen-reader order behind, and do not reduce shared semantic font sizes as a fitting technique.

Toolbars are the exception to structural row reflow: the canonical toolbar remains exactly one row at every responsive state. Width pressure is handled by track redistribution, filter compaction and complete-label → icon-only/overflow action transitions, never by creating a second toolbar row or by clipping labels into fragments.

Metrics, tables, toolbars and stages may transition at different widths because each responds to its own available container width.

## Split/fold columns

Two meaningful supporting columns may combine under **actual table-container pressure**. The central `table-contract.css` owns `admin-table--fold-dense` (**72rem**, Blog) and `admin-table--fold-at-compact` (**64rem**, Exhibitions). Apply `admin-table__split-only` consistently to the secondary `<col>`, header and every body cell, while the primary cell uses `admin-table__split-label` and `admin-table__folded-only`. Do not substitute viewport/metric breakpoints or duplicate these hide rules in Journal CSS.

### Journal's split/fold composition

```text
Blog Wide:          Position | Drag | Image | Post | Date | Status | Actions | Selection
Blog Folded:        Position | Drag | Image | Post | Date          | Actions | Selection
Exhibitions Wide:   Position | Drag | Image | Exhibition | Date | Status | Actions | Selection
Exhibitions Folded: Position | Drag | Image | Exhibition | Dates | Actions | Selection
```

**Blog:** One Status column (11rem) shows Scheduled, Last published or Not scheduled; a planned or historical publication timestamp is on the second line. The publication action alone indicates whether the entry is currently published. The separate duplicate Date column is retired. At 54rem actual table width the Status yields into identity metadata. At 64rem the shared five-action rail switches to equally sized icon-only slots. Post title and secondary summary use separate one-line ellipsis; the latter uses the authored excerpt, otherwise a whitespace-normalized body preview limited to 140 characters.

**Five shared action slots:** Move up, Move down, Edit, Publish/Unpublish/Cancel schedule/Restore, Delete. Blog, Pages and Custom Pages use the same canonical five-slot rail. Labeled and compact states preserve the semantic horizontal axes across rows, including alternative labels and absent actions. The heading and column share the rail width; Delete stays on its trailing axis. Scheduling remains in the editor; there is no separate Schedule slot or Blog-specific action recipe.

**Exhibitions (current `dev@869f5340`):** The Date text is `ExhibitionDate::display(starts_on, ends_on, RegionalFormats::adminRegion())`, not a free-text public `date_text` override. The saved canonical dates may have **year, month/year or exact-day precision** (`YYYY`, `YYYY-MM`, `YYYY-MM-DD`); display respects the Admin's regional format, so it must **not** assume every range is `dd.mm.yyyy – dd.mm.yyyy` or fabricate a start date for an end-only legacy record. The structured range remains on one non-wrapping line when present; otherwise show a neutral dash. Optional Vernissage is a separate single line from `Exhibition::vernissageDisplay(admin: true)` / `ExhibitionVernissage`: a date/time or a **time-only `HH:mm` wall-clock value** with preserved `opening_text` as fallback. It may ellipsize under actual width pressure. At **64rem**, derived **Past/Current/Upcoming/Unknown** timing folds beneath Dates and Exhibition actions become icon-only. An imprecise range encompassing today is **Unknown**, not automatically Current. The Date track is **12.5rem** in split and folded states, with **8rem** for separate Status. The Exhibition title and concise `Venue · City` summary occupy individually non-wrapping, ellipsized lines. These are source/projection rules, not browser measurements.

**Both:** The Cover/feature-media preview uses the same canonical media presentation and a neutral empty state. Only the Blog entry list leads with Position + Drag; the automatically ordered Exhibition entry list has neither column. Selection remains trailing. At **54rem** the Blog Status or Exhibition Dates column yields before essential Post/Exhibition identity is squeezed; only then does the primary identity expose the date/status/optional Vernissage as additional individually non-wrapping metadata lines. The centralized responsive hide rule outranks feature-local `small { display: block; }` while the dedicated data column remains visible. The shared `admin-table__identity--ellipsis-meta` modifier in `data-workspace.css` owns identity/title/secondary-summary ellipsis. Journal CSS owns its content-track sizes, preview and feature presentation. **Actions and Selection never yield.** None of these display rules changes persisted publication state.

**Source owners:** [Journal projection](../../app/Filament/Pages/JournalWorkspace.php), [Blade](../../resources/views/filament/pages/journal-workspace.blade.php), [Journal CSS](../../resources/css/admin/journal.css), [shared table-pressure CSS](../../resources/css/admin/table-contract.css), [shared identity CSS](../../resources/css/admin/data-workspace.css).

## Pages Home row — protected Page identity

Home is the one protected `is_home` Site Section, shown as the **first root row** in the existing Pages hierarchy. It uses one native Gallery, Journal or Custom Page template, not a second Home component store or the retired Under Construction template. The Pages row's canonical **Edit** action opens `editPage` with the same Site Section identity and optional Page Heading editor as ordinary Pages. Home's name and content template may be edited, while its URL is fixed at `/`, it remains the top-level first Page, and it cannot be converted into a navigation-only Group Node. The Edit form includes the Home-only **Show in public navigation** toggle; if Home is a Custom Page, it also exposes **Temporarily gate the public site** as a separate deliberate publishing gate. Neither changes the fixed `/` route or the Home Page's always-published state.

Home's row preserves the ordinary fixed action-slot geometry but offers **Edit only**: move, Publish/Unpublish and Delete are unavailable for this protected Page. Its ordinary row checkbox does not grant those capabilities through bulk actions. The retired **Skip Home / Show Home** redirect button, inline target dropdown, `HomeRoutingSettingsService`, `HomeRoutingDialog` and separate Home-template workflow are not current source owners and must not be reconstructed from historical documentation. Public routing and Home-only menu eligibility are owned by the [Public website contract](../public/site.md#home-presentation), with actual editor persistence through [Admin Dialogs](dialogs.md).

**Current source:** [Pages row](../../resources/views/filament/pages/partials/site-section-row.blade.php), [Pages workspace and guards](../../app/Filament/Pages/SitePages.php), [Site Page Edit dialog](../../app/Filament/Pages/Concerns/ManagesSitePageEditDialog.php), [Site Section identity](../../app/Models/SiteSection.php).

## Implementation authority

Shared implementation lives in:

- `resources/css/admin/table-contract.css`
- `resources/css/admin/task-surfaces.css`
- `resources/css/admin/data-workspace.css`
- `x-admin.table`
- `x-admin.controls`
- `x-admin.add-row`
- shared `.admin-position`, `.admin-drag-handle`, `.admin-row-actions`, `.admin-table__selection` primitives

Feature CSS may size genuinely task-specific content columns, but it must not redefine the canonical role order, typography roles, Position/Add Row axis, action order, single control-to-table boundary, trailing Selection convention or selected-count/checkbox axis.

## General Constants

Below the numerical overview and Appearance Stage, the shared search and
toolbar lead into one Constants table, with no view switcher. The overview
summarizes the working inventory, optional values and progress across Legal drafts regardless of search, filters or pagination. Its third line explains each number and uses the same metric dimensions as other workspaces. These counts do not claim that a draft is live.
Fixed Site, Contact, copyright and Legal entries cannot be deleted. Edit
actions open dialogs; Value cells provide quick editing without a dialog.
A Legal value expands one shared Rich Text editor beneath its row. The
language control on each Legal row remembers that row's edition; switching
commits the outgoing draft to Working or leaves it in place on failure.

The member identity starts under the group name, not under its disclosure
chevron. The leading icon and name share a line; secondary labels and
inline name inputs start at the same inset. Group headings and custom
links, media and text entries are alphabetic. Fixed entries retain their
editorial sequence, with Legal following the configured public order.

Add constant supports external links, social profiles, plain text, Rich
Text, images and videos. An optional ordinary link icon can be selected
from Storage; a social profile uses the shared social icon catalogue.
There is no icon column or manual rank. Only removable members in Links,
Media and Texts are eligible for group or batch deletion. The selected
group, its member checkboxes and the table header project the same
selection. All mutations affect Working; nothing in this table publishes
directly.
