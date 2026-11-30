# Structured editorial components — Custom Pages and embedded child Pages

**Current source boundary:** Custom Page ownership, Layout dialog and Pages/navigation were reconciled against `dev@c7625993401e585e7074844955685bb7573e4187` (30 November 2026); the hydrated editor row contract was additionally reviewed at `dev@4af5ca5cd530423bc3e546388dea28604fccfd1a`. Source inspection describes implementation, **not** a successful migration, browser test, published-Page review or Production acceptance. The old generated [`structured-components.json`](structured-components.json) is a pinned historical inventory, **not** today's executable schema and must not be silently relabeled without regeneration.

## Ownership and identity

The active structured editor is [`CustomPageSetting`](../../app/Models/CustomPageSetting.php). Its `blocks` property is **one ordered flat JSON component document**, validated and normalized by that model when persisted. Every component has its own stable `id` and `published` value; a missing historical publication flag means true. A Layout component owns stable **area IDs** and an area configuration; another component belongs to that Layout by a `layout_area_id` referencing one of those areas. At read/render time [`layoutProjection()`](../../app/Models/CustomPageSetting.php) projects the resulting areas and component children. This is not a second independently stored component tree. Positions are editorial, not identities.

Complete Gallery, Hero Artworks, Blog or Exhibitions components are different: they own **real `SiteSection` child Pages**, referenced by `page_id` and checked against the owning Custom Page and the exact native Page/template type. [`CustomPageComponentPageService`](../../app/Domain/Content/CustomPageComponentPageService.php) uses the existing Gallery/Journal/Hero factories, native Page order service, publication and deletion guards. The Admin sidebar renders those real children with dashed connector strokes; the **Name cell only** links to the child's full canonical editor. No table-local module editor, duplicate mini-settings dialog or second Gallery/Journal persistence owner exists. The ordinary public Page hierarchy still supports one child level. **Component-owned editor Pages are an explicit exception to that public nesting model:** a nested Custom Page may hold its real Gallery/Hero/Journal editor children even when this produces another level in the **Admin sidebar**. `SiteSectionOrderService::attachComponentPage()` is the dedicated creation-time attachment path; `SiteSection::componentOwnerId()` derives ownership from the existing `page_id` references, not a second database flag. Ordinary Pages moves/edits exclude these owned children, and `PublicNavigationService` filters them out of the public menu. This does not authorize ordinary third-level submenus.

```mermaid
flowchart TD
  Page["Custom SiteSection"] --> Setting["CustomPageSetting.blocks: ordered JSON"]
  Setting --> Layout["Layout: id, areas with stable IDs"]
  Setting --> Component["Image / Video / Text / Contact / Legal"]
  Component -->|"layout_area_id"| Layout
  Setting --> Embedded["Gallery / Hero / Blog / Exhibitions"]
  Embedded -->|"page_id"| Child["Real child SiteSection + native editor"]
  Component -->|"media_asset_id when media"| Media["Canonical MediaAsset"]
  Component -->|"contact.children when contact"| Contact["Email / Social / Form choices"]
```

## Current component types

`CustomPageSetting::COMPONENT_TYPES` is the authoritative current allowlist. It contains **ten** values; do not describe the retired six-type Image-child/List/Divider model as current.

| Type | Current persisted data and boundaries |
| --- | --- |
| `image` | `media_asset_id`, decoration flag, optional `image_alignment` (`left`, `center`, `right`) and `image_scale_percent` (25–200; 100 is implicit). Required image thumbnail and ALT when public and informative; no nested `children` payload. |
| `video` | Same canonical media identity/presentation family, optional `video_controls_enabled` (default on). Supported-video MIME must match the MediaAsset. The same 25–200% image/media sizing rule applies. |
| `text` | Rich `body` validated/rendered through the one [`SafeRichTextRenderer`](../../app/Domain/Content/SafeRichTextRenderer.php), without a separate editor or storage. |
| `layout` | Stable `id`, optional `name`, 1–4 `columns`, 1–12 `rows`, `layout_mode` (`rows` or `columns`), gap (`none/small/medium/large`), column layout/widths, and an ordered `areas` list of stable IDs with optional borders. `columns` mode requires one row; new Layouts remain top level. |
| `gallery`, `hero_artworks` | `page_id` of a real, type/template-matched child Gallery or Hero Page; uses the existing native Gallery/Hero settings and media. |
| `blog`, `exhibitions` | `page_id` of a real, type/template-matched Journal child Page; uses its full native Blog or Exhibitions editor and rendering. |
| `contact` | `children[]` of at most one each of `public_email`, `social_links` (validated selected platforms) and `contact_form`; these are form options within **one Contact component**, not independent SiteSections or table child rows. |
| `legal_disclaimer` | Single permitted occurrence per Custom Page, uses the canonical General legal content rather than copied per-block text. |

A component can carry its editor Name and heading presentation overrides without creating another Heading or Text component. Old `title` values can be read into the current Name when normalizing; renaming an embedded component updates its own Page title but **does not silently change its stable slug**. An Image or Video has its own media asset reference; removing or moving a component is not permission to delete the canonical original.

## Layout validation and public projection

Every Layout area ID and component ID must be unique, well-formed and stable. The number of areas must equal `columns × rows`; resizing preserves surviving area identities and refuses to discard an area still used by a component. An ordinary content component has at most one `layout_area_id`. New Layouts may not be nested inside Layouts, though a previously persisted nested Layout relationship is preserved exactly during legacy validation/restore until explicitly flattened; the validator rejects cycles. A published component inside an unpublished Layout does not become public merely because its own `published` flag is true.

The Admin table has one **Position + Drag | Name | Component | Placement | Content | Actions | Selection** grammar. Layout components expose receiving groups; their actual component children are regular rows in that Layout group. The `Placement` choice is Full width or a real existing area. The separate Layout canvas dialog reorders existing components across valid root/area targets only; it has no additional Layout creation action or in-canvas settings inspector. The linked Gallery and Journal component `Content` cells show native Artwork/Post/Exhibition counts; Hero Artworks reports its native source-selection mode, not a redundant component type label. Full embedded template components remain one row; their real Page is independently navigable in the Admin sidebar. The [Admin Table/Hierarchy contract](../admin/tables.md#component-sequences) owns the current drag/selection/action semantics and the [Public website contract](../public/site.md#custom-pages-cv-and-contact) owns rendering geometry.

`CustomPageSetting::componentVisibleInPresentation()` applies the same saved component visibility rules in Preview and Public. The **protected Stage editor** may additionally expose its particular unsaved draft and enclosing Layout for local review, but this does not change publication state. Public eligibility validates canonical media and true child Page publication; [`CustomPageEmbeddedContent`](../../app/Domain/Content/CustomPageEmbeddedContent.php) reads the linked Page through native Gallery/Journal/Hero presenters and never borrows arbitrary unrelated Page content. Stored Working state, published state, History and Preview require their own [Publication](publication.md) boundaries.

## Historical content compatibility — not a second live model

[`HistoricalCustomPageBlockCanonicalizer`](../../app/Domain/Content/HistoricalCustomPageBlockCanonicalizer.php) is restricted to database migration and checkpoint restore. It converts old `grid` to `layout`, old `divider` into an area border in a one-cell Layout, and old decorative `image.children[]` / video children into a two-area Layout containing the original media and the former child content. Empty child lists do not create an extra Layout. It also distinguishes historical video media by actual MIME and translates earlier Contact flags into canonical Contact child options. Deterministic legacy IDs are assigned at the historical boundary, not on normal reads or reorders, because Working/Committed and restored checkpoints must agree.

An obsolete `module_id` without a real `page_id` is **not** an active complete component Page: current model validation rejects editing it until a legitimate migration/association occurs. The historical `CustomPageModule` relationship is retained only for persisted data/restore compatibility, **not** as an alternative module store. Former `HomePresentationSetting`, Home components, `ComponentListEditor`, Image-child actions and older JSON List/Divider component types are not current source owners. Do not revive them as compatibility UI simply because an old architecture diagram referred to them.

## Safety and verification boundary

Canonical media access and cleanup follow [Media](../media.md). A Layout edit must not lose stable area references; selection and reordering must not target a different component after a concurrent reorder; Page publication and child deletion must not bypass native guards or orphan populated Galleries/Journals. The source has a single current row projection/hydration contract: `CustomPageWorkspaceLifecycle::hydrate()` checks each hydrated component row for the actual required table keys and a `content` map containing `primary`, `secondary` and `meta`. A malformed or obsolete client snapshot now **fails closed with HTTP 409** (`Editor state is invalid. Reload the workspace.`) **before positional mutation targets are interpreted**. It is not automatically rebuilt from the server or accepted through compatibility fields such as retired `embedded_children`/`module_id`. This does not substitute for the existing component identity/concurrent-edit guards. The new focused feature regression was authored on `dev`, not executed in this Docs review. On an authorized isolated environment, verify Create → real sidebar child → Name link → full editor → independent edit/rename → Layout placement → Preview/Public → publish/unpublish/delete safeguards. **No runtime/database/browser verification was performed in this Docs review.**
