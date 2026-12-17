# Structured editorial components — Custom Pages and embedded child Pages

**Current source boundary:** Integrated application `dev@430bcd9746a253ce75b577a668c4508b81aed6f8`. The selected class, value and sequence diagrams and interface/test contracts below describe source behavior, not a fresh execution of integrated Dev. The curated [structured component inventory](structured-components.json) lists the current normalized field shapes and restrictions; it is not an executable JSON Schema or physical database catalog. The retired six-type/HomePresentation inventory remains in Git history, not a parallel current model.

## Ownership and identity

The active structured editor is [`CustomPageSetting`](../../app/Models/CustomPageSetting.php). Its `blocks` property is **one ordered flat JSON component document**, validated and normalized by that model when persisted. Every component has its own stable `id` and `published` value; a missing historical publication flag means true. A Layout component owns stable **area IDs** and an area configuration; another component belongs to that Layout by a `layout_area_id` referencing one of those areas. At read/render time [`layoutProjection()`](../../app/Models/CustomPageSetting.php) projects the resulting areas and component children. This is not a second independently stored component tree. Positions are editorial, not identities.

Owned Gallery, Hero Artworks, Blog or Exhibitions components are different: they own **real `SiteSection` child Pages**, referenced by `page_id` and checked against the owning Custom Page and the exact native Page/template type. [`CustomPageComponentPageService`](../../app/Domain/Content/CustomPageComponentPageService.php) uses the existing Gallery/Journal/Hero factories, native Page order service, publication and deletion guards. The Admin sidebar renders those real children with dashed connector strokes; the **Name cell only** links to the child's full canonical editor. No table-local module editor, duplicate mini-settings dialog or second Gallery/Journal persistence owner exists. The ordinary public Page hierarchy still supports one child level. **Component-owned editor Pages are an explicit exception to that public nesting model:** a nested Custom Page may hold its real Gallery/Hero/Journal editor children even when this produces another level in the **Admin sidebar**. `SiteSectionOrderService::attachComponentPage()` is the dedicated creation-time attachment path; `SiteSection::componentOwnerId()` derives ownership from the existing `page_id` references, not a second database flag. Ordinary Pages moves/edits exclude these owned children, and `PublicNavigationService` filters them out of the public menu. This does not authorize ordinary third-level submenus.

The asterisk variants (Gallery*, Hero Artworks*, Blog*, Exhibitions*) appear in New/Add only when a matching native Page exists. A reference persists `reference_page_id` instead of `page_id`; both are mutually exclusive. It renders the existing matching Page through the same native presentation and publication rules, without creating an editor child or changing the source name, state, navigation or content. The local component retains its own Name, placement, heading and publication state. References may target ordinary or component-owned native Pages; a hidden source never renders even when its host is published. Source removal or template conversion is rejected while another saved document references it; remove the link first. Removing the host/component never deletes the referenced source.

The optional creation-only **Copy from Existing Page** selector uses `SiteSectionTemplateContentService` in both Custom Pages and ordinary Pages. It initializes the new native Page with an independent copy of the active template's entries, order and native settings, preserving editorial states and existing Storage media references. It does not copy Page identity, hierarchy or publication state, migration provenance, artwork analytics identity or historical Journal slugs. Hero configuration copies its source selection and settings without duplicating external Gallery artworks. Copying is transactional, rejects mismatched sources, and is not a permanent source relation or a merge into existing content.

## Application class structure

The selected UML class view describes actual application classes and their responsibilities at `dev@430bcd97`. It is not the physical SQL entity-relationship model. Association multiplicities below describe the application's usable object/relationship contract: a Page may have no parent or one parent and may have children, and a Page may have one Custom Page settings record when appropriate. The valid Custom Page editor requires its settings. Historical/missing records and actual database uniqueness, optionality and cascades must be assessed separately in [Schema evolution](schema-evolution.md#physical-schema-and-er-qualification). No fictional subclasses named GalleryPage, LayoutComponent or BlogPage are needed: the Page is a typed SiteSection and component values are JSON records.

```mermaid
classDiagram
  direction TB
  class SiteSection {
    +nodeType() SiteSectionType
    +isHome() bool
    +canContainSitePages() bool
    +parent() BelongsTo
    +children() HasMany
    +customPageSetting() HasOne
    +componentOwnerId() nullable_int
  }
  class SiteSectionType {
    <<enumeration>>
    Gallery
    Journal
    CustomPage
    NavigationNode
  }
  class CustomPageSetting {
    +siteSection() BelongsTo
    +components() array
    +componentPageIds() array
    +componentIndex(id) nullable_int
    +normalizedBlocks() array
    +assertEditableComponents() void
    +visibleComponents(blocks, editorDraftIndex) Generator
    +assertReadyForPublic() void
    +layoutProjection(blocks) array
  }
  class CustomPageEditorialService {
    +addBlock(settings, block, placement) bool
    +updateBlock(settings, index, expectedType, block, expectedBlock, placement) bool
    +placeLayoutComponent(settings, componentId, position, destination) bool
    +deleteBlocks(settings, targets) bool
  }
  class CustomPageComponentPageService {
    +create(owner, type, name) SiteSection
    +resolve(owner, block, required) nullable_SiteSection
    +rename(owner, block) void
    +synchronize(owner, block) void
    +delete(owner, block) void
  }
  class SiteSectionOrderService {
    +moveTo(section, parentSectionId, position) bool
    +attachComponentPage(section, owner) bool
  }
  class CustomPageEmbeddedContent {
    +assertValid(block, public, owner) nullable_SiteSection
    +presentation(block, owner) nullable_array
    +presentations(blocks, editorDraftIndex, owner) array
  }
  SiteSection "0..1" -- "0..*" SiteSection : parent / children
  SiteSection "1" -- "0..1" CustomPageSetting : settings
  SiteSection ..> SiteSectionType : typed identity
  CustomPageEditorialService ..> CustomPageSetting : lock and persist
  CustomPageEditorialService ..> CustomPageComponentPageService : native child lifecycle
  CustomPageComponentPageService ..> SiteSection : resolve typed child
  CustomPageComponentPageService ..> SiteSectionOrderService : attach new editor
  SiteSectionOrderService ..> SiteSection : locked placement
  CustomPageEmbeddedContent ..> CustomPageComponentPageService : validate and resolve
  CustomPageEmbeddedContent ..> CustomPageSetting : visibility projection
```

Signatures are selected and abbreviated for readability; the linked PHP classes remain the exact interface authorities. Association lines are application relationships, dashed arrows are observed service dependencies, not inheritance or SQL foreign keys.

### Component document structure

The separate value-structure diagram explains composition in the ordered JSON document. The `record` nodes are conceptual data shapes, not PHP classes or SQL tables. Each component is held exactly once in the flat list. Layout areas are contained in Layout records; the optional placement reference selects one area without physically nesting the component record inside that area. The embedded Page remains a real independent SiteSection identity, not a component record nested in JSON.

```mermaid
classDiagram
  direction TB
  class CustomPageSetting
  class ComponentRecord {
    <<record>>
    id
    type
    published
    layout_area_id
  }
  class LayoutAreaRecord {
    <<record>>
    id
    border
  }
  class SiteSection
  class MediaAsset
  class ContactOptionRecord {
    <<record>>
    type
    published
  }
  CustomPageSetting "1" *-- "0..*" ComponentRecord : ordered blocks
  ComponentRecord "1" *-- "0..*" LayoutAreaRecord : areas if Layout
  ComponentRecord "0..*" --> "0..1" LayoutAreaRecord : layout_area_id
  ComponentRecord "0..*" --> "0..1" SiteSection : owned page_id or reference_page_id
  ComponentRecord "0..*" --> "0..1" MediaAsset : media_asset_id if media
  ComponentRecord "1" *-- "0..2" ContactOptionRecord : children if Contact
```

The retired `legal_disclaimer` type remains valid in stored documents for
readback, publication history and explicit deletion. It is not a creatable
or convertible editor type. Contact retains a single form child; former
public-email and social children are not restored into current documents.

These are bounds of the JSON shape, not database constraints or permission to share one embedded editor among components. Layout has a nonempty validated area grid; complete embedded types require a matching native Page, either an owned child or an explicit non-owning reference; retained unavailable legacy references are allowed only for cleanup. Media types require the appropriate asset/preview for publication. The type-specific rules below constrain the optional fields.

## Current component types

`CustomPageSetting::COMPONENT_TYPES` is the authoritative current allowlist. It contains **eleven** values; do not describe the retired six-type Image-child/List/Divider model as current.

| Type | Current persisted data and boundaries |
| --- | --- |
| `image` | `media_asset_id`, decoration flag, optional `image_alignment` (`left`, `center`, `right`) and `image_scale_percent` (25–200; 100 is implicit). Required image thumbnail and ALT when public and informative; no nested `children` payload. |
| `video` | Same canonical media identity/presentation family, optional `video_controls_enabled` (default on). Supported-video MIME must match the MediaAsset. The same 25–200% image/media sizing rule applies. |
| `text` | Rich `body` validated/rendered through the one [`SafeRichTextRenderer`](../../app/Domain/Content/SafeRichTextRenderer.php), without a separate editor or storage. |
| `layout` | Stable `id`, optional `name`, 1–4 `columns`, 1–12 `rows`, `layout_mode` (`rows` or `columns`), gap (`none/small/medium/large`), column layout/widths, and an ordered `areas` list of stable IDs with optional borders. `columns` mode requires one row; new Layouts remain top level. |
| `empty_space` | A normal positionable, publishable component with optional Name and **no heading or media**. Its single vertical `height` uses integer `px` (1–2000) or `vh` (1–100), default **80 px**; `CustomPageSetting::emptySpaceDimensions()` normalizes native Filament integral numeric values (including an integral finite float), but rejects fractional, null or out-of-range explicit values rather than silently replacing them with defaults. No separate Spacer model, child rows or alternative layout store. |
| `gallery`, `hero_artworks` | `page_id` of an owned child or `reference_page_id` of an existing matching Gallery/Hero Page; uses native settings and media. |
| `blog`, `exhibitions` | `page_id` of an owned child or `reference_page_id` of an existing matching Journal Page; uses its native editor and rendering. |
| `contact` | `children[]` of at most one each of `public_email` and `contact_form`; these are form options within **one Contact component**, not independent SiteSections or table child rows. |
| `legal_disclaimer` | Single permitted occurrence per Custom Page, uses the canonical General legal content rather than copied per-block text. |

For native child renames, the title is limited to 160 characters and the optional navigation label to 120. `SiteSection::defaultNavigationLabel()` returns null for a longer title, so a derived default falls back to the full title instead of storing an oversized label. Explicit distinct navigation labels are preserved by the existing rename boundary. A component can carry its editor Name and heading presentation overrides without creating another Heading or Text component; `empty_space`, `layout` and `legal_disclaimer` deliberately have no component heading override. Old `title` values can be read into the current Name when normalizing; renaming an embedded component updates its own Page title but **does not silently change its stable slug**. An Image or Video has its own media asset reference; removing or moving a component is not permission to delete the canonical original.

## Layout validation and public projection

Independent columns reuse the actual responsive Layout grid and its authored areas, widths, borders, gaps and source order. Within each grid row, shorter areas are measured at their original track width and laid out first. Later areas may reclaim contiguous finished neighbouring tracks on either side. Native float exclusions reserve the earlier content and its gap; the browser wraps text lines and sizes native items within the remaining interval. The projection preserves an occupied-track envelope conservatively through the measured content bottom, so a later stream cannot cross active neighbouring content. A single page-scoped initializer observes geometry changes, coalesces them into a frame, and disposes with the existing public page lifecycle. It does not poll, clone content, persist measured geometry or calculate individual line/entry positions. One-column rows and aligned arrangements keep their normal grid. The existing renderer marks structural streams and indivisible units; native Gallery cards, Blog and Exhibition entries, Hero, media, Contact and Legal sections retain their own rendering. Plain rich text flows line by line; rich text containing its own media or tables remains a local formatting unit to preserve authored floats. Open Exhibition entries use their normal responsive width at their current position rather than forcibly clearing other areas. Without scripting, the authored grid remains available.

Every Layout area ID and component ID must be unique, well-formed and stable. Normalized identity uses the 8–64 character alphanumeric/hyphen pattern; names are limited to 160 characters. Optional `layout_divider_before` and area `border` use `none`, `thin`, `subtle`, `strong` or `dotted`. Explicit `column_widths` contains one integer percentage per column, each 5–100, totaling 100 for multiple columns. A one-column Layout may be narrower than 100%. The linked inventory distinguishes normalized field presence from publication and ancestry requirements. The number of areas must equal `columns × rows`; resizing preserves surviving area identities and refuses to discard an area still used by a component. An ordinary content component has at most one `layout_area_id`. New Layouts may not be nested inside Layouts, though a previously persisted nested Layout relationship is preserved exactly during legacy validation/restore until explicitly flattened; the validator rejects cycles. A published component inside an unpublished Layout does not become public merely because its own `published` flag is true.

The Admin table has one **Position + Drag | Name | Component | Placement | Content | Actions | Selection** grammar. Empty Space participates in the same canonical ordering, Layout placement, component publication and deletion boundaries as other ordinary non-Layout blocks. Its `Content` cell summarizes the numeric height and unit rather than duplicating the type label. New/Edit places Name and Placement together, then Component and Separator above; Empty Space keeps Height and Unit together; Unit has the shared on-demand Help bulb explaining fixed CSS pixels versus viewport-relative height. Stage selection uses the existing draft/Preview pathway, not a second spacing editor. Layout components expose receiving groups; their actual component children are regular rows in that Layout group. The `Placement` select has an **explicit `root` = Full width** choice, plus **Before Layout (full width)**, **Inside Layout: Area N**, and **After Layout (full width)** for each existing Layout. The stored document remains one ordered flat list: `root` means no persisted area reference, and before/after changes list order via the same domain helper instead of fabricating an area. The table select remains visible but disabled when only Full width exists; the Layout canvas action is disabled until at least one Layout exists. The separate Layout canvas dialog reorders existing components across valid root/area targets only; it has no additional Layout creation action or in-canvas settings inspector. The linked Gallery and Journal component `Content` cells show native Artwork/Post/Exhibition counts; Hero Artworks reports its native source-selection mode, not a redundant component type label. Owned embedded templates remain one row; their real Page is independently navigable in the Admin sidebar. Non-owning references remain one row with an asterisk type label and source title/state; no extra sidebar child is created. The [Admin Table/Hierarchy contract](../admin/tables.md#component-sequences) owns the current drag/selection/action semantics and the [Public website contract](../public/site.md#custom-pages-cv-and-contact) owns rendering geometry.

`CustomPageSetting::componentVisibleInPresentation()` applies the same saved component visibility rules in Preview and Public. At `dev@56b4afb8`, `visibleComponents(blocks, editorDraftIndex)` traverses the existing Layout projection, skips invisible branches and yields visible nodes with their root indices. Embedded Page presentations and Contact preflight share this traversal; Contact does not pass a private Stage draft index. This aligns ancestor visibility without changing the saved flat document or duplicating the renderer. For Empty Space, the public Layout/component renderer emits only an `aria-hidden` blank vertical block sized by a nonce-protected, dimension-specific CSS class; the selected protected Stage draft may add a non-sizing dashed outline, but Public and ordinary Preview show no line, placeholder text or painted surface. This is vertical space within the current component flow, not an extra page margin or a second layout algorithm. The **protected Stage editor** may additionally expose its particular unsaved draft and enclosing Layout for local review, but this does not change publication state. Its private Preview applies the same pure `CustomPageEditorialService::placeRelativeToLayout()` ordering as a saved edit, and checks the **selected component's stable ID as well as type and original index** before substituting the draft. A removed Layout/area is not interpreted as a request to preview Full width: the invalid preview placement falls back to the saved document without committing the stale draft. If the last Layout disappears, only the *New* Stage draft defaults back to `root`; independently edited Selected drafts retain their conflict boundary instead of being silently rewritten. Public eligibility validates canonical media and true child Page publication; [`CustomPageEmbeddedContent`](../../app/Domain/Content/CustomPageEmbeddedContent.php) reads the linked owned or explicitly referenced matching Page through native Gallery/Journal/Hero presenters. A published host does not override an unpublished referenced source. Stored Working state, published state, History and Preview require their own [Publication](publication.md) boundaries.

## Editorial transaction and interface contracts

Source basis: [CustomPageEditorialService](../../app/Domain/Content/CustomPageEditorialService.php), [CustomPageComponentPageService](../../app/Domain/Content/CustomPageComponentPageService.php), [SiteSectionOrderService](../../app/Domain/Content/SiteSectionOrderService.php) and [CustomPageEmbeddedContent](../../app/Domain/Content/CustomPageEmbeddedContent.php), checked at `dev@430bcd97`. These contracts describe Working mutations; only a separate Commit may change LIVE.

### Create an embedded native editor

```mermaid
sequenceDiagram
  participant UI as Authorized editor
  participant E as CustomPageEditorialService
  participant S as CustomPageSetting / database
  participant P as CustomPageComponentPageService
  participant F as Native Gallery / SiteSection factory
  participant O as SiteSectionOrderService
  participant A as AdminAuditService
  UI->>E: addBlock(settings, block, placement)
  E->>S: Begin transaction; lock settings; read blocks
  alt Unsupported type or supplied page_id/module_id
    E-->>UI: Validation exception; rollback
  else New complete template component
    E->>P: create(owner, type, name)
    P->>F: Create hidden native Page and required settings
    F-->>P: New SiteSection
    P->>O: attachComponentPage(page, owner)
    O->>S: Lock and validate Page / sibling groups; persist placement
    O->>A: Record navigation order
    P-->>E: Refreshed SiteSection
    E->>E: Add page_id; append / place block
    E->>S: Normalize and validate full document; save if changed
    E->>A: Record changed component document
    E->>P: synchronize(owner, block)
    P->>S: Update child publication state if needed
    alt All operations succeed
      E->>S: Commit Working transaction
      E-->>UI: Changed result
    else Validation, write or audit fails
      E->>S: Roll back Working transaction
      E-->>UI: Error
    end
  end
```

The sequence is a selected successful/error path for an embedded addition; ordinary value components omit the native Page creation/synchronization calls. The audit calls shown are not a complete event count: native factories and publication services retain their own audit behavior. Attachment is a restricted creation-time operation for a hidden, root Gallery/Journal editor, not general permission to attach existing pages or bypass ordinary nesting restrictions. The canonical owned `page_id` is assigned by the service, never accepted from a new component form. A reference instead submits the validated `reference_page_id` and does not execute the factory, attachment or child synchronization steps. A copy choice executes only during creation of an owned Page.

### Mutation and read invariants

| Interface / stable identity | Preconditions and rejection | Result / postcondition |
| --- | --- | --- |
| `addBlock(settings, block, placement, copyFromPageId)` | Existing settings locked; supported, non-retired type; owned creation rejects supplied `page_id` or `module_id`; references validate and lock the matching source; valid placement. | Append/position a normalized component with stable ID; create, optionally copy, attach and synchronize an owned child in the same transaction, or persist the non-owning reference without source mutation. |
| `updateBlock(settings, index, expectedType, block, expectedBlock, placement)` | Resolve numeric index or stable ID on locked current settings; expected type and optional expected payload must match; retain existing ID; owned Page identity cannot be reassigned; a reference may select another matching source but cannot become an owned Page implicitly; validate area and content. Unavailable embedded reference allows only exact existing payload with explicit unpublish. | Persist normalized document, update only actually changed child name/publication; unchanged document returns false without component audit. |
| `placeRelativeToLayout(blocks, index, placement)` | Existing non-Layout target component; valid `before:<layout-id>` / `after:<layout-id>` with actual Layout. | Pure list transformation: remove area assignment and reinsert next to Layout, preserving identity. No database or audit side effect. |
| `placeLayoutComponent(settings, componentId, position, destination)` | Stable 8–64 character alphanumeric/hyphen component ID; resolve against the locked document, not a row index. Destination is `root`, an existing area ID, `layout:<id>`, or `before:<id>` / `after:<id>`; Layouts cannot be newly nested. | Reorder the same record; a Layout-level receiving group maps the insertion seam to an area, and a direct area receiver preserves its explicit ID. Clamp position to the actual sibling range; compare normalized document fingerprints, persist/audit only on change. Reject a missing component or target. |
| `deleteBlocks(settings, targets)` | Lock settings, resolve all targets, require every selected component to be unpublished, and validate remaining Layout dependencies before deletion; embedded native guards forbid removal of populated Gallery/Journal. | Empty target set returns false; otherwise remove selected components and eligible owned pages atomically. An obsolete reference must be explicitly unpublished before deletion; optional child resolution prevents deletion of unrelated Pages. Failure rolls back the full selection. |
| `moveTo(section, parentSectionId, position)` | Nonnegative index, current actor, locked identities; Home fixed first; Group Node root-only, no self-parent, invalid depth or ordinary-children nesting; owned editor cannot move independently. | Rewrite canonical sibling groups and record changed order; no-op returns false. Ordinary position excludes embedded editor identities. |
| `resolve(owner, block, required)` | Supported embedded type, positive integer Page ID, exact owner parent and type/template. | Return matching SiteSection; missing/invalid identity returns null only for optional lookup, otherwise validation error. Unsupported component type remains an error. |
| `visibleComponents(blocks, editorDraftIndex = null)` | Project the ordered document; evaluate each ancestor Layout and node; only protected Stage callers may provide the current draft index. | Yield visible projected nodes; do not mutate publication or expose a hidden branch on ordinary Public/Preview. |
| `presentation(block, owner)` | Validation requires a real matching published child; caller's visibility projection checks component/ancestor Layout eligibility. | Reuse validated Page and its native renderer; validation failure returns null, never arbitrary unrelated content. Does not publish or mutate. |

Deletion is a single transaction over the entire component selection; ordinary Pages bulk deletion instead uses per-root transactions. Whole-Page deletion traverses every descendant before its parent, discards outgoing reference components of Pages being deleted inside that transaction, and preserves external references by blocking source deletion. Existing populated Gallery/Journal and publication guards still apply; a blocked descendant rolls back the complete root, including outgoing-link removal. See [dialog cascade semantics](../admin/dialogs.md#confirm). Authorization at the mounted Admin action remains separate from the persistence/identity checks; requiring an audit actor is not a substitute for authorization.

Changed-document persistence now validates the normalized document through the existing model `saving` hook, instead of validating it twice. The unchanged-document branch explicitly calls `assertEditableComponents()` because no save event runs. Publication readiness remains a distinct gate. See the [performance contract](../admin/performance.md#site-navigation-and-pages).

### Requirement-to-test traceability

These are existing authored checks at the cited Dev SHA. The matrix locates concrete requirements and exact test cases; it neither introduces a second test suite nor claims execution or complete coverage. Testing owns actual runs and missing regression coverage.

| Invariant | Existing test file and case (exact title) |
| --- | --- |
| Stable mounted editor and concurrent-edit rejection | [CustomPageComponentEditingTest](../../tests/Feature/Admin/Pages/CustomPageComponentEditingTest.php): `keeps a changed component safe from a stale mounted editor` |
| Permission rejection, no mutation on error | Same file: `rejects Custom Page component requests after administrative access is lost`; `rejects an invalid image replacement at the mounted field without mutation or false success` |
| Shared ancestor visibility / global Contact endpoint | [ContactWorkflowTest](../../tests/Feature/Public/Contact/ContactWorkflowTest.php): `uses Committed ancestor Layout visibility for Contact submissions and restores eligibility when republished`; `keeps the global Contact endpoint available when a different published form is eligible`; native Home case |
| Changed/no-op validation | [CustomPageComponentsTest](../../tests/Integration/Content/CustomPageComponentsTest.php): `validates changed component edits and keeps unchanged edits silent` |
| No-op silence and transaction rollback | [CustomPageComponentEditingTest](../../tests/Feature/Admin/Pages/CustomPageComponentEditingTest.php): `saves a component once refreshes its projection and repeats without audit or feedback`; `rolls back content and Layout assignment together when auditing fails` |
| Flat document and valid Layout references | [CustomPageComponentsTest](../../tests/Integration/Content/CustomPageComponentsTest.php): `rejects invalid Layout membership and cyclic nesting without changing the saved document`; `moves components between Layout areas without changing unrelated content` |
| Stable-ID sorting, no-op and rollback | [CustomPageOrderingTest](../../tests/Feature/Admin/Pages/CustomPageOrderingTest.php): `moves a component into and out of a Layout area without losing content`; `allows table sorting only for an unfiltered complete component sequence`; `rejects invalid drag targets without partial changes or success feedback` (includes retired index:type, missing component and invalid destination); `rolls back a reordered component sequence if its audit fails` |
| Native Page creation, stable rename, publication and foreign-reference rejection | [CustomPageComponentsTest](../../tests/Integration/Content/CustomPageComponentsTest.php): `creates an owned native child page for every embedded complete template and refuses foreign reassignment` (four-template dataset); [CustomPageRoutingTest](../../tests/Feature/Admin/Pages/CustomPageRoutingTest.php): `excludes all embedded page types from navigation even when their owner is hidden` |
| Safe deletion and conversion | [CustomPageComponentsTest](../../tests/Integration/Content/CustomPageComponentsTest.php): `refuses to delete an embedded Gallery while it still owns an Artwork and permits explicit safe removal`; [CustomPageComponentEditingTest](../../tests/Feature/Admin/Pages/CustomPageComponentEditingTest.php): `allows explicit cleanup of a stored obsolete component without deleting a borrowed native Page`; `shows stored Legal Disclaimer as delete-only and rejects adding or converting to it` |
| Ordinary hierarchy and Home protection | [PageHierarchyTest](../../tests/Feature/Admin/Pages/PageHierarchyTest.php): `rejects self parenting level three and nesting a page that already has children`; `keeps Home fixed at the top level and preserves its publication delete and conversion guards`; `rolls back both hierarchy groups when cross-parent sorting cannot record its audit` |
| Client snapshot fails closed | [CustomPageListingTest](../../tests/Feature/Admin/Pages/CustomPageListingTest.php): `rejects invalid hydrated component rows instead of rebuilding them` |

The integrated [native page-ordering browser suite](../../tests/browser/e2e/admin/page-ordering.spec.mjs) also contains `Custom Page native table drag enters empty Layouts, transfers the final child and preserves its identity`. The four native factories and populated Gallery deletion now have explicit Integration coverage; that does not prove all Journal/ancestry/concurrency cases or multi-depth sidebar geometry. See the existing [browser qualification contract](../admin/browser-review.md#focused-shared-dialog-hierarchy-and-editorial-acceptance-coverage) for the distinction between accepted Testing source, runtime evidence and remaining artist acceptance.

## Historical content compatibility — not a second live model

[`HistoricalCustomPageBlockCanonicalizer`](../../app/Domain/Content/HistoricalCustomPageBlockCanonicalizer.php) is restricted to database migration and checkpoint restore. It converts old `grid` to `layout`, old `divider` into an area border in a one-cell Layout, and old decorative `image.children[]` / video children into a two-area Layout containing the original media and the former child content. Empty child lists do not create an extra Layout. It also distinguishes historical video media by actual MIME and translates earlier Contact flags into canonical Contact child options while discarding retired profile selections. Deterministic legacy IDs are assigned at the historical boundary, not on normal reads or reorders, because Working/Committed and restored checkpoints must agree.

An obsolete `module_id` without a real `page_id` is **not** an active complete component Page: current model validation rejects editing it until a legitimate migration/association occurs. The historical `CustomPageModule` relationship is retained only for persisted data/restore compatibility, **not** as an alternative module store. Former `HomePresentationSetting`, Home components, `ComponentListEditor`, Image-child actions and older JSON List/Divider component types are not current source owners. Do not revive them as compatibility UI simply because an old architecture diagram referred to them.

## Safety and verification boundary

Canonical media access and cleanup follow [Media](../media.md). A Layout edit must not lose stable area references; selection and reordering must not target a different component after a concurrent reorder; Page publication and child deletion must not bypass native guards or orphan populated Galleries/Journals. The source has a single current row projection/hydration contract: `CustomPageWorkspaceLifecycle::hydrate()` checks each hydrated component row for the actual required table keys and a `content` map containing `primary`, `secondary` and `meta`. A malformed or obsolete client snapshot now **fails closed with HTTP 409** (`Editor state is invalid. Reload the workspace.`) **before positional mutation targets are interpreted**. It is not automatically rebuilt from the server or accepted through compatibility fields such as retired `embedded_children`/`module_id`. This does not substitute for the existing component identity/concurrent-edit guards. The new focused feature regression was authored on `dev`, not executed in this Docs review. On an authorized isolated environment, verify Create → real sidebar child → Name link → full editor → independent edit/rename → Layout placement → Preview/Public → publish/unpublish/delete safeguards. **No runtime/database/browser verification was performed in this Docs review.**
