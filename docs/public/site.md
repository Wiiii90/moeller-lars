# Public implementation contract

**Source reconciliation:** public presentation and media owners source-reviewed through `dev@2ad31502ea4eb352da2c9da4f8334a0d614f1b71` (2026-10-20). This is a source contract, not new browser/artist acceptance. A complete native generator rerun requires a coherent local source checkout.

This document defines durable public behavior for the current application. Detailed legacy observations used for cutover comparison live separately in [LEGACY-PUBLIC-CONTRACT.md](../migration/legacy-public.md).


## Reading map

| Concern | Where to read |
| --- | --- |
| Content eligibility, routes and privacy | [Route model](#canonical-route-model), [publication](#publication-and-discoverability), [rights](#rights-and-privacy) |
| SPA, navigation and global composition | [SPA transport](#public-spa-transport-and-asset-freshness), [Site navigation](#site-navigation), [paper/title/surfaces](#public-paper-title-and-surface-composition), [appearance](#global-public-appearance-surfaces), [responsive composition](#responsiveartistic-presentation) |
| Pages, artwork and editorial composition | [Home](#home-presentation), [Gallery](#gallery-delivery-and-loading), [Journal](#journals), [Custom Pages](#custom-pages-cv-and-contact) |
| Rendering and delivery policies | [Rich Text](#rich-text-public-rendering), [public media](#public-media-delivery), [acceptance](#acceptance) |

These are **one public behavior contract** with cross-cutting owners linked in context. The [system architecture](../ARCHITECTURE.md) explains why these boundaries exist, while this document records actual accepted page/navigation/presentation behavior.

## Canonical route model

Public routing is driven by persisted typed Site Nodes rather than hard-coded legacy page/category names.

| Surface | Canonical path | Rule |
| --- | --- | --- |
| Home | `/` | One protected `is_home` Site Section, rendered by its native Gallery, Journal or Custom Page template. |
| Gallery | `/{section-slug}` | Published Gallery Site Node backed by Gallery persistence. |
| Journal | `/{section-slug}` | Published active Blog or Exhibitions Journal. |
| Journal entry | `/{section-slug}/{entry-slug}` | Public entry belonging to matching active Journal. |
| Custom Page | `/{section-slug}` | Published structured Custom Page. |
| Artwork detail | `/artworks/{slug}` | Stable shareable Artwork view. |
| Navigation Node | none | Structural navigation only. |

The shared Public Blade layout owns the browser-tab title. Gallery, Artwork, Blog, Exhibition and Custom Page templates provide their authored page or entry title; the layout adds ` - ` followed by `PublicAppearance::DEFAULT_HEADER_TEXT` (the site title). If the page title is empty or equals the escaped site title, only the site title is rendered. The title section is already escaped by Blade; the layout does not escape it a second time. This browser-title contract does not change the separately authored visible Page heading or metadata description.

Protected preview equivalents live below `/preview` and do not make draft/private content publicly discoverable.

Protected media equivalents live below `/preview/media/...`; authenticated preview may render unavailable-to-public assets without changing ordinary public-media eligibility.

## Publication and discoverability

Only publicly eligible content appears in public rendering/navigation/sitemap/viewer sequences.

- Home is an always-published root Site Section with the same typed content eligibility as other Pages;
- content headings are opt-in on Home, Gallery, Journal (Blog and Exhibitions) and Custom Page. The shared `public/page-heading` component renders the inherited or overridden heading, alignment and optional divider. Page headings use one compact readable serif title in authored case, related to the menu and artist name without duplicating them. Their saved alignment and divider choice remain authoritative; absent dividers create no implicit rule. The four stroke styles `thin`, `subtle`, `strong`, and `dotted` are owned by the shared Divider/Appearance presentation, including **Layout area borders** on a Custom Page; there is no independently authored Custom Page Divider component. Journal index templates must not inject a second title or an implicit divider before their first item;
- Gallery/Journal/Custom availability follows Site Node publication state;
- Navigation Nodes have no content page;
- Journal entries satisfy active template + lifecycle requirements;
- draft/private content is only available through authenticated preview/admin boundaries;
- unknown/malformed routes fail safely.

A canonical media **reference** does not automatically mean the asset is publicly deliverable.

## Site header and footer

General → Settings → **Formats** controls public dates, numbers,
clock format and time zone. The compact inline controls remain visible without an enable switch or disclosure. The defaults are US dates and numbers, a 12-hour
clock and UTC. Existing selections are not changed when the defaults change.
Public pages use the committed selections.

General → Appearance groups artist title and navigation in **Header**. Each
has its own enable switch. Disabling navigation only removes the menu, not
pages, links shared elsewhere or the artist title. Header, Page and Footer each offer Content width or Full width for their
painted surface. Links, title positions, Page content and Footer text
stay on their same centered rails at either setting. The two joins offer
the same no-divider, content-width divider, full-width divider, gap and
gap-plus-divider modes. The Below title stays between the navigation
and the transition into Page. Divider color is shared; Footer defaults
to the existing gap. Full-width surfaces and dividers fill the available
page width up to the native scrollbar, with no second gutter on the opposite
side. Reading rails keep the viewport's center line while both minimum paper
gutters fit. At narrower widths the paper fits between equal gutters inside
the real scrollport instead of consuming its right edge. The scrollbar
follows actual document overflow independent of Footer visibility, with no
reserved track on a short Page. Forced colors keep the system indicator.

The **Footer** is optional. Its site title, existing Copyright Notice,
external links, Legal links and contact form can each be shown independently.
The title and copyright are on the left. Email and configured external links
wrap on the right, followed by the optional contact action. The form opens
beneath that row and the Legal links follow it. With Contact form display set
to Collapsible (popover), the same form instead opens near its action with a
pointer to the trigger. The compact panel aligns with the right edge of the
inset Footer content and stays attached to the trigger while the document
scrolls, including on narrow screens. It does not move the Legal links or
discard typed text when closed. Long link lists wrap independently without
stretching either composer. Message spans the full row, with three visible
lines inline and six in the popover; longer drafts scroll inside the field.
Both forms use the same compact centered Send button. Email and a non-blank
message are required; the name is optional. Send becomes available when the
required inputs are valid. Preview mirrors that state without submitting.
The popover has a circular Close control. Inline expansion scrolls
the form into view as needed. Neither option focuses a field when opening.
External links retain their General order. Optional icons align with their
labels, use a Storage image thumbnail or a social profile symbol, and social
symbols can inherit the text color or use brand colors. Rich Text insertion
copies the linked name and configured social symbol into editable content.
Each selected Legal section, including External Links Notice, has its own
Footer link to its direct anchor in the configured Legal order. Public Footer Legal links appear only when
the published Legal page is available. When Legal is enabled in Working,
the Footer setting can be changed even during editing; authenticated Preview
links only to selected draft sections that actually render.

The form can be always visible or collapsible. In the collapsible mode,
**Write a message!** is a text-styled disclosure with a message icon, placed
after the last external link without a button frame. Its label and icon
are editable in the fixed Contact constant. Opening keeps keyboard focus
on the disclosure; the next Tab enters Name. On wide rails, the form follows
the wider contact or Legal link row within a usable minimum and maximum
width. It uses the available rail on narrow screens. Name and Email share
a row, Message spans the next row, and a compact Send control sits at the
right edge. Reopening retains typed text; validation errors reopen it and
the form remains available without scripting. Neither mode submits from Admin Preview.
The form retains its selected display mode while hidden. The fixed Public email constant can display or hide a standard envelope icon without changing its address.

General → Settings → **Legal page** controls whether the public
`/legal` route is available and which of the four sections it contains.
Enabling the page or changing its visible sections opens the authenticated live preview. The editor
below Appearance remains the sole source of legal copy, with separate
English, German, French, and Spanish editions. Enabling the page requires
all four English texts to be complete and free of starter placeholders.
The section selection controls what is displayed, not which texts are
required. Another language appears only when all four of its texts are
complete; an English-only page has no language switcher. A direct URL for
an incomplete language uses the English edition without mixing texts. The
protected Preview lists editions independently when all four draft bodies
are present, including English starter copy; an unfinished English draft
does not hide a complete German draft there. Publication readiness stays
in Admin, not in the Preview or public document. The ordinary sticky menu
and configured Footer carry across to the Legal page without changing language. The Legal
page uses one reading column that grows to about 62 percent of a wide
content rail. It uses the available width on narrow rails. On a wide rail, the language
switcher sticks to the right of the copy, without a divider; on narrow rails
it aligns right above the copy and below the menu. Both placements preserve section
fragments. The Legal page, Blog and Custom Pages use the same stored Rich
Text spacing and the same default for unmarked paragraphs as the editor. The General public email is rendered in
Imprint (or Privacy when Imprint is not selected) without re-entry.
The memo, form recipient, and copy remain independent settings.

## Rights and privacy

Public HTML/media responses declare a TDM rights reservation with the
`tdm-reservation: 1` header and `/.well-known/tdmrep.json`. The public
`robots.txt` excludes documented model-training/data collectors while
preserving search indexing and the sitemap. These signals do not block
human access to high-quality Artwork Viewer originals. No automatic visual
copyright overlay or quality downgrade is part of this contract. Artist-authored
legal copy can appear in the About/Contact Custom Page or the dedicated Legal page; the Footer links to it. Matomo consent is owned by the website, not the
artist's editable content. See `docs/public/rights-privacy.md`.

## SEO and metadata

- indexable pages have canonical HTTPS URLs;
- Empty Public Gallery, Exhibitions, Blog, Custom and Home surfaces are visually blank: public views do not output editorial placeholders such as “No artwork available” or “No exhibitions published”. Availability and publication filters remain unchanged; configured page headings remain independent content when enabled.
- sitemap follows current public model and excludes admin/preview/drafts/navigation-only nodes;
- **Canonical Blog entry sitemap paths (integrated `dev@430bcd97`):** `PublicSeoController::sitemap()` uses the named native Journal route with the numeric Post ID, including `home.journal.show` for Home. It reads eligible published/due Blog entries for published Blog Journal Pages and deduplicates canonical URLs; it does not concatenate the optional historical Post slug or list legacy redirects. The Home public-site gate restricts the sitemap to `/`. [SeoRoutesTest](../../tests/Feature/Public/Seo/SeoRoutesTest.php) covers committed numeric URLs, legacy slugs, drafts, hidden Journals, duplicate elimination and escaped browser title output.
- `robots.txt` does not advertise private/admin/preview content;
- stable Artwork/content slugs support sharing;
- deliberate path changes may create redirect records;
- titles/favicon/meaningful ALT remain part of acceptance.

## Regional formatting and editorial language

`RegionalFormats` separates three independent choices: administrator UI language (English or German per authenticated user), administrator date/number region (per user), and public date/number formats (General's separate region settings). Public prose remains artist-authored and the public language remains English; an administrator switching UI language does not translate published content. Exhibition dates are displayed from canonical `ExhibitionDate` Year/Month/Day precision with Public regional formatting; `date_text` is historical conversion input, not a current public display override. The single `vernissage_at` field now supports either a real date/time or a **time-only civil clock** (`HH:mm`) with no invented date/timezone; `ExhibitionVernissage::display()` follows Public regional formatting. Legacy authored `opening_text` remains the fallback when the normalized Vernissage value is absent. Public numbers use `RegionalFormats`. See [Admin Localization](../admin/ui.md) and [Exhibition Editorial](../content/exhibitions.md).

## Analytics boundary

Public Matomo tracking is optional and fail-closed: requested tracking plus explicit Boolean deployment approval for tracking without prior consent, valid HTTPS endpoint and Site ID are required. No consent UI exists; if consent is required, keep tracking disabled. Preview never carries the tracking marker. Reporting is independent. See [Analytics](../operations/analytics.md) for collection minimization, CSP and reporting cache boundaries.

No form content, visitor email/name, admin IDs or secret values are emitted as analytics payload. See [ANALYTICS.md](../operations/analytics.md).

## Public SPA transport and asset freshness

**SPA asset build consistency (2026-10-17):** `AppServiceProvider` uses Laravel Vite's supported `createAssetPathsUsing` API and `manifestHash()` for the existing built JS/CSS URLs. The same `?id=<manifest hash>` query string is attached to every built Vite entry asset, preserving its hashed filename and the normal `@vite` `data-navigate-track` tags. Livewire only compares tracked query-string revisions, not changes to hashed asset filenames. A preview rebuild therefore causes a full reload on the **next internal SPA navigation**, rather than retaining outdated JS alongside newer CSS/Blade; this also applies to Vite-managed Admin assets without changing Filament's SPA implementation. Hot Vite and missing-manifest contexts are unaffected. No parallel loader, reload listener, polling or custom cache-buster is introduced. Existing public layout CSSOM handoff still needs real browser stress testing for repeated Gallery→Gallery transitions; static code review cannot prove the incident resolved.

Public visits use the already installed Livewire 4 `wire:navigate` document-swap
runtime over the existing Blade routes. The public layout loads its own
Livewire 4 CSP-safe asset endpoint (`/site-assets/livewire-csp.js`) so that
the strict no-`unsafe-eval` public CSP does not block the client runtime;
this deliberately does not change the Admin/Filament Livewire bundle or
globally enable CSP-safe Alpine evaluation. Only eligible same-origin public links
are opted in, including dynamically rendered content links through the
document-level Livewire.navigate() delegate; downloads, cross-origin links, anchors and admin/system paths
retain native browser navigation on the public site and in a standalone Preview.
The embedded Admin Live Preview permits only same-origin protected Preview document destinations and native fragment scrolling; ordinary external links, published-site routes, downloads and new-window link activations cannot leave the embedded Preview. Existing Viewer activations remain interactive. The shared iframe observes completed Livewire document swaps and fragment changes to keep its viewed address and document observers current. The explicit Open Preview toolbar action remains outside this restriction.
The canonical server routes remain the
source of content/publication/preview authority. JavaScript page initializers
must dispose global listeners/observers on each document swap; Matomo records
one page view per visit and does not inject a second tracker script. The
public CSP remains nonce-based and does not enable `unsafe-eval`. The entire
Public CSS cascade is bundled through the single `resources/js/app.js` Vite
entrypoint (foundation, content, presentation, custom pages and journal);
the Public layout no longer requests individual CSS entrypoints or their
preloads. The Admin Vite entrypoints and Filament bundle stay unchanged.
General
layout CSS variables are reapplied from server-rendered metadata at the swap
boundary, so new nonces cannot invalidate the artist's configured background
or widths. The static contour presentation is independent of the SPA transport.

## Site navigation

The persisted `menu_type` is validated by `PublicAppearance::menuType()`. Its sole supported value at this source boundary is `cyclic_inline` (artist-facing **Cyclic inline**); this is an explicit configuration axis, **not** permission to add a second navigation renderer. Existing one-row root/child cyclic-window behaviors below remain authoritative.


Navigation is generated from the canonical Site Node tree and persisted order/publication status, not hard-coded page arrays, legacy category assumptions or a separate menu-visibility toggle. Ordinary published nodes appear automatically; unpublished nodes remain publicly unavailable. Published ordinary children of an unpublished parent are promoted to public root navigation entries. **Embedded Gallery/Hero/Blog/Exhibitions editor Pages linked by a Custom Page component's `page_id` are excluded from public menu navigation**, including when their owning Custom Page is unavailable. Their native editor identity does not make them public submenu entries; their embedded rendering still follows the component, linked Page and publication eligibility rules. The one immutable Home Page has a separate `show_in_navigation` choice, without introducing redirect-based Home suppression.

Main and child navigation use **one visible row** in the common public shell: entering a parent switches the rail to that parent's child-level navigation rather than expanding an additional row. A contextual parent-name return control with a distinct corner-up-left SVG icon and a fine separator leads back to the main level. Its full parent name is retained for accessibility and truncated visually at limited widths. The separate left/right chevrons are reserved for cyclic whole-item navigation. If the parent has its own public URL, its page is the first item inside the child level; navigation-only parents do not invent a page. The active parent or active child branch is rendered in its correct level by Blade on initial response, with no opening/closing animation or transition timer. The central menu rail retains the configured content/artwork width and its chevrons remain in outer padding. Every level uses one shared cyclic window algorithm: display only complete Site Node items, show no arrows when all fit, otherwise evict opposite-side items and refill remaining space. Items align left at natural widths without overflow; overflowing windows distribute across the rail. Visible windows survive ordinary internal page navigations via the destination-scoped session handoff, including the previous main window while browsing children; only a real width change may refit it. Selecting a page does not move its window. Child browsing uses the same selected, hover, keyboard and focus rules as main navigation; Escape or the explicit parent return action brings back the main level. No global outside-click dismissal, duplicated DOM menus, polling or separate child-selection algorithm is introduced. Overwide single items may wrap their own text. Public icons use explicit inline SVG paths instead of platform-dependent glyphs.

### Navigation-only groups and hover

A Page of type Group Node has no public content route. It is the existing
semantic solution for a navigation-only parent such as `Prints`, with Gallery
children `Etchings & Lithography` and `Cyanotypes`. Ordinary Gallery parents
retain their own content routes: no implicit redirect to the first child.
The unnecessary per-Gallery child landing setting is retired.

Pages → Settings still contains the optional desktop-pointer hover presentation
(currently off by default, pending design approval). It uses the existing
child-menu DOM. The shared click/keyboard/touch child navigation remains the
canonical interaction; no second routing or child selection implementation is
introduced.

## Public paper, title and surface composition

The Public paper outline is **static**. The server-rendered `public-paper-frame` encloses Header and Content without introducing a second scroll owner. Physically compatible, connected Menu/Page surfaces share the single decorative `public-paper-decoration` contour; separate or transparent surfaces use their existing individual sheet edges. Blade decides compatibility from the concrete header and page presentation; CSS owns the final shape. Both horizontal folio-edge outsets use the same Public design token, never page-specific artificial line matching. Header fit observes window/font changes and actual visible Menu geometry, not its own layout writes.

The frame is an **intrinsically content-sized flex item** (`flex: 0 0 auto` in `resources/css/app.css`); the body, not the frame, fills the viewport's remaining height. Contour return uses the frame's actual content-paper height, trailing content padding and one shared return inset. Populated pages do not receive an artificial viewport-driven stretch. Empty/min-height page cases retain their own layout rules and need browser acceptance. There is **no** `public-paper-frame.js`, observer-driven measurement/writes, animation, timeout or duplicated frame engine. The six route-deterministic values retained in nonce-authorized layout metadata belong to the legacy separate-sheet geometry, not an active animation.


The artist title uses one shared, HTML-escaped plain-text value (default `Lars Möller`) for its visible label, home anchor and accessibility text. Hiding it removes its reserved Menu column/row. An unset title color inherits contextual ink.

**Title Position** presents **Beside menu** (`outside`), **Inside menu** (`inside`), **Above menu** (`above`) and **Below menu** (`below`), preserving their stored keys. Beside is a separate column on the Global Background while the Menu paper remains centered at Content width. Inside reserves genuine title space so Left and Right differ; its Alignment control intentionally omits Center. Above is a permanent row inside the Menu paper; Below remains a content-sized row outside it. Above/Below support all three desktop alignments. Inside and Beside stack into the Menu paper when content fit requires it; at the 40rem narrow boundary the configured responsive Left/Center/Right alignment applies. The current shared `public-header.js` measures the visible Menu rail on window resize and font-load completion, using one page-scoped disposer; it does **not** install the former `public-header` ResizeObserver or a second scroll owner, animation or polling loop.

The base Title size is 16–64px. Optional responsive reduction uses an independently editable 12–64px minimum (default 18px) and CSS `clamp(min(minimum, base), 5.4vw, base)`; without reduction the base size is retained and long text may wrap.

The old `page_surface_full_width` option is retired: a width-independent
paper surface made short and long layouts visually inconsistent. Content width
still sets the Menu/Page shell geometry and Content padding still sets the
reading/art measure. **Transparent** is now a Page-only background mode alongside
Solid/Linear/Radial/Conic. It reveals the artist-configurable Global Background
without painting a white sheet or static contour/shadow over it. It does not
manufacture full-viewport height or alter scroll ownership. Transparent is
not available for Global or Menu backgrounds. Previously selected page
gradients and colors remain in persistence to use again if the artist switches
back.


**Transition to Page** and **Transition from Page** use the same five
validated modes and shared Divider color:
- `fine`: **No divider** — surfaces meet without an added line or gap.
- `menu`: **Content-width divider** — one line along the centered sheet
  rail, even when either surrounding paint extends full width.
- `full`: **Full-width divider** — one line across the frame without
  extra space on either side at either join. Normal title and content
  padding stays inside its respective surface.
- `separate`: **Separate surfaces** — one gap, without a line.
- `full_gap`: **Full-width divider and separate surfaces** — one
  full-width line with a gap on each side.

Global **Frame style** now has only **Plain** (default) and **Backing**. `PublicAppearance::frameStyle(value, fromStorage:true)` maps retired `layered`/`continuous` to Backing and `contours` to Plain only when reading historical saved values or immutable checkpoints. New editor writes reject those retired choices. The existing Public stylesheet owns the two exterior presentations without adding a separate frame renderer, and SPA metadata carries the selected style across document navigation.

These variants remain subject to real-browser visual acceptance across
regular, landscape, narrow and long-page routes.


## Global public appearance surfaces

General is the single global editor for three public backgrounds — **Background** (outer viewport), **Menu** (both navigation levels) and **Page** (content backing) — plus independent **Title** text and **Divider** paints. All **five** are validated by [`PublicAppearance`](../../app/Domain/Content/PublicAppearance.php), using Solid, Linear, Radial or Conic modes, optional repeating and 2–12 percentage-positioned color stops. Linear has its shared numeric/rotary angle, Conic an angle and center, Radial center and circle/ellipse Shape. A repeat span is in pixels (Linear/Radial) or degrees (Conic); missing JSON stop arrays retain the historical two-color presentation. **Transparent** is a **Page-only** active mode, revealing the Global Background without a Page-colored sheet; it is unavailable on Background or Menu.

Each paint is independently enabled. A disabled paint inherits the previous public default without deleting its configured type/colors/stops; the existing mode column stores `off:<mode>`, **not** a new Boolean database field. Historic null Title/Divider modes preserve their established Solid behavior until deliberately changed. Page width and Content padding are separate geometry fields; Frame Style (Plain/Backing) is independent of paint. The current Public renderer receives normalized values from `PublicSiteContext` in the authorized Working/Committed read scope and projects CSS variables into the existing **nonce-protected** Public style. It does not create a second UI palette, HTML style-injection path, browser timer or public Uncommitted state.

The shared `--public-content-background` provides each Page's global fallback. A future native Page-specific override must be designed separately; this General editor does not invent new per-Page storage fields. The Menu remains globally controlled by General.

## Appearance editor control presentation

General uses one shared [Admin paint-panel contract](../admin/controls.md#public-appearance-controls) for the five optional paints. Disabled PanelControls start collapsed but are inspectable, and gradient stops use the existing native **non-table** Repeater with Color/Position/Add color and no parallel palette or modal. Public rendering, History compatibility and Admin Editor remain separate authoritative consumers.

## Public artist title gradient

Title is a **text paint**, not another page background. The retained `header_name_color` remains the Solid source. An explicitly disabled paint or absent color inherits the existing contextual CSS `--public-title-default`; historical null mode with saved Solid title color keeps that color. An explicit gradient emits `--public-title-paint` into the nonce-protected layout style and activates the existing `site-header--gradient-title` clip-to-glyphs behavior across all title placements. Forced-colors accessibility falls back to readable text. No second title renderer, layout polling or alternative rich editor.

## Menu-to-page divider paint

`header_divider_mode` controls **whether and where** the divider is drawn independently of its color. The Divider color PanelControl follows Menu background in General and shares Solid/Linear/Radial/Conic and Repeating. `header_divider_color` stays the **sole Solid value**, while `header_divider_paint_mode` and associated stops/angle/center fields define optional gradients. Disabling the paint restores inherited default color without changing divider existence, width or position. The existing Menu border/pseudo-element draws it; no extra DOM line or alternative CSS pipeline is introduced.

## Responsive/artistic presentation

The public site preserves the currently accepted Lars Möller visual character: artwork-first presentation, typography, spacing and restrained header/navigation/content treatment. Legacy breakpoint values are historical evidence only and are not target layout authorities.

Responsive behavior is content-driven across **Wide**, **Compact**, **Narrow** and **Minimal** states. Exact thresholds are chosen where the current composition would otherwise stop fitting cleanly rather than from named device classes.

- preserve the accepted wide/desktop composition unless current browser feedback requires a presentation change;
- keep navigation usable by pointer, touch and keyboard through narrow phones;
- keep artwork media and authored metadata legible without horizontal page overflow;
- prefer progressive composition changes over shrinking typography or reproducing legacy breakpoint mechanics;
- feature-specific Journal, Custom Page, Contact and Exhibition content follows the same responsive system while preserving its own semantics;
- Public pages use native document scrolling and a `position: sticky` header. The root uses `overflow-y: auto` with no permanent gutter. Classic scrollbars take their actual track width only when shown; overlay scrollbars take no layout width. The public frame uses the available width directly, without opposite-side padding. General → Appearance → Page → **Scrollbar** controls native document scrollbar appearance. It defaults to enabled, Thin, Arrows on, Custom, dark-gray thumb and transparent track. The five independent width choices are Extra thin, Thin, Normal, Medium wide and Wide; Arrows is a separate switch. On hover-capable fine-pointer devices, standard `scrollbar-width` and `scrollbar-color` supply the fallback. Extra thin, Medium wide and Wide request 4, 20 and 24 CSS pixels using the legacy scrollbar pseudo-elements where supported; Thin and Normal retain system widths with Arrows on or request 8 and 16 CSS pixels without arrows. Other engines fall back to native thin or normal width and native buttons. Enhanced variants can turn overlay scrollbars into classic ones; custom geometry is never applied to touch-first devices. System default uses native colors for the standard path and GrayText/Canvas system-palette colors for enhanced geometry. Custom uses an opaque thumb color and a track color with opacity, both via shared hexadecimal pickers. Gradients, independent hover paint and decorative geometry are not exposed. Disabling hides scrollbar chrome where supported without disabling document scrolling. Forced-colors mode retains the system scrollbar regardless of the authored appearance. Nested scrollports and Admin styling are unaffected. The same validated appearance values enter the nonce-authorized root stylesheet and its existing navigation metadata replay; Preview reads Working and Live reads Committed. Artwork Viewer and native exhibition map lock only root overflow while open and restore the document scroll position on close. There is no independently scrolling region, scripted width compensation or change to the Admin scrollbar. The same derived `--public-content-inset` defines navigation and content interior widths, while `--public-shell-gap` defines the spacing in each selected transition.
- Artwork metadata and its adjacent category/detail navigation remain on one horizontal footer row at Narrow and Minimal widths; text may reflow within a control, but the controls themselves do not stack simply because of a viewport breakpoint.
- The normalized General Page width and Content padding define one unitless padding ratio. The shared fluid `--public-content-inset` retains authored padding at the configured shell width and scales proportionally when the available shell is narrower, independently of viewport height. It is bounded by the authored padding, the mobile minimum and a 320px reading measure wherever possible. All title positions, navigation and Page content use that same inset; the adjacent Artwork caption ends at the right reading edge. The ratio is derived, not persisted as a separate setting, and is replayed with the canonical layout metadata on document swaps. Narrowing the viewport must not make an existing reading area wider. No height-specific or device-specific horizontal padding override is introduced.
- The Public shell and its responsive navigation rail continue to derive horizontal geometry from General's `Page width` and `Content padding` settings. This cleanup does not silently change those saved values, add responsive controls, or introduce another breakpoint-specific geometry owner.
- Populated Public sheets size intrinsically to actual content rather than forcing a viewport-dependent or `15rem` minimum on every route. Only a genuinely empty Gallery, Exhibitions, Blog or Custom section **without an enabled page heading** expands its white content surface to the bottom of the viewport, leaving `--public-shell-gap` above and below without an unnecessary scrollbar on adequately tall viewports. This is detected from existing rendered child elements; no controller-side duplicate empty-state flags or separate render path are introduced. Longer content retains natural document scrolling. Its vertical inset (`2rem`) and the equal external page margins (`.75rem`) do not vary with viewport width. Header title area (`4.7rem`) and type (`1.75rem`) retain a stable vertical footprint; only the established left-to-center title composition switch remains.
- Gallery and Artwork spacing is a single `3.55rem` token, without the old Minimal breakpoint collapse. CV-specific presentation rules live exclusively in `custom-pages.css`; generic Rich Text semantics stay in `public-content.css`. Feature-specific responsive composition remains local to its component stylesheet.
- browser acceptance includes continuous resizing through intermediate widths, not only fixed desktop/tablet/mobile presets.

Reliability/accessibility/responsive improvements must not replace the artist-specific composition with generic portfolio/card templates.

## Home presentation

**Home is one real Page, not a separate Home-content store (source `dev@e1218132`).** `PublicHomeController::show()` resolves the single `SiteSection` with `is_home=true` at `/` and passes it to **the same `PublicSiteSectionController::renderSection()`** that serves other Pages. The `SiteSection` model keeps Home published, top-level and slugless; its stable Home identity cannot be toggled. It must have a real content type, never a navigation-only Group Node. Home can now be an ordinary **Gallery (Standard or Hero Artworks), Custom Page or Journal (Blog/Exhibitions)**; choosing a template changes that Page's native presentation and editor rather than activating a second `HomePresentationSetting` workflow. The former three-way HomeTemplate/Under Construction/Custom component arrays and Skip Home redirect settings are retired live concepts. Historical data migration and recovery are separate from regular runtime editing.

Changing Home's type retains the native records in place. Returning to Gallery restores its last Standard or Hero Artworks template and collection; Journal restores its last Blog or Exhibitions template and entries; Custom Page restores its component document. Only the active type renders at `/`. Switching is a Working change and does not go live without Commit. Leaving Custom Page turns off the public-site gate and never silently re-enables it. Pages owned by inactive Home components retain their content but are not published again until that Custom Page is active.

The Home Page's `show_in_navigation` flag determines its own optional menu entry without removing the canonical `/` artist-title destination or changing its publication state. Ordinary Pages still follow their typed Site Section and public eligibility rules; one Page cannot silently be given a synthetic slug or converted to a Group Node while serving as Home. Page Heading settings belong to the same `SitePageHeading` owner as other Pages. A Home Journal uses the established Blog/Exhibitions presentation and its nested entry route, not a second independently stored post collection.

When the chosen Home type is **Hero Artworks Gallery**, the native `GalleryHeroSetting`, `GalleryHeroConfigurationService`, `GalleryHeroResolver` and `GalleryHeroPresentationResolver` own source selection, display strategy, Group and current candidate. Candidates may be actual eligible Gallery Artworks **or intentionally selected available Storage images/videos**, which have canonical ALT/preview readiness. Direct Storage candidates do not manufacture `Artwork` records or a parallel media delivery path. Each Hero Page keeps its own automatic, semi-automatic or manual source profiles and ordering/weight choices. `show_details`, `show_gallery_link`, `show_navigation`, `video_sound_enabled` (default off), `enable_viewer` (default on) and media-credit/notice visibility are independently saved in that existing Hero settings owner. Gallery index cards and an Artwork detail viewer remain separate consumer contexts; no per-Home replay engine or extra media store. The Hero Gallery is not restricted to Home and can also be the real child Page of a Custom Page embedded component.

**Dummy Gallery candidate eligibility is intentionally different in Editor and Public** (source reviewed through `dev@20a4199f` and `dev@c7625993`). `GalleryHeroWorkspaceSourceActions::dummyEditorMembers()` calls the single `GalleryHeroResolver::dummyCandidates(..., editorial: true)` path; its `PublicArtworkQuery::editorialHeroCandidatesByIds()` accepts eligible **Working** Artworks, including unpublished but non-archived items whose canonical presentation media are available. The public Hero candidate path remains restricted to eligible **published** Artworks under the committed public read context. An unpublished candidate must not be presented as "Unavailable artwork" merely because the public-only resolver was mistakenly used inside the Dummy Gallery editor. This editor fix does not bypass public publication or missing-media rules. Actual Validation/browser behavior with newly added Artworks remains unverified.

If Home instead uses the native Custom Page type, it renders the same current [Layout and real embedded component Page model](#custom-pages-cv-and-contact) as another Custom Page. Its Contact Form eligibility depends on the published native component and the existing public Contact security owner, rather than a retired Home Under Construction gate. A Blog/Exhibitions Home uses its native Journal visibility/date/media policy. **All types must preserve Working/Committed, protected Preview and public eligibility boundaries**. Changes are source-reviewed; real route, menu, media and contact browser acceptance remains independent.

## Gallery delivery and loading

**Current source through `dev@d370bd4a` (1 December 2026):** A Standard Gallery no longer renders every Artwork card or the full Viewer item sequence in the initial document. [`PublicArtworkQuery::categoryBatch()`](../../app/Domain/Artwork/PublicArtworkQuery.php) computes a lightweight full **ID/position outline** for deterministic composition, but loads the costly Artwork/media relationships for **six cards per server batch**. [`PublicArtworkController::categoryForSection()`](../../app/Http/Controllers/PublicArtworkController.php) serves the first batch in ordinary Blade, with `pages.artworks.partials.list` and `batch` as the **same card markup** used for subsequent fragments. All records must still pass the normal published Gallery/Artwork and committed-read eligibility. Unloaded cards have **not** been placed into the DOM merely because their positions are known.

The first two images in **page one** use eager loading, and only the first receives high priority. Other image elements already have their **canonical `src`** and normal browser-native lazy-loading behavior; do **not** revive the old `data-gallery-src` speculative prefetch queue. [`public-gallery-loading.js`](../../resources/js/public-gallery-loading.js) currently manages the common decode/error and first-paint state (so incomplete/invalid ALT text is not flashed as layout content) and Artwork/Hero fitted-media sizing. Newly appended card images join that same lifecycle via `gallery:items-appended`; a real load error exposes meaningful ALT/failure feedback rather than a fake successful thumbnail.

When more cards exist, the server emits a **real `Load more artworks` link** to `?gallery_page=N`, which also provides a no-JavaScript page navigation. [`public-gallery-batches.js`](../../resources/js/public-gallery-batches.js) enhances it with a bounded `IntersectionObserver` lookahead and an explicit click fallback. It fetches the **same existing Gallery public route** with `X-Gallery-Chunk: 1` and `Accept: application/json`; the response contains the canonical HTML, accompanying ratio CSS and `nextPage`, with `private, no-store` caching. CSS is attached only with the current document's **nonce**, avoiding duplicate aspect rules. The client appends the server-rendered fragment, not invented JSON Artwork cards. While an enhanced Gallery (standalone or inside a Custom Page) still has batches to load, its pagination link marks that the reading flow has not ended and the site Footer is held back. The final batch removes the link and restores the normal Footer in document flow. On failure it exposes an explicit **Retry** link without an endless auto-retry loop and leaves the Footer accessible. Without enhancement the native link and Footer remain available. Exhibitions do not batch their entries; lazy media alone never holds the Footer back. SPA cleanup aborts pending requests and resets the marker.

The full Gallery Viewer sequence has a **separate demand boundary**: [`artwork-viewer.js`](../../resources/js/artwork-viewer.js) requests the same route with `?gallery_viewer=1` and `X-Gallery-Viewer: 1` **only when needed**, receiving a published, ordered JSON Viewer manifest with `private, no-store` response metadata. This is not a second media store or a new Viewer ordering service; it avoids loading all Viewer item/media relationships on first paint. Gallery navigation still uses the canonical `GalleryPresentation` order, and newly appended cards preserve the same viewer context. No independent client-side sorting or arbitrary nonpublished IDs are allowed.

On open and during Gallery Viewer navigation, a loaded thumbnail from that same Artwork card is shown at the original's fitted size while the original decodes. Only then does the full-resolution image replace it and enable zoom. A failed original retains an available thumbnail without zoom; an item without a loaded card thumbnail keeps the normal loading and unavailable states. The Viewer never fetches a thumbnail for a manifest-only item and never uses the preceding Artwork as a placeholder.

Required image preview is selected through the canonical [`MediaPreviewVariant`](../../app/Domain/Media/MediaPreviewVariant.php) reader. Current image ingestion creates the libvips `public-v2` WebP thumbnail (maximum edge **960px**) and video poster uses the immutable `video-poster-v1` path. The current reader accepts exactly one available expected-kind variant with existing bytes of the recorded size; if a required preview is missing or corrupt it **does not regenerate it on public GET**. The previously documented `EnsureMediaVariantFile` middleware and synchronous deleted-variant rebuild route are retired. Publication, Content eligibility, original/variant rights revision identity, X-Sendfile and actual HTTP cache behavior remain independent guards. Slow/failed public media responses require direct HTTP and filesystem evidence, not a bypassing placeholder or duplicate regenerating route.

**Acceptance not executed here:** six-card boundaries and Page N navigation, no-JS link, sentinel lookahead, slow/missing media, per-page image priority, current CSS nonce after Livewire swaps, no duplicate image requests, viewer open/close/Back/Forward with the on-demand manifest, error recovery, media rights and real HTTP headers. Source assertions are **not** browser/Production approval.

## Gallery and Artwork ordering

The persisted Gallery sort mode is interpreted by `GalleryPresentation`: Manual retains explicit positions (new drafts are placed first by the audited assignment owner), while Newest orders work chronology with deterministic ties. Reordering interactions are available only for Manual. Deleting an Artwork normalizes remaining Gallery positions within the canonical assignment service; removing an Artwork is not permission to remove a still-referenced MediaAsset.

Gallery presentation uses persisted Artwork `position` as authoritative order.

- deliberate reorder persists;
- IDs/timestamps/database order are not runtime fallbacks;
- moving Artwork preserves canonical media relations;
- unassigned Artwork is not part of public Gallery sequence;
- published Artwork cannot remain public through invalid/missing/unpublished Gallery relation.

Viewer previous/next follows the same public Gallery order.

## First-paint Artwork image readiness and shared viewer (source `dev@671d8214e060`)

The canonical Artwork image is hidden until the real thumbnail has successfully decoded; only then is its media frame revealed. This covers eager Gallery images, deferred Gallery images, Artwork detail and Home/other Artwork cards consistently rather than relying on a late scroll listener or briefly rendering broken intrinsic-width ALT text. `public-gallery-loading.js` owns page-scoped `data-gallery-image-state` and Artwork-detail decode/error transitions and is disposed at Livewire navigation. Deliberate image load errors retain visible failure/ALT feedback; image hiding is **not** permission to mask missing-media integrity failures. `public-spa.js` reconciles the saved Appearance presentation before showing initialized navigation; no default-style flash or second observer/polling engine should be added.

`PublicImageViewer` is the **single public image-to-viewer adapter** for permitted Home and Journal image occurrences. It safely renders Rich Text through the canonical `SafeRichTextRenderer` *before* decorating images with scoped viewer attributes. Journal structured Cover/Gallery and Rich Text use the same content viewer scope; image-only navigation is limited to that content context. Videos stay inline and a Journal image viewer must not expose Gallery Artwork detail-action links. The main Gallery Artwork Viewer retains its existing distinct Artwork/navigation context. Each content consumer has an explicit opt-in for enlargement; never globally make all images clickable merely because a viewer exists.

## Artwork presentation/media/viewer

Public Artwork exposes approved authored metadata and valid media.

Canonical originals remain authoritative; missing/corrupt/unavailable required media is readiness/integrity failure, not permission to choose unrelated fallback.

Informative public images require canonical ALT; explicit Artwork usage override takes precedence only where that consumer supports it.

Gallery Artwork primary media may be a canonical image or supported video. Gallery, Artwork, Hero, Journal, Custom Page and rich-text videos share the page-scoped playback controller (`public-media-playback.js`), including full-size Viewer playback. Autoplay and sound on start default to enabled; each native Page's Video settings control them independently. Journal entries and Custom Page video components may inherit or override their Page's defaults. Playback starts automatically only with positive viewport intersection, a visible document and active slide/disclosure, and without reduced-motion restrictions. A modal suspends background players. The browser's play promise handles buffering; browser autoplay rejection does not trigger a retry timer or silent muted fallback. Explicit manual pauses survive visibility changes. Native controls are retained as a fallback for blocked/disabled autoplay and to make audible playback stoppable. Hero's sound-control visibility remains independent of the initial sound preference. Video uses the canonical immutable `video-poster-v1` WebP poster and its recorded intrinsic dimensions rather than an inline sizing workaround.

Artwork cards, Home Hero Artworks and Artwork detail pages use the shared unboxed `artwork-caption.blade.php`. The first line contains **Title, Year** (if present); the second contains **Dimensions, Material** (whichever is authored). Dimensions preserve saved cm/mm/in, while strict numeric legacy dimensions without unit use the existing editorial cm default and free-form text remains unmodified. Long lines wrap within the available artwork width without clipping or inventing missing fields. Optional MediaAsset file-rights attribution remains **separate from** authored Artwork information. The standard Gallery and individual Artwork caption use the fixed `ArtworkInformation::defaultArrangement()` (credits/copyright left, Artwork information right); only Hero explicitly supplies the independent rights-side arrangement. The caption component appends commas to the preceding field, with no trailing template whitespace before punctuation. Artwork descriptions stay separate on the detail page. **Source reviewed through `dev@50998968`:** the saved `Artwork.description_enabled` switch is independent of the description's authored Rich Text, defaults **on** for existing content, and is edited in the shared collapsible Artwork Edit Description panel. On a Public Artwork detail, disabled descriptions are omitted from both the narrative and the page's description-derived meta tag; an empty/whitespace-only enabled description also renders no narrative. The public narrative no longer has a hardcoded top border or divider, even when enabled. Hiding a description never deletes its saved text; the change follows the normal Working/Committed publication boundary. This is source inspection, not browser acceptance. On Gallery/Home Artwork cards the caption remains a detail link regardless of media viewer activation.

Individual Artwork detail pages preserve two **independent Gallery opt-ins**: **Expand landscape Artwork pages** and `portrait_detail_enabled` (portrait screen-height fitting), both OFF by default. Image orientation comes server-side from stored public thumbnail dimensions; video and nonmatching/square Artworks do not use either fitted image class. Gallery indexes, Home Hero and disabled Galleries retain General's ordinary paper/media sizing.

**Current source layout (`dev@74176c70`, browser behavior not yet accepted):** An enabled landscape or portrait image now adds the **same** `site-content--fitted-artwork` wrapper, with its own orientation class, so the page can distribute remaining viewport height between header/navigation, the image and naturally sized caption, narrative, divider and credits. On wider screens the fitted Artwork page uses **one bounded viewport-derived media extent** rather than making an image, paper and caption measure each other. Its actual image is contained within the measured stage without stretching the surrounding box; the caption, narrative and credits remain normal-flow content with natural overflow when longer than the viewport. On narrow screens the regular Gallery/Artwork layout remains authoritative (reconciled through `dev@478bccc1`). The fitted Artwork detail uses a vertical flex layout and scales the image with `object-fit: contain` within the available width and height, without changing aspect ratio. Long authored text retains normal document scrolling rather than clipping itself or the credits. The image/caption footer stays in one centered media group; no separate detail renderer or new runtime image-measurement script is introduced.

For **landscape**, the available page/content width follows the viewport's public gutters instead of the older fixed **1000px paper / 960px image** envelope or General's usual artwork reading width. A separate **Gallery opt-in** `artwork_menu_surface_wide` (off by default, persisted in Working and Committed) may expand **the Menu paper/surface only** to that Artwork sheet width. The actual artist title, navigation items, arrow rails and typography stay on General's established menu track; it does not stretch or re-space the menu itself, create a second title, or affect Gallery index/other pages. The existing joined/separate surface override is independent. For **portrait**, the existing normal width is retained while flexible viewport height can enlarge the image within the remaining vertical space. Accordingly, do **not** describe the fitted image as always limited to its original pixel dimensions, or the old `calc(100dvh - 14rem)` maximum as active. Gallery-wide surface divider overrides remain separate from media fitting; the viewer stays a distinct presentation. **Verification remains open** for wide/tall images, short/long captions, optional narrative/credits, chosen surface gaps and mobile viewport behavior before declaring visual acceptance.

The shared `artwork-navigation.blade.php` keeps the Gallery name centered and both Artwork arrow targets on General's normal artwork-width track, even when a larger landscape image is displayed. Per-Gallery sequence-end choices remain **Disabled** (default), **Hidden**, or **Cyclic**; the latter wraps between first/last only when two or more Artworks exist. The original Artwork Viewer navigation is a separate interaction and remains unchanged. The responsive **main menu and submenu** arrows are distinct from Artwork arrows: on overflow their CSS grid reserves at least 44px for each arrow hit rail, preventing the buttons from being squeezed beyond the clickable area on smartphones. Whole-item cyclic stack behavior and no-overflow alignment remain owned by existing `public-navigation.js`.

Gallery Settings control the shared Artwork caption/footer through `ArtworkInformation`'s enabled flag and six individual field visibility choices (Title, Year, Dimensions and Material default on; Media credits and Copyright default off). Per-Artwork deviations inherit the remaining Gallery choices. Gallery and individual Artwork retain the fixed layout; only Hero has an independent caption layout choice. Hero's direct Storage image/video candidates also use `ArtworkInformation::mediaRows()` and the shared caption component, with the selected media label and independently enabled credits/copyright, but no invented Artwork year, dimensions or material. Rights values come from canonical MediaAsset metadata and effective copyright inheritance, never duplicated on Artwork. These are source-reviewed presentation contracts at `dev@f19ebc7f`, not new rights or publication policies; Working/Committed separation remains authoritative.

Gallery Settings provide an Artwork ordering mode persisted in both Working and Committed: Manual (default, newly created Artworks placed first through the canonical audited Gallery reorder service) or newest Work date (year/date descending with deterministic tie breakers and missing dates last). The Admin and Public galleries use the same `GalleryPresentation::orderArtworks` query; drag/move actions require Manual. Existing manual order is retained when switching modes. Browser and migration acceptance remain pending.

Gallery Settings also expose an optional **Between Artworks** divider, defaulting to None, with the existing `DividerVariant` choices Thin / Subtle / Strong / Dotted. Its public markup reuses the exact `custom-page__divider` stroke styling already used in Home, Custom Pages and public headings, without a second set of gradients, colors or weights. The persisted option lives on `artwork_categories` in Working and Committed; public changes require explicit publication while preview uses Working. The Gallery's existing ordered visible Artwork collection produces precisely one divider between adjacent Artworks, never before the first or after the last; empty and one-artwork Galleries display none. Its gallery-specific spacing splits `--public-section-gap` equally above and below each divider, cancelling the usual card bottom margin only in divided galleries. Both the legacy undivided layout and the Gallery image buffering/viewer sequence remain unchanged.

Gallery Settings expose independent landscape expansion, portrait screen-height fit, Artwork page surface override and sequence-end navigation, without extra visible helper paragraphs. **Artwork page surface** is a Gallery-specific tri-state setting, stored as `artwork_page_surface_mode` on both Working and Committed Gallery records: **Follow General** (`inherit`, default) leaves the global header/divider presentation unchanged; **No gap** (`joined`) selects the existing General joined/fine mode; **Separate Surface** (`separate`) selects the existing separated Menu/Page surfaces. This override is applied **only** to the Artwork detail view using `GalleryPresentation::artworkPageDividerOverride()` and the shared `layouts.app` effective divider; it does not change the Gallery index, other Galleries, other routes or General's saved global preference. Preview uses Working state, while ordinary Public requires the Gallery change to be published. It is a layout choice, **not** a new divider-paint system, separate layout template or permission to add a gallery-wide gap.

Gallery Settings still expose sequence-end navigation without extra helper paragraphs. Both are persisted and audited in the existing Gallery editorial workflow and included in the Working/Committed publication lifecycle. The previous `landscape_detail_scale` column is retained solely as inert database history for compatibility with existing publication version schemas; no public or admin code reads/writes it, and no width form field exists. The former `public-folio-motion.js` is removed. The static `public-paper-frame.js`/shared frame markup own the unified public paper contours across header and content; no separate contour animation, timer, doubled stroke or image upscaling is introduced.

The image viewer supports close/Escape, visible zoom, wheel/trackpad zoom, touch pinch/pan where supported, pointer pan when enlarged, previous/next with boundaries, viewport recalculation, loading/error state and correct accessibility/focus behavior. The top-right **Open artwork page** action uses the existing inline-SVG `arrow-right` from the shared public icon component, consistent across desktop and mobile. The distinct `external-link` icon remains only for links to external destinations such as exhibition sites and OpenStreetMap. Unused legacy double-chevron icon variants are removed rather than kept as alternative glyph implementations.

## Journals

### Template switching

Blog and Exhibitions are separate content products sharing Journal placement/settings mechanics.

Switching the active Journal template does not convert/delete retained inactive rows. Public rendering exposes only the active template's eligible content; retained inactive content remains canonical editorial/reference data and can reappear when switched back.

### Blog

A Blog Journal lists only public Posts belonging to it and satisfying lifecycle/schedule. Body uses canonical safe Rich Text visual HTML or historical Markdown/media references. Structured Cover/Gallery media use canonical Journal media policy.

### Exhibitions

An Exhibitions Journal lists public Exhibitions belonging to it.

Exhibitions use one [canonical editorial contract](../content/exhibitions.md): title, independent `organizer` and physical `venue`, address (street/postal code/city/country), structured **partial-precision** start/end dates, optional exact-date/time or time-only Vernissage (with preserved authored-text fallback), rich description, external URL, Gallery and Map. The available opening date/text remains part of the public exhibition record even after the opening time passes; the former `show_vernissage`/expiry description does not match the current model. The date-only chronology, organizer byline and geocoding responsibilities must not be inferred from one legacy `venue` string.

Street is stored/displayed separately from city/country; public address composition avoids duplication.

#### Gallery

Gallery is an explicit per-Exhibition presentation feature.

- `gallery_enabled=true` permits ordered structured Gallery usages to render publicly subject to normal entry/node/media readiness;
- `gallery_enabled=false` hides Gallery presentation without deleting usages;
- disabled Gallery assets remain referenced but are not publicly deliverable merely because the Exhibition is published;
- Cover publication is independent of Gallery enabled state.

#### Map

Map is an explicit per-Exhibition presentation feature.

- `map_enabled=true` requires valid geodata;
- public Map visibility is not inferred merely from coordinates or timing;
- there is one content-responsive public dialog, with no editable map aspect-ratio or per-entry shape;
- `ExhibitionMapPresentation` owns canonical map source/presentation data;
- public dialog and editor preview consume the same coordinates and URLs, though each has its own visual composition;
- a future Rich Text map embed must reuse that renderer/contract rather than create a second mapping technology.

### Public Blog Journal stream

Blog and Exhibitions share the canonical Journal owner, publication/preview
query, structured Cover/Gallery media, rich-text rendering and editorial
audit/notifications, not a forced identical public layout. Blog's index is
an editorial stream: publication date (when set), linked article title, optional
cover, persisted excerpt (or escaped text-only extract), and an explicit
**Read more** link. Blog detail is its own readable article with date, title,
original image/media credits, sanitized body, ordered Gallery and a preview-safe
return link. The Blog index is a reading sequence with fixed serif typography,
compact original-ratio covers, bounded excerpts and explicit article links.
Each Blog entry owns one cover alignment (Left by default, Center, Right,
Float left or Float right) and one whole-percent size from 25 to 200 (100 is
the normal context size). The same controls govern index and detail; the
index retains its compact base size while detail retains its larger reading
size. There is no automatic alternating placement. Non-floating covers sit
on their own line; floating covers allow text to flow beside and below the
uncropped image. Text-only entries create no empty cover slots. A content-fit
threshold removes floats while retaining side alignment and size, without
changing fonts. The gallery and return link clear any cover float.

The common Public frame style is independent of the Journal composition.
Only the configured **Plain** or **Backing** treatment of the shared Menu and
Page surfaces belongs to the outer shell in `public-presentation.css`.
Blog index and detail covers are unframed; the experimental double-line mounts,
shadows, corner strokes and additional decorative rules around entries,
headings, galleries and return links are removed. Authored illustrated
entries, text-only entries, natural spacing, typography, and the article
reading layout remain intact. Existing semantic link styling and keyboard focus
outlines are not decorative frames. Gallery artwork images and labels remain
separated by natural white space. Collapsed Exhibition entries remain
undecorated; expanded entries retain at most one subdued shared-boundary rule,
without a rule above the first or below the last item or doubled separators
between expanded entries.

Do not restore rejected headline washes, Exhibition date marks, heading
backgrounds, open-body corner strokes, tinted fact panels, numbering,
date-axis nodes, graphical stickers, clipped corners, rounded card frames,
repeated borders, fake old-paper textures or extra Admin controls. Neither
Journal view renders a timeline. No artwork is cropped or covered. The artist
name and navigation retain their independent layout owners. These presentation
choices do not alter Journal storage, publication or media contracts.

The Blog index and full Blog article temporarily suppress all visual
copyright **notices** on structured Cover/Gallery images (both inherited
General notices and explicit notice overrides). Separately authored media
credits remain attached to their figures via `JournalMediaRenderer`. This
only changes display on Blog; persisted copyright modes, authored overrides,
the General setting and Publication history remain intact. Exhibition index
continues to suppress only inherited General notices, retaining explicit
copyright overrides and credits beside its works.
The previously removed Exhibition index footer stays absent; Exhibition gallery
presentation is otherwise unchanged. Rich Text keeps its existing authored
content and embedded media rules. The optional site footer is separate from
Journal entries and never adds individual Artwork copyright notices.

Blog gallery presentation is an authored per-post setting with five options:
`sequence` (the existing uncropped, vertical image sequence, preserved as the
default for old posts), `grid`, `mosaic`, `slideshow`, and `carousel`. This persisted
setting is validated and updated through the canonical BlogEditorialService,
exposed through the common Journal Editor, and stored in both tracked
Publication schemas. `JournalMosaicColumns`, the shared `journal-gallery`
Blade component and the existing slideshow JS own all gallery arrangements.
Artwork images remain uncropped. The complete Blog detail is now an editorial
folio with an unframed cover, structured rich-text reading measure, optional
gallery and return link; the independently selected shared frame style remains intact.

No second Blog model, route, content source, publication path, editorial
action or settings control is introduced. Share only the outer-sheet identity
between Blog and Exhibitions; their internal editorial layouts remain distinct.

Journal typography has one fixed scale independent of the administrator's
chosen content width: Exhibition date 0.8rem, Exhibition title 1.34rem;
Blog dates 0.8rem, index titles 1.58rem and full-article titles 1.88rem.
Do not use content-width or viewport-relative title/date font sizing. Layout
may stack at content-fit boundaries, but the text does not change size. The
Public document explicitly uses 100% text-size adjustment to avoid automatic
mobile orientation inflation; the viewport still allows user zoom. Short
reading areas reduce excess vertical whitespace rather than type size.

### Structured Exhibition addresses

Exhibition Venue includes optional Street address, Postal code, City and Country.
The canonical public address joins postal code and city without repeating
location fragments, and Map geocoding consumes the structured components.
The 29 imported Vita/Exhibition rows originally retained an unstructured
`location_text`; normalize them locally with the preview-first,
local-only `php artisan exhibitions:normalize-addresses` and explicit
`--apply` only after applying the forward schema migration. Ambiguous
locations remain unchanged for individual review. Historic geocoding
coordinates are not silently rewritten, and no Admin action or publication
snapshot is forged by this maintenance command.

### Exhibition chronology and detail disclosure

The public Exhibitions Journal is an automatic exhibition chronology, not an unbounded
list of expanded media or a manually positioned list. Standalone and embedded
Exhibition lists share `ExhibitionChronology::order()` with Admin. Current,
dated Unknown, Upcoming, Past and undated entries are grouped and ordered by
their partial-date boundaries, with deterministic saved-ID ties; see the
[canonical chronology rules](../content/exhibitions.md#automatic-exhibition-chronology).
Historical partial dates retain their precision; Vernissage does not control order.

The closed entry presents the authored date, exhibition title and venue/place
as an open **exhibition catalogue**, not a timeline or a set of rectangular
cards. Dates and titles share the measured reading area with generous whitespace
and no fabricated image substitutes, vertical date spine or connection nodes.
One restrained separator exists between adjacent Exhibition entries, visible only when at least one of the neighbours is open. It is an independent flow unit rather than a disclosure border, so its width follows the available space at the boundary itself, including when a neighbouring Layout area ends within the preceding entry. No outer rule or duplicate stroke is rendered. The artist's manual exhibition order and
the fixed typography remain authoritative.

Exhibition Cover media now anchors the **left catalogue column**, followed by the authored **date and title/organizer** in a stable Media → Date → Title grid (source `dev@6007c0b2`), rather than an absolutely positioned picture at the far right or an image between date and title. The cover/date/title grid tracks are explicitly positioned and remain stable when opening or closing an entry: the title should not jump vertically or horizontally. At narrow container widths the cover stays left, while date and title stack in **two rows beside it**; the hidden preview remains in its grid track when expanded to prevent a heading shift. The expanded Cover begins at the **same left media edge** and uses a 260 ms transform-only reveal rather than animating page height or fading from transparent. The existing native disclosure opens immediately; its preview remains visible until the expanded image has decoded or a video poster/frame is available. Only the opened image is promoted from lazy loading. A failed image decode releases the ordinary error presentation without animation; a video retains its native controls while waiting. Reduced-motion preferences suppress the transform. The page-local Journal lifecycle invalidates asynchronous handoffs on close or navigation. A Cover can be an **image or video**. The single `JournalMediaRenderer::renderPreview()` supplies an existing canonical thumbnail/poster; a historical video without a poster uses an **inert, muted, non-playing metadata-only video preview**, never a second player or Viewer. The catalogue preview is decorative (`aria-hidden`, no click interception, no caption or duplicate credits), and the expanded original Cover retains its normal media, rights, Viewer/playback and narrative behavior. Empty Covers leave no fake image placeholder; summary titles, dates and native keyboard disclosure remain functional. The opened body supplies the extra space, not new top padding on the summary. **The responsive proportions, image/video cases, title stability and real drag/open interactions still require browser acceptance; they are implemented source, not a completed design sign-off.**

Optional material is exposed through independent native `details` disclosures
with the plain **Open / Close** control. Entries without additional material
render non-interactive summaries, and multiple exhibitions may stay open at
once. Opened bodies retain the existing cover/description/visit composition,
gallery modes, map dialog, media credits and external links. Their layout may
stack at content-fit thresholds, but fonts do not shrink.

Expanded content reuses the canonical cover, rich description, ordered
Gallery presentations (Grid, Mosaic, Slideshow or Carousel), vernissage, address and
external link contracts. Opened Exhibition folios compose their available
content rather than alternate images by row parity:

- A cover paired with vernissage, address or map/external actions uses a
  responsive, two-column image-and-visit composition if the actual content
  width supports it. At narrower widths those items stack naturally.
- An unaccompanied cover stands alone without a fabricated empty partner
  column. Text-only entries align their information with the title column.
- When a cover and long-form text coexist, prose starts beside the image
  on a sufficiently wide content surface and continues underneath it. The
  float is limited to a readable 41%-wide image rather than forcing text
  into a very narrow parallel column. At narrow content widths the complete
  feature stacks. Facts and media-rich descriptions retain their own
  formatting context. The feature clears its cover in normal flow; the following
  gallery follows the same text axis as Venue and Address while the cover is
  arranged beside the text. Without a cover or at stacked widths it uses the
  full body width. The optional Map action stays with visit information
  and opens the established on-demand dialog; only external destinations
  carry the external-link icon.
- Grid preserves the authored row-wise order. Mosaic uses stored source
  width/height to distribute images across two balanced vertical lanes
  before rendering. A modest offset and unequal column widths distinguish
  Mosaic as a deliberate editorial arrangement. Images and captions remain
  uncropped and are not moved by client-side JavaScript. Within each lane
  authored order is retained, but the visual composition is not a strict
  left-to-right reading of the global image sequence.
- Slideshow and Carousel retain distinct authored choices and share the
  stepped-gallery navigation and caption machinery described below. Media
  retain their authored `position` values; the shared viewer and playback
  owners remain independent.

### Shared Journal gallery media sizing and stepped presentations

**Source reviewed at `dev@f19ebc7f`:** `JournalMediaRenderer::render()` emits the canonical thumbnail or video poster dimensions. For a visible nonempty caption and positive dimensions it adds a numeric `data-journal-media-size` key and a deduplicated, nonce-authorized rule to the existing `public-component-styles` stack. Without valid dimensions or a style nonce it omits that sizing rule. Sequence, Grid and Mosaic use the constrained media width (intrinsic dimensions, available width and height cap); captions use inline-size containment and wrapping, not intrinsic sizing of the figure. No new asset, rights record or unconditional caption is created.

Slideshow and Carousel share `journal-presentation.js` but not their outer geometry. Both keep a stable stage across slide changes and center contained media, with an ordinary 67% viewport-height stage capped at 32rem. Short stages can
use up to 20rem when space below the measured header and gallery controls
allows it; the reading viewport bounds this allocation. Carousel retains this stage height; Slideshow reduces it to the tallest media that can actually fit its available slot width (including caption allowance), capped by the same height limit. Slideshow reserves external arrow rails and a counter above the stage (no counter/header for a single slide); at narrow container widths arrows join the counter above the media. Its stable width is calculated from the widest aspect ratio of the **whole set**, the independent CSS height limit, reserved caption space and rails, bounded by the 42rem maximum and available space. The resulting slot width determines its stable fitted height from the canonical media dimensions. Unknown legacy dimensions retain the safe CSS fallback until dimensions become available. Neither axis is derived from the active item. Carousel retains its distinct center and side tracks only where the actual content lane can fit them. Below 34rem it renders the existing full-width Slideshow with arrows and counter above; from 34rem it renders three positions, and from 48rem it can render five when at least five media exist. Fewer than three items always render as Slideshow. The thresholds reserve complete center, arrow and preview tracks; neither a viewport category nor a second persisted setting selects the presentation. One navigation index, controls and media sequence survive a layout change. Manual navigation supports the arrows, keyboard arrow keys and horizontal touch swipes on the active Slideshow image without taking over vertical page scrolling or native video controls; no automatic slide advance is added.

The shared navigation observes only active captioned media for caption fitting, coalesces updates with `requestAnimationFrame`, and computes painted width from its box and actual aspect ratio (including letterboxing). The moving gallery also observes its parent width so the same layout decision is reconciled when a closed disclosure opens or its content lane changes. The left-aligned caption normally wraps within that width; exceptionally long
text may scroll within its 40% stage-height cap. In shallow viewports, a readable
adjacent caption can use spare horizontal room instead, bottom-aligned with
the complete image. The whole-set slideshow fit reserves this room before
choosing its stable stage; a carousel retains its fixed center track. An
adjacent caption may scroll within the full stage height. The existing grid
minimum is bounded by the actual container width, including embedded columns. Only active slides are interactive; hidden/peeked videos pause. Neighbor image preparation is bounded to current/adjacent positions (two on either side for five-position Carousel), not an unconditional eager preload of every item. The disposer removes listeners/observers, cancels pending frame work and clears temporary sizing properties. Browser checks remain open for initial hidden Exhibition disclosures, legacy video dimensions, long rights text, viewport changes, 3/5 positions, keyboard navigation, and lifecycle cleanup on page swaps. No browser timing or layout acceptance is asserted.

No new Administration customization, Exhibition detail route or duplicate
media source of truth is introduced.

The existing MediaAsset copyright modes remain authoritative. Exhibition
index images retain authored credits and explicit per-asset copyright overrides
beside the corresponding work, but repeated *inherited* General copyright
notices are suppressed. There is no generated Exhibitions-page copyright footer.
The Blog index follows this same presentation policy. Full Blog articles and
other unaffected surfaces keep their current credit behavior; an explicit
No notice remains silent. No stored General or per-asset copyright data is
removed, and source attribution is never inferred from an image filename.

Enabled Exhibition maps remain available for past, current and upcoming
exhibitions. A single **Show map** action opens a native, viewport-bounded
map dialog; inline map iframes, their Expand control, and nested map disclosures
are retired. The dialog presents the exhibition identity, automatically adapts to the
available viewport, and gives access to OpenStreetMap/Directions.
The map dialog has equal inset margins and a bounded inner three-row layout
(header, map, footer) on phone and desktop, with no nested scrollbar. The public
document is scroll-locked only while that modal is open, retaining the shared
single stable native gutter; unchanged geometry remains a browser acceptance check. The map sizes its canvas from the
real available viewport, with
touch-sized zoom controls and container resizing handled through
`ResizeObserver` (no timers or polling); device rotation must not leave tiles
misaligned or the close/external controls outside the visible dialog.
The map uses a locally vendored, pinned Leaflet 1.9.4 runtime; the default
OpenStreetMap tile layer is requested **only after the visitor opens the
map dialog**, and it shows the required visible linked
**© OpenStreetMap contributors** attribution. OSM iframe extras (donations,
reporting, API terms) are not part of the new map UI; its tile attribution
is never hidden. The source files and BSD-2-Clause license live in
`public/assets/leaflet/`, served as same-origin static assets. The platform
continues to block `/vendor/`. The public Content Security Policy permits exactly
the OSM raster-tile image origin, not third-party scripts. There is no new
gallery/map setting, geocoding workflow, map-scroll owner, timer or polling.
A runtime, stylesheet or all-tile failure leaves the existing modal, explicit
location link and opener intact with an unavailable status. The failed map
instance is removed; closing and deliberately reopening retries the same
map. Both successful and failed modal lifecycles return focus to the actual
opener without requesting document scrolling. Asset loading and its failure
cleanup keep one shared promise for the script and stylesheet together.
The obsolete `map_shape` selector, shape-dependent public classes and shape
validation have been removed. The historic database column stays inert only
until Publication schema compatibility allows its coordinated removal.
The Admin's existing map preview still consumes the canonical Exhibition map
presentation service.

## Rich Text public rendering

Canonical Rich Text public rendering accepts validated **visual HTML** and historical Markdown through the one `SafeRichTextRenderer`. Visual input is sanitized on the server before rendering, with `RichTextDocument` handling legacy conversion only when editing; no second public renderer or unconditional backfill is introduced.

Embedded Storage images resolve through canonical `MediaAsset` IDs in both historical `media:<id>` Markdown and current visual HTML. `ArtistImageLayout` owns the six inline/float placements and optional caption without changing ALT, permissions or shared file identity. `SafeRichTextRenderer` resolves the current media variant and canonical public ALT, never an editor-only image URL. The [Editorial Rich Text contract](../content/rich-text.md) is the canonical owner of editor/layout formats; Public owns only permitted presentation and publication eligibility. Do not reintroduce a Markdown-only public rendering assumption.

## Custom Pages, CV and Contact

The public Legal page at `/legal` serves the published General texts as distinct
sections, with direct anchors such as `#legal-imprint` and `#legal-privacy`. It
uses the shared Page heading defaults and Custom Page typography, retains
the ordinary sticky menu, and gives fragments room below the menu and language bar.
An enabled page with complete English copy remains directly reachable during
the public site gate. Only complete language editions are selectable; the selector
is omitted when just one qualifies. Normal Footer scrolling does not gate Legal links
behind a separate gesture. General's **Legal page** control opens the independently
authored Working edition in the existing protected live preview. Contact and
attribution settings are separate from that editor. Nothing copies or rewrites
the authored documents into a second page record.

Custom Pages render the **current** `CustomPageSetting.blocks` document through the native Layout projection and [one structured-component model](../architecture/structured-components.md). A CV/Vita is ordinary Custom Page content, **not** a separate CV widget or an old six-type Image/List/Divider editor. The current supported components are Image, Video, Text, Layout, **Empty Space**, Gallery, Hero Artworks, Blog, Exhibitions and Contact. Every block has its own stable identity and saved `published` choice, while real Page eligibility and the ordinary Working-to-committed publication boundary remain independent.

A **Layout** contains one to four columns and one to twelve rows of named stable areas, with adjustable gaps, proportions/widths, and optional area-border divider styling. Component placements use `layout_area_id`; the public renderer projects children into those existing areas, preserving document order and content flow, instead of storing a second live nested array or manufacturing row-specific margins. Newly authored Layouts remain top-level; previously stored historical nesting is preserved only through the dedicated historical compatibility/restore rules. A standalone Image or Video has its own canonical media asset, alignment Left/Center/Right, 25–200% bounded size and decorative/ALT policy. It **does not own `image.children[]`**; historical Image+Text float groups were converted to Layout media/text areas at the migration boundary. Old Divider components are represented by Layout area borders, not inserted as a second public component type. **Empty Space** is a regular ordered Custom Page component with a configurable blank vertical height: whole numbers of `px` (1–2000) or `vh` (1–100), initially 80 px. It may be placed within an existing Layout area. It renders no content or heading, and its space is blank in Public and ordinary Preview; only the actively selected Stage draft may show a dashed editing outline. Height is based on the saved CSS unit, not an inferred device breakpoint.

An owned Gallery, Hero Artworks, Blog or Exhibitions embedded component references its **own template-matched child Page** through `page_id`. An asterisk component instead persists `reference_page_id` of an existing template-matched Page. `CustomPageEmbeddedContent` resolves either Page's real native Gallery/Journal/Hero presentation and eligibility; no parallel configuration is stored under the component. A reference never creates a child, modifies source publication or exposes unpublished source content. A one-time copy during owned Page creation creates independent content and retains canonical Storage asset references. The child has its own full Admin editor, listed below the Custom Page in the actual sidebar with dashed connector strokes and reached through the **Name cell only**. This remains true when the owning Custom Page is nested below an ordinary parent: embedded editor children are exempt from the one-level ordinary public Pages hierarchy, but they do **not** become extra public menu/submenu entries. The Pages management table and its ordinary drag controls do not independently manage these embedded editor children. Changes to the parent component's placement/Name are not authorization to overwrite separately edited child content. The public visitor sees the nested presentation only when both the component and the linked content are eligible; Preview's focused draft visibility does not change ordinary published state.

Contact is a single Custom Page component containing the contact form only. The form retains its independent security, persistence and delivery rules below. Author any additional links in a Text component. The retired Legal Disclaimer is shown as an invalid, delete-only component in Admin. Existing published instances keep rendering their General-owned text until explicitly removed and the change is committed. Use Rich Text with inserted Legal constants for new placements, or link to the standalone Legal page. Text uses the canonical safe Rich Text renderer, not a local copy. Layout spacing, responsive stacking and preview/public agreement must be checked in a real browser, including media orientation, 1–4 column widths, embedded page types, publication and native navigation. **Source review is not browser sign-off.**

Public Contact workflow uses English fixed UI labels and plain-text notification labels, CSRF middleware, a single named limiter with 5/minute/IP, 6/hour per HMAC-hashed sender address and 60/hour across the site (shared cache required), server-side validation (optional name up to 160 characters, required valid email up to 320 and a non-blank message up to 5000), and a hidden company honeypot. It accepts submissions only while an eligible published Contact Form is enabled, stores each received message, attempts delivery to the private recipient from the configured sender with the visitor's email as Reply-To, and returns a safe acknowledgement even if delivery fails. **180-day retention for database ContactMessage rows is implemented in source** using `ContactMessageRetentionService`, `contact:purge` (preview unless `--apply`) and the server platform's persistent daily maintenance trigger. It deletes by submission creation time in bounded batches, including read, unread and mail-failed records. Mailbox copies, backup archives and their separately defined retention remain untouched. Production execution of the previous schedule was observed; the replacement persistent direct-command service still requires coordinated deployment and runtime acceptance. The distributed-source quota limits total throughput, not bot identity, and can temporarily lock out legitimate messages; proxy trust, shared cache and production mail protection still require deployment review.

The public Contact acknowledgement is a single non-modal, fixed notification in the shared public layout, not inline form content. It confirms stored receipt (not guaranteed mail delivery), retains the status announcement and existing Matomo success event, dismisses after six seconds unless hovered or keyboard-focused, and supports manual dismissal. Its page-local lifecycle clears the notification and timeout on navigation. Custom Page heading separators render only for an explicitly selected `thin`, `subtle`, `strong` or `dotted` variant; missing attributes and `none` do not enable a line. Authored layout and heading dividers remain independent. These hotfix changes are source-reviewed through `90d98571`; visual and real mail-delivery verification remain open.

[PublicContactController](../../app/Http/Controllers/PublicContactController.php)
allows the shared submission endpoint only if the Committed site has an eligible
Footer form or Custom Page form. The Footer uses its committed visibility and
form settings. For native Custom Pages (including Home),
`CustomPageSetting::visibleComponents()` prunes hidden components and unpublished
ancestor Layouts; the form needs a visible published Contact component. When
neither path provides an eligible form, direct submissions cannot be used to
bypass publication. Working-only changes affect the protected preview and do
not authorize submission. [ContactWorkflowTest](../../tests/Feature/Public/Contact/ContactWorkflowTest.php)
covers the Custom Page boundary, committed recipient, validation and limiter.
Mail readiness checks local configuration, not remote delivery. A failed
delivery does not erase the stored message or promise delivery to the visitor.

General owns the public email and its optional icon, favicon, private Contact recipient and shared Legal copy. SMTP/DKIM/TLS remain runtime/platform secrets.

## Public media delivery

At the source-reviewed `dev@e1218132` boundary, `MediaPreviewVariant` is the **one** selector for a single available WebP image thumbnail or video poster of the canonical kind, validated against actual storage bytes; historical transform-profile metadata does not create multiple readers. New image previews use bounded libvips and video posters use FFmpeg. Historical GD regeneration and the separate cutover service are retired, not fallback Public runtime paths. Publication/readiness may reject missing or corrupt required previews; it must not silently fabricate eligibility. These facts are source-only: no Validation/Production media, browser or migration was touched by this documentation pass.

Only media valid for the requesting public consumer is exposed.

- private/quarantined/deleted originals are not public substitutes;
- required variants must exist where required;
- public routes do not expose arbitrary storage paths;
- references remain authoritative when content moves/detaches/disables presentation/deletes;
- being accepted into Storage does not imply universal public-consumer support;
- protected preview routes do not weaken ordinary public eligibility.

Structured Journal Cover/Gallery runtime ALT uses canonical MediaAsset ALT. Legacy Journal usage overrides are not runtime public authority.

See [MEDIA.md](../media.md).

## Deliberately not preserved

The target does not preserve insecure HTTP behavior, blanket legacy query dispatch, legacy admin/auth/session/SQL/upload implementation, warning/debug output, broken handlers, accidental DB order, public workshop/development surfaces, unsafe Rich Text or missing-media fallbacks that hide integrity problems.

## Acceptance

Public acceptance requires durable publication/routing/data verification, media integrity, viewer interaction checks, isolated Validation, representative browser comparison and explicit editorial/artist review before Production cutover.
