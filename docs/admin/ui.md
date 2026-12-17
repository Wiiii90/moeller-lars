# Admin UI — accepted shared presentation and interaction contract

**Ownership:** This is the normative shared Admin presentation contract. [Controls](controls.md), [Dialogs](dialogs.md), [Tables](tables.md) and [Responsive](responsive.md) own their detailed requirements. Keep accepted design here, source-specific evidence in its evidence owner, and avoid worker/task state in permanent product documents.
This file is the reusable UI reference for the authenticated artist administration in `Wiiii90/moeller-lars`.

It deliberately covers **admin UI only**. It does not define the public artist-site frontend.

The goal is not to make every page identical. The goal is to make shared geometry, controls and interaction rules consistent while preserving task-specific surfaces.

## 1. Product character

The admin is an editorial tool for the artist, not a generic SaaS dashboard.

Prefer:

- clear task surfaces;
- factual information;
- restrained typography;
- stable alignment;
- shared controls;
- task-specific tables/grids/contact sheets where they make sense.

Avoid:

- decorative card walls;
- kicker/eyebrow spam;
- explanatory prose where a label or state is enough;
- one-off toolbar systems;
- workspace-specific copies of a shared primitive;
- moving controls/actions between rows depending on state.

## 2. Normal workspace stack

For a normal primary admin workspace, use this vertical sequence when applicable:

1. one visible page heading matching the navigation destination;
2. optional metric strip;
3. one page/action or search/filter/control row;
4. the actual task surface;
5. pager/add-row/footer controls where the task requires them.

Keep the page heading on one line. An unoccupied status track must not take width from the heading. Ellipsize only when the title genuinely cannot fit, keeping the full heading text accessible. Do not add a decorative kicker above the page heading.

Do not interpret this as a requirement to add fake metrics or a fake toolbar to a page that does not need them.

**Document scroll-to-top utility:** The authenticated Admin panel mounts a single circular shell control, using the same size and optical language as the User and Burger controls, in the lower trailing viewport corner. It becomes available only after the document has scrolled at least half the viewport height (minimum 160 CSS pixels). It returns the native document to its beginning, respects reduced motion and returns keyboard focus to the current page heading. On the compact shell only, its visible state adds document-end clearance so the final controls can scroll above it. It must not respond to internal Stage, Sidebar, Preview or dialog scrolling or issue a Livewire request. Blocking dialogs and the mobile navigation drawer take precedence. Authentication and public pages do not mount it. Source implementation and browser acceptance are separate.

**Admin and public navigation are separate projections of the same site tree.** The Filament Sidebar is the editorial navigation: it includes existing draft and published pages in their persisted order, including component-owned Gallery/Hero/Journal editor children shown with dashed connectors. The public menu includes only eligible published ordinary Pages, not component-owned editor children; an ordinary published child of an unavailable editorial parent becomes a public root entry. Preview has its separate authenticated draft exception. The Home Page is always a published `/` root; its explicit **Show in public navigation** flag controls only its optional menu entry, not the route or the draft Admin Sidebar. Legacy page-visibility fields retained for History do not replace the current publication rules; only the Home-specific navigation flag remains an active independent menu visibility control.

**Current sidebar destinations (source checked through `dev@fdd07599`):** [AdminPanelProvider](../../app/Providers/Filament/AdminPanelProvider.php) constructs one explicit ungrouped sequence: **Dashboard → General → Pages → Storage → Activity → Analytics → Preview → Commit → View Site**. The Pages entry is both the link to the management workspace and the root of the recursive editorial tree. [SiteNavigation](../../app/Filament/Support/SiteNavigation.php) loads Site Sections with their Custom Page settings, orders by position then ID, builds child lists from persisted parent IDs and identifies embedded editor Pages by their actual owner's component references. `SiteNodePresentation` provides the native template workspace destination and semantic icon; a Group Node has no workspace link. Navigation label takes precedence over title. The active branch is computed from the original request's path and required destination query parameters (important for different Pages sharing one workspace route); a matching descendant marks its ancestors active. This does not override the user's stored disclosure choice. The [responsive shell contract](responsive.md#shellheader-geometry) owns the shared indentation, connector and disclosure geometry.

**Preview, Commit and View Site are different operations.** Preview opens the protected `preview.home` route in a new tab; View Site opens the public `home` route in a new tab, reading committed public state rather than Working. Commit does not navigate to either page. Its pending status initially comes from `PublicationService::hasPendingChanges()`; the sidebar listens to `publication-state-changed` and enables the existing `publication-commit` action only when changes are pending. The persistent Livewire publication control receives that event and calls the existing publication service. `AttachPublicationState` adds `X-Publication-Pending: 0|1` to Livewire responses when the mutation buffer indicates publication state may have changed; the registered response interceptor dispatches the state event. Missing/invalid headers leave the displayed state unchanged, and a failed status read is reported without inventing a pending value. This is a separate feedback channel from refreshing the site tree, not a second publishing implementation. The [Activity and publication contract](activity-publication.md) owns actual Commit eligibility, validation, history and transaction semantics.

**Sidebar label contract (`dev@3aa227d2`):** Filament 5.12.1 supplies the native item label as a `label` prop. The existing recursive sidebar item override uses that label for visible text, accessible icon/link naming and the collapsed tooltip; existing slot rendering remains supported for the template's current consumers. Commit is a native button, not a navigation link: it keeps the pending-state gate and existing dispatch, remains focusable when its action is unavailable (with `aria-disabled`), and does not close the mobile sidebar or change the current location. Browser acceptance remains pending.

**Refresh after persisted changes, not routine interaction.** `SitePages::loadSections(navigationChanged: true)` dispatches Filament's existing `refresh-sidebar` event once per qualifying reload; Pages create, real order changes, type/template changes, deletion, publication and changed settings use this path. Bulk operations may refresh after at least one successful change even if another selected item was blocked. The Custom Page workspace also dispatches the same event through `reloadWorkspace(navigationChanged: true)` following qualifying component mutations, including creation, deletion or renaming of native editor Pages. Its current call sites are conservative: component creation/deletion and changed edit/convert operations can request a refresh even for a non-embedded component; single-component publication limits that refresh to embedded editor types, while bulk publication uses the changed result. Do not claim that every refresh proves the navigation projection itself changed. Filtering, paging, opening a modal, wholly rejected mutations and unchanged edits must not be used as refresh triggers. The native Sidebar re-queries its one projection; neither refresh path publishes drafts or creates a polling loop, second JavaScript tree or forced full reload. The [public site contract](../public/site.md) owns the independent public menu.

## 3. Page/action control group

The canonical action-group geometry is the pattern used by Gallery/Storage and should be reused by Home/Custom/Journal when applicable.

Structure:

```text
LABEL
Action  Action  Action
```

The small uppercase label sits **above** the buttons, not beside them on the same horizontal line.

Examples:

```text
GALLERY
Settings  Add artwork  Materials  Preview
```

```text
PAGE
Settings  Add component  Preview
```

Home uses its active Gallery, Journal or Custom Page editor and the relevant native task controls. The retired Under Construction/Home component editor is **not** a fourth action-group example or a second button set.

Rules:

- use the shared admin control height;
- use the same label typography as filter/control labels;
- keep button gaps compact and stable;
- preserve action ordering between rows/states;
- if a control cannot legitimately operate in one state, prefer a disabled stable slot when removing it would make the table/action geometry jump.

## 4. Metric strip

Use the shared `x-admin.metrics` / `x-admin.metric` system.

Do not build page-specific metric card CSS unless the metric is genuinely a different visualization.

Rules:

- metrics must be factual and useful for the current workspace;
- six columns are appropriate when six meaningful metrics exist;
- fewer metrics are better than invented filler;
- labels and descriptions must remain compact;
- metric descriptions should be single-line-safe; do not let one tile become taller because its helper text wraps to two lines;
- if overflow is unavoidable, use the shared metric behavior rather than a page-local height patch;
- do not use prose such as “Public behavior” or “Template status” as fake statistics.

### Metric-unit alignment grid

When a workspace has a six-column metric strip, those six columns may also act as the **reference alignment grid** for the controls and ordinary data table below it.

This is an alignment rule, not a demand for six semantic columns everywhere:

- one control/table region may span multiple metric units, for example Search may span two units;
- one metric unit may be subdivided between compact semantic columns, for example `Area | Type` or `Who | When` may each occupy half of one unit;
- several semantic columns may therefore occupy the same number of metric units as a smaller set of wider regions;
- Actions commonly occupy the final one or two metric units according to actual action density; do not reserve two units when a task only needs one;
- starts/ends should align to the metric-unit geometry where practical, but **do not draw vertical borders merely to expose that hidden grid**;
- responsive composition may leave the reference grid at an intentional breakpoint rather than squeezing labels or actions beyond usability.

The point is stable shared geometry while allowing the table schema to follow the task.

### Geometry gate: ruler + real content

For standard toolbars, tables and shared Visual Stages, use the existing shared geometry owner before feature-local CSS.

For toolbars, geometry is **real content minimum + ruler subdivision**: derive the longest legitimate control content including chrome, round that need up to the smallest shared six-unit subdivision that fits, keep Search elastic on the left, keep Actions compact, and keep Selection terminal on the shared checkbox axis. The ruler remains refinable when visible metrics collapse from six to three or two.

For tables, preserve canonical role order and the terminal Selection rail; supportive columns and action labels yield before Selection drifts or horizontal scrolling appears.

For Visual Stages, reuse the shared stage height, pane/divider geometry and semantic Wide/Narrow/Minimal composition before adding feature-local dimensions. A page must not recreate an already-owned stage axis or breakpoint. General's two-pane desktop/mobile split uses the shared `admin-visual-stage--split` divider with a metric-aligned `--admin-stage-divider-axis` and the shared `admin-visual-stage__heading` vertical rail, rather than its own pseudo-divider or top-offset. Its live preview scales the complete device inside the stage viewport, so a small bottom inset is intentional.

A screenshot-specific span, page-local Selection offset, page-local standard-toolbar grid or duplicate shared-stage geometry is a contract violation unless the shared primitive demonstrably cannot represent the task.

### General Appearance: one control family, fixed Stage height

Header uses the shared `AdminPanelControl` for Title and Navigation, including the existing paint controls within each group. Footer uses that same control with independent visibility, width and contact form display choices. All fields retain the General autosave and the existing Live Preview refresh. Footer content reuses the established Legal and Contact settings; no second editor is mounted.

The **Constants** table has expandable Site, Contact, Legal, Links, Texts and Media groups. Empty groups are omitted. Use the shared pagination and Add constant row. The terminal selection column reflects page-wide, group and item selection, including mixed state; only mutable entries can be selected. **Site title** is used by Header and Footer; styling stays in Appearance. The fixed **Favicon** row uses the image-only Storage picker without deleting the chosen file. Copyright Notice is a fixed Texts entry, independent of Legal editions and order. Legal language can be changed inline or through Edit, independently of legal section order and visibility.

**Add constant** supports external/social links, Text, Rich Text, Image and Video. The shared searchable **Insert constant** picker inserts an editable copy, not a new live token: link marks are the ordinary editor links, formatted documents retain their structure, and media uses a canonical Storage asset identity. A linked or unlinked label is an insertion preference, not a change to the actual Footer link. Embedded media is offered only where that editor accepts it. The private form recipient is excluded. Historical live tokens still resolve under their existing publication rules. Existing inserted content does not disappear when an unused preset is deleted.

Comparable plain rows in Constants and the Pages/Custom Page hierarchies derive their baseline from the shared text-row height and vertical inset. Image-led tables retain their larger geometry; multiline content may grow instead of clipping.

General metrics count the full Working constants inventory, independent of filters or pagination. Fixed rows count once even when their values are blank; Legal texts count once per section, not per translation. The total includes Site constants.

The five optional General paints — Global Background, Title color, Menu background, Divider color and Page background — reuse the **same** `AdminPanelControl` disclosure/enable boundary with the existing `AdminColorControl` and Filament fields. Solid shows one inline ColorPicker. Linear/Radial/Conic use the shared **native non-table Filament Repeater**, whose compact rows hold Color and numeric Position, built-in removal and Add color. Two to twelve stops are validated by the single `PublicAppearance` Domain owner; typed degrees/angle picker, optional repeat span and Radial/Conic center/shape are part of that same field family. **Do not restore the retired `x-admin.table` color-stop interface, hidden duplicate inputs, a second palette/dialog or an extra AdminTableRepeater implementation.**

The General Appearance Stage uses one **fixed shared outer height** and a bounded internal scroller for Global/Header/Page/Footer tabs. Disabling a paint, adding/removing stops, switching a tab or changing the Preview device must not expand the Stage or move its toolbar. The former More/Less Space button and dynamic expanded Stage are retired; a legitimate design-wide height change belongs to the single shared Stage token. The [Admin paint-control owner](controls.md#public-appearance-controls) defines persistence, disable/`off:<mode>` semantics and default inheritance; the [responsive General Stage owner](responsive.md#general-appearance-stage-and-live-preview) defines the fixed frame, toolbar/scrollport and common Preview lifecycle. **No independent General-specific table, expanded-height preference or second preview implementation is authorized.** Browser performance and field interaction remain a separate verification step.



Examples of useful facts:

- counts by state/type;
- storage/library size;
- public/eligible source counts;
- newest year/candidate count;
- actual referenced-media counts.

## 5. Search/filter/control row

A normal searchable task surface uses labels above controls and a shared baseline.

Typical grammar:

```text
Search | Type/Status/etc. | Filter | Selection
```

Rules:

- search is live through the shared `x-admin.search-input` primitive with the canonical 300 ms read-only debounce; do not create page-local debounce values or submit/navigate a form from search;
- use one control height across inputs/selects/buttons;
- keep control headings on one line; they must never increase the toolbar height by wrapping, and should ellipsize when a width mistake would otherwise force a second line;
- prefer one-word headings whenever the meaning stays clear: use `Search`, `Area`, `Type`, `Date`, `Time`; do not repeat the current object or row noun in headings such as `Search exhibitions`, `Editorial area` or `Change type` when the surrounding workspace already supplies that context;
- keep object-specific search context in the placeholder/accessible description rather than the visible `Search` heading;
- `Filter`/Reset occupies a stable control group;
- avoid chips or secondary mini-toolbars floating inside the search row;
- avoid multiple visible selection groups for one table hierarchy;
- reset filters explicitly to the neutral state;
- search/filter state should not silently change persisted order;
- where the metric-unit reference grid applies, a wide Search control may deliberately span two metric units while the remaining controls subdivide the remaining units; use semantic width rather than equal-width controls by habit;
- the metric ruler defines shared anchors, not an equal-width mandate for every middle control: when Search and trailing Selection are stable anchors, distribute the space between them by usability, let peer filters share the flexible room fairly, and keep compact utilities such as Reset/View only as wide as their content requires.

## 6. Selection and multi-actions

Use **one visible Selection control per task surface** even when parent and child selections are stored separately internally.

A single selected-items button may expose a capability matrix.

Rules:

- selected count is visible; Dashboard feed keeps it as a separate badge outside the bulk-action trigger so the trigger itself remains icon + label/icon-only while the badge stays on the table checkbox axis;
- when Selection controls an ordinary table or table-like hierarchy, it remains the terminal toolbar group and its circular selected-count badge is centered on the **same horizontal axis** as the trailing select-all and row checkboxes below it; Dashboard feed keeps that count visibly separate from the bulk-action trigger while preserving the same terminal checkbox axis;
- the shared table contract reserves the terminal `--admin-table-selection-width` rail inside the Selection trigger for that badge; do not add page-local margins, padding nudges or duplicate trigger grids that move the badge off the checkbox axis;
- the badge/checkbox axis is a desktop/table invariant until an intentional responsive breakpoint changes the composition; once controls or rows deliberately stack/reflow, exact cross-row pixel alignment may relax;
- visual card/contact-sheet surfaces without one trailing table Selection column, such as Gallery, do not invent a fake column or axis merely to satisfy the table rule;
- invalid actions remain visible but disabled, including empty selections and domain-ineligible mixed states; the [single Tables/Hierarchy action contract](tables.md#action-order) owns the actual selected-state and sort/filter eligibility rules across Gallery, Journal, Pages, Home and Dashboard;
- do not duplicate separate “selected parents” and “selected children” menus in the same toolbar;
- mixed selections must not cause ambiguous mutations;
- destructive bulk actions require the same domain safeguards as row actions;
- selection should be cleared/reprojected after mutations that invalidate positional targets.

## 7. Table grammar

The **[single Admin Table Contract](tables.md)** owns ordinary column roles, semantic action order, Selection position, row typography, alignment, accessible controls and breakpoint-driven fitting. Editorial work uses a table where ordered rows and actual actions benefit from that representation, not a fake card list. Do not restate the same column or action matrix in this UI overview.

## 8. Ranked tables and Position

Ranked task tables expose a readable one-based **Position** when editorial order matters, according to [Position and Add Row](tables.md#position-and-add-row). Applying this convention elsewhere is a scoped feature decision, not authorization to rewrite every table or expose internal sparse position values.

## 9. Drag and ordering

Pages site-tree reordering, Custom Page **Layout-area placement** and Gallery/Journal item ordering are **distinct domain operations** that share the established native Livewire drag primitive and the [Table/Hierarchy contract](tables.md#component-sequences). The Table owner preserves the user-accepted Pages root-before/middle/after and deliberate nesting gestures, empty-child target sizing, root separator and action/selection/keyboard behavior. No second pointer engine, extra drop surface, page-specific state machine or replacement layout is permitted as a shortcut. A backend reorder assertion does not substitute for a real drag/hover/drop review.

## 10. Custom Page component table and Home child hierarchy

The [Table/Hierarchy contract](tables.md#component-sequences) owns Custom Page's current **Position/Drag, Name, Component, Placement, Content, Actions and Selection** grammar and its genuine **Layout-area** child rows. Gallery, Hero Artworks, Blog and Exhibitions embedded templates are **real child Pages in the sidebar**, with dashed connector strokes and a **Name-cell-only** link to each full editor; they are not nested pseudo-pages, additional settings dialogs or extra rows below the component. Contact options are edited within their owning component, while the other active Gallery, Journal and Pages editors retain their own domain semantics. Table/Layout hierarchy and Site Section/Page hierarchy are different domain relationships.

[Public Custom Page presentation](../public/site.md) owns Layout/embedded-module rendering, Image/media presentation, Contact Form width, headings and spacing; the [central structured-component model](../architecture/structured-components.md) distinguishes the current Layout/`page_id` model from dated historical Image-child evidence. A source-level structure or shared table is not itself user acceptance.

## 11. Gallery Hero and other editor consumers

The active Gallery Hero workspace, Journal and Pages editors reuse the established Stage, Table and Control primitives while retaining **their own domain models**. Do not recreate the retired Home component table or make one editor's native drag and bulk-action semantics override another's. [Component sequences](tables.md#component-sequences) owns Custom Page Layout placement and [Notifications](notifications.md#admin-mutation-feedback-integration) requires one meaningful feedback path per persisted mutation, never a false success for no-ops.

## 12. Journal table references

The **[Journal split/fold table contract](tables.md#journals-splitfold-composition)** owns the complete Blog/Exhibitions column and action matrices, distinct calendar versus publication state, essential metadata, five shared Blog action slots, and container-based Wide/Compact/Narrow transitions. Shared table pressure is implemented in `table-contract.css`; the Journal stylesheet only sizes and styles Journal-specific content. There is no second action rail or alternate responsive table policy here.

The **[Admin Dialog contract](dialogs.md#journal-blogexhibitions-edit-actions)** owns Journal Create/Edit modal lifecycle and header actions. Blog uses shared Cover image, Schedule publication, Excerpt, Text, Gallery and Edit-only Override Defaults panels; the Exhibition editor uses the flat shared responsive schema and the [Exhibition editorial contract](../content/exhibitions.md) governs its specific fields and Gallery media table. Neither a tabular Journal row nor this UI overview defines a separate persistence owner.

## 13. Gallery and Storage are accepted style references

Gallery and Storage are currently browser/product accepted and are the primary style references for the admin where their geometry applies.

A worker changing another admin page must inspect their actual current Blade/CSS/shared-primitives at the exact working base instead of approximating them from prose.

Use them as authorities for applicable shared presentation dimensions such as:

- overall workspace/content width;
- page heading placement and typography;
- metric-strip placement and geometry;
- control labels, heights and spacing;
- table/grid header and row treatment;
- action alignment;
- general density, borders and typography.

Their task surfaces remain distinct:

- Gallery is a visual Artwork/contact-sheet workflow;
- Storage is a dense reusable media-library workflow.

Do not turn Custom, Journal, Home, Pages or General into the wrong task model merely for consistency. Reuse the **accepted shell, controls and geometry**, then keep the task-specific surface appropriate to the page.

Do not introduce a competing page-local width, card family, toolbar grammar, table grammar, metric implementation or typography system when the accepted references/shared primitives already solve that dimension.

### Reference conflicts

Two surfaces being current/accepted references does not mean conflicting values are automatically both authoritative for the same shared dimension.

If two relevant reference surfaces use different geometry, tokens or behavior for the **same** shared dimension:

- name the conflict explicitly;
- name the affected dimension, such as control gap, label size, breakpoint or action alignment;
- inspect the shared primitive/theme and current source that may already own that dimension;
- if no unambiguous authority exists, do not standardize that dimension by choosing one reference arbitrarily;
- return the authority decision to the orchestrator/user, then implement against the decided authority.

Do not turn transient pixel values from a current browser pass into a durable rule merely to resolve the conflict.

See [Admin browser workflow](browser-review.md#visual-change-review) for how to translate accepted reference geometry into task assignments and source review.

## 14. Theme and shared-primitive enforcement

The admin theme is an implementation authority, not optional inspiration.

Using `x-admin.workspace` around a page does **not** count as theme compliance if the page then recreates controls, metrics, table geometry, actions, spacing, typography or width with page-local classes.

For shared presentation concerns, reuse the existing theme tokens and Blade primitives first. The default authorities include:

- `resources/css/admin.css` and shared `resources/css/admin/*` modules;
- `--admin-*` tokens;
- `x-admin.workspace`;
- `x-admin.metrics` / `x-admin.metric`;
- `x-admin.section`;
- `x-admin.table`;
- `x-admin.add-row` for persistent bottom-add controls directly below tables/task surfaces;
- `x-admin.toolbar`;
- `x-admin.empty-state`;
- `admin-action` and other existing shared control classes;
- accepted Gallery and Storage implementations for concrete composition examples.

Persistent bottom-add actions directly below tables/task surfaces use `x-admin.add-row`. Do not recreate their plus mark, typography, dimensions, spacing, hover or focus behavior in page-local markup/CSS.

Without an explicit, task-specific reason, the following are source-review failures:

- inline `<style>` blocks inside admin Blade views;
- new page-local CSS variables that duplicate existing `--admin-*` tokens for color, border, spacing, width, control height or typography;
- new page-local control/button/action families that duplicate shared controls;
- new page-local metric card systems;
- new page-local table/header/row systems for ordinary editorial tables when `x-admin.table` and accepted table geometry can be reused;
- page-specific workspace/content widths that diverge from the accepted shell;
- copying shared geometry into `.pages-*`, `.general-*`, `.home-*`, `.journal-*` or similar selectors merely to make one page self-contained;
- large pixel-tuning patches whose only purpose is to imitate geometry that already exists in the theme/reference pages.

Feature-local CSS is allowed for genuinely feature-specific surfaces, for example an artwork contact sheet, media preview, drag affordance unique to a domain surface, or a task-specific visualization. It must not redefine the shared shell around that surface.

If the theme or shared primitive cannot express a needed shared pattern, fix or extend the shared authority deliberately. Do not fork it locally first and promise to centralize later.

Shared component/theme implementation must be reviewed against the [browser and source workflow](browser-review.md#visual-change-review). The central CSS and Blade ownership rules above remain binding.

## 15. Sections, kickers and information hierarchy

Use explicit section titles where a workspace has multiple real task surfaces.

Avoid repeated decorative layers such as:

```text
SELECTION
Current Home artwork
```

when `Current Home artwork` already communicates the section.

Likewise avoid eyebrow/kicker labels on every row/card. Information hierarchy should come from page heading, metric strip, control labels, table headers and section titles.

## 16. Dialogs and overlays

**[Admin Dialogs](dialogs.md)** owns the shared Filament Action modal lifecycle: native backdrop, focus/Escape/X, confirmation semantics, header-action rail, Edit change/save path, widths and responsive content frame. The **framework alone** owns the document scroll lock; the accepted long-/short-page behavior is preserved through the existing version-guarded build patch, never a page-local JavaScript lock. Do not create second dialogs, page-specific transforms, native `wire:confirm` prompts or fixed-width compensations.

The UI-level invariant is **one coherent dialog language** across workspaces: same compact title/action row, measured frame, accessible controls and stable position while conditional fields change. Choose `Small`, `Default` or `Large` by actual task content, not by the owning page. The detailed layout, animation, lifecycle and verification gates belong exclusively to the [Dialog owner](dialogs.md), while fields keep the [Control contract](controls.md).

## 17. Rich Text editor UI

The shared `AdminRichText` uses one editor and the existing Edit mutation boundary across Journal and Custom Pages. Image positioning, captions, inline links, color/spacing, safe output and legacy Markdown conversion are specified **once** in [Editorial Rich Text](../content/rich-text.md). Dialog placement belongs to [Dialogs](dialogs.md); canonical media identity and ALT rules belong to [Media](../media.md). No page-specific editor, nested Action popup or second save path.

## 18. Media picker behavior

Use the shared `MediaAssetSelect` for media selection across Admin consumers. The Storage contact-sheet presentation, **16-first/30-next incremental option pages without a total-results cap**, stable top-layer width and Filament keyboard/selection lifecycle are owned by [Controls](controls.md#rich-text-and-reusable-media-selection). For an editor popup, [Rich Text](../content/rich-text.md#image-media-and-layout) specifies panel close/escape/click-away and the single underlying asset reference. Never preload an unbounded media catalog or introduce a second picker solely for one page.

## 19. Performance as UI quality

A slow first click is a product bug even when local Docker amplifies it.

When browser review reports latency:

1. inspect the actual action path;
2. find repeated queries/preloads/filesystem walks/external calls;
3. separate source cause from local-runtime amplification;
4. make a source-justified fix;
5. do not dismiss the problem as “just Docker”.

Avoid adding caches blindly before identifying what is repeated or unnecessarily eager.

## 20. Empty states

Empty states should be concise and task-oriented.

Good:

```text
No matching exhibitions
Clear filters
```

Avoid paragraphs explaining obvious states.

If the empty state is caused by active filters, distinguish it from a genuinely empty dataset.

## 21. Responsive behavior

The shared [Admin responsive composition](responsive.md) owns accepted Wide/Compact/Narrow/Minimal behavior for selects, the shell, metrics, toolbars, tables, Selection and visual stages. Component pressure is distinct from the viewport and shared implementations stay centralized.

## 22. CSS ownership

The canonical theme entrypoint is `resources/css/admin.css`; feature modules live under `resources/css/admin/`. The admin shell emits **only this one stylesheet entry**. Feature CSS must not also be linked as parallel Vite entries, and JavaScript runtimes must not import presentation CSS that changes initial layout after first paint.

Before adding a selector, determine whether the rule belongs to:

1. a shared token/component;
2. a shared table/control family;
3. a genuinely feature-specific layout.

Do not fix a central geometry problem with multiple page-local pixel patches.

Important current shared/admin modules include:

- `base.css`;
- `primitives.css`;
- `layouts.css`;
- `forms.css`;
- `data-workspace.css`;
- `task-surfaces.css`;
- `table-contract.css`;
- `stage.css`;
- `typography.css`;
- `dialogs.css`;
- `gallery.css`;
- `media.css`;
- `home.css`;
- `general.css`;
- `custom-page.css`;
- `journal.css`.

Important shared Blade primitives include:

- `components/admin/workspace.blade.php`;
- `metrics.blade.php`;
- `metric.blade.php`;
- `section.blade.php`;
- `table.blade.php`;
- `add-row.blade.php`;
- `toolbar.blade.php`;
- `empty-state.blade.php`.

## 23. Browser acceptance and presentation reset

A source review, a running container or passing focused tests is not browser/product acceptance. The accepted Gallery/Storage visual grammar must be tested against the **current built candidate**. Rejected presentations are not durable requirements. The [browser review workflow](browser-review.md#visual-change-review) owns the review and source-cleanup process.

## 24. Browser-review checklist

Use the [cross-workspace inspection checklist](browser-review.md#visual-change-review), not a second page-local checklist.

## 25. Presentation cleanup gate

After user acceptance, remove only **reference-proven obsolete** UI source. Browser acceptance and source-cleanup qualification are distinct steps; follow the [browser workflow](browser-review.md#visual-change-review).

## 26. Shared Visual Stage and semantic icon contract

Large admin visualization/editorial surfaces use one shared outer geometry.

Authorities:

- `resources/css/admin/primitives.css` defines the single `--admin-visual-stage-height` token;
- `resources/css/admin/stage.css` consumes that height and owns shared divider geometry and `--admin-stage-orbit-size`;
- `resources/css/admin/data-workspace.css` owns the stage-to-follow-up rhythm;
- feature modules own only their internal composition.

Rules:

- there is one desktop stage-height authority; do not redeclare the token later in another module; Stage visuals may have a fixed target size but must shrink from their own pane/container bounds, never continuously from viewport-width units such as vw;
- do not make individual stages shorter or taller with page-local height overrides;
- if the accepted global stage should change height, change the shared token once;
- vertical divider top/bottom breathing uses the shared divider inset instead of page-local pixel tuning;
- a page may use a different internal column layout while keeping the same outer height and follow-up rhythm;
- variable Stage content that can exceed its pane must scroll or clip inside that pane; it must not increase the shared Stage height, append a pseudo-section below the Stage, or silently discard meaningful rows merely to fit;
- pane actions/help may use a reserved action rail while variable content remains bounded independently. Storage keeps Media Distribution scrollable inside its own pane and places Refresh / `Free storage` beneath the Capacity visual;
- schema-backed Filament pages use the shared `admin-visual-stage-block` / `admin-visual-stage-followup` mechanism so framework grid gaps do not shift their post-stage separator;
- General may own its internal desktop/mobile matrix divider, but it does not own a separate outer stage height or a compensating post-stage margin.

If a browser pass shows one stage or separator at a different vertical position, first determine whether the shared token/primitive is being bypassed. Do not immediately add a local correction.

The shared [Editorial Editor/Preview Stage contract](responsive.md#editorial-editorpreview-stages-current-source-through-deve1218132) owns split proportions, fixed heading/tab rows, bounded form scrolling with the shared fade and reactive Preview behavior across Gallery, Pages, Custom Pages, Journal and Hero Artwork. Feature styles may compose only their internal controls, not another Stage outer layout.

Shared admin navigation/action semantics use `App\Filament\Support\AdminIcon`. Prefer semantic catalog entries over scattered Heroicon literals for meanings already represented by the catalog, and keep distinct meanings visually distinguishable rather than reusing one glyph for unrelated concepts.

See [Admin browser workflow](browser-review.md) for the direct/worker browser-reconciliation loop around these contracts.

### General Appearance composition ownership

[General paint controls](controls.md#public-appearance-controls) own the five enableable colors, compact native non-table Repeater and persisted mode/parameter validation. [General Stage and Live Preview](responsive.md#general-appearance-stage-and-live-preview) own one fixed outer height and a bounded tab-specific field scrollport; switching paint modes does not turn the Stage into a resizable page section. [Public Appearance](../public/site.md#global-public-appearance-surfaces) owns the same normalized values in protected Preview and committed public CSS. This index does not duplicate their table or sizing rules.

## 27. Administration language and regional display

**Source basis:** selected implementation paths on `dev@74e629274ac28828d9ce9e9c881ab87e7490f2d3`; source/contract review, not newly executed tests or browser acceptance.

The authenticated Filament SPA supports per-user `admin_language` values:
`en` (English) and `de` (Deutsch). This is independent of the same user's
`admin_region` preference (de-DE/en-GB/en-US) for dates and numbers.
Both are managed in Account. The top-right user-badge dropdown retains
its existing Theme → Account → Logout order, with the new Language action
inserted directly after Account. Its label is simply "Language" (or "Sprache"
in German), without displaying the current value. Both entry points update
the same users.admin_language preference.
Changing Language requires a full SPA page reload, because a pre-existing
Livewire/Alpine tree contains already rendered server-side labels.

`SetAdminLocale` is a persistent authenticated admin middleware, including
Livewire updates. Public routes MUST NOT inherit a signed-in editor's language
or region. **General → Settings → Formats** edits the
existing public date, number, time and time-zone settings; the public
language is unchanged (English). **Legal & Contact** owns the public email,
private form recipient, default media copyright notice, and Legal rich text.
A profile link for the public footer may be authored in the Imprint itself.

The default source language for artist-admin UI is English.
Laravel translations live in `lang/de.json` and German validation/auth
messages in `lang/de`. All own visible labels, headings, option labels,
errors, tooltips, navigation, dialogs, and Blade text should use Laravel
translation at **render time**, not be stored translated in canonical
publication/audit data. Where information originates from artist content,
never translate or mutate it.

Filament package translations are used for framework-owned controls.
New artist-facing strings need an English source and German translation
in the same change; do not add a fake placeholder language switch.
Do not rely on APP_LOCALE=de as a substitute for personal preferences,
and do not change public language when an admin changes theirs.

End-to-end review must include new sessions, navigation, action modals,
date/number controls, validation, storage, journal, gallery, custom pages,
general, dashboard and Livewire navigations. The code has not been
browser-accepted simply because translations and middleware exist.
