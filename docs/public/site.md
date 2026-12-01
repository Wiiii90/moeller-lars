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

Browser tab titles use the shared layout's `Page title - Lars Möller` format with one ASCII hyphen and surrounding spaces; empty or identical site-name titles use the site name alone. Authored title punctuation and the Admin title contract remain unchanged.

Public routing is driven by persisted typed Site Nodes rather than hard-coded legacy page/category names.

| Surface | Canonical path | Rule |
| --- | --- | --- |
| Home | `/` | Singleton Home presentation. |
| Gallery | `/{section-slug}` | Published Gallery Site Node backed by Gallery persistence. |
| Journal | `/{section-slug}` | Published active Blog or Exhibitions Journal. |
| Journal entry | `/{section-slug}/{entry-slug}` | Public entry belonging to matching active Journal. |
| Custom Page | `/{section-slug}` | Published structured Custom Page. |
| Artwork detail | `/artworks/{slug}` | Stable shareable Artwork view. |
| Navigation Node | none | Structural navigation only. |

Protected preview equivalents live below `/preview` and do not make draft/private content publicly discoverable.

Home is a protected `site_sections.is_home` page at `/`, not an independent editable page type. Its identity, top-level placement and publication are fixed. Home may use the same Gallery, Journal and Custom Page presentation/template system as ordinary Pages, but it may not act as a parent for new Pages. Ordinary top-level Pages may have one nested child level without a separate enable-setting; third-level nesting and self-parenting are rejected by the canonical Site Section model and order service. This is a source contract; the historical migration and browser workflow remain subject to independent acceptance.

Protected media equivalents live below `/preview/media/...`; authenticated preview may render unavailable-to-public assets without changing ordinary public-media eligibility.

## Publication and discoverability

Only publicly eligible content appears in public rendering/navigation/sitemap/viewer sequences.

- Home is public according to its active presentation/gate behavior;
- content headings are opt-in on Home, Gallery, Journal (Blog and Exhibitions) and Custom Page. The shared `public/page-heading` component renders the inherited or overridden heading, alignment and optional divider. **Pages Settings** controls site-wide heading visibility/alignment/divider. The Page Edit/Selected **Override heading** switch represents explicit local ownership (off = inherit every global value, on = use the page-local title/optional heading text, alignment and divider), not the globally resolved visibility. Home follows the same contract. **Custom Page Settings** independently controls headings for its content components; an individual component's Edit/Selected override switch behaves the same way, using the existing component Name as heading text. A stored local style remains explicit even when it happens to match the global default, so later global changes cannot silently change an overridden component. Page headings use one compact, readable serif editorial title in authored case, visually related to the menu and artist name without being a duplicate menu label. The shared heading has a reduced vertical footprint and no synthetic text-shadow. The saved alignment and divider choice remain authoritative; absent dividers create no implicit rule. The four existing divider styles (`thin`, `subtle`, `strong`, `dotted`) are drawn centrally in `custom-pages.css` for **both** headings and Custom Page Divider components: thin has a tapered graphite line, subtle a shorter faded impression, strong a single weightier stroke, dotted fine separated marks with soft ends. No redundant second navigation title, extra divider model or new admin controls. Journal index templates must not inject a second title or an implicit divider before their first item;
- Gallery/Journal/Custom availability follows Site Node publication state;
- Navigation Nodes have no content page;
- Journal entries satisfy active template + lifecycle requirements;
- draft/private content is only available through authenticated preview/admin boundaries;
- unknown/malformed routes fail safely.

A canonical media **reference** does not automatically mean the asset is publicly deliverable.

## Rights and privacy

Public HTML/media responses declare a TDM rights reservation with the
`tdm-reservation: 1` header and `/.well-known/tdmrep.json`. The public
`robots.txt` excludes documented model-training/data collectors while
preserving search indexing and the sitemap. These signals do not block
human access to high-quality Artwork Viewer originals. No additional
footer, menu entry, visual copyright overlay or quality downgrade is part
of this contract. Artist-authored texts may live on the About/Contact
Custom Page; Matomo consent is owned by the website, not the artist's
editable content. See `docs/public/rights-privacy.md`.

## SEO and metadata

- indexable pages have canonical HTTPS URLs;
- Empty Public Gallery, Exhibitions, Blog, Custom and Home surfaces are visually blank: public views do not output editorial placeholders such as “No artwork available” or “No exhibitions published”. Availability and publication filters remain unchanged; configured page headings remain independent content when enabled.
- sitemap follows current public model and excludes admin/preview/drafts/navigation-only nodes;
- `robots.txt` does not advertise private/admin/preview content;
- stable Artwork/content slugs support sharing;
- deliberate path changes may create redirect records;
- titles/favicon/meaningful ALT remain part of acceptance.

## Regional formatting and editorial language

`RegionalFormats` separates personal administrator language and display preferences from published site formatting. Each authenticated user independently selects an admin language and date, number, 12/24-hour time and named time-zone formats in the user badge's Settings action. The site instead uses General's `regional_format`, `number_format`, `time_format`, and `time_zone` fields on Public content settings; those editorial changes follow the existing Working/Committed publication lifecycle. Date-only values retain their authored calendar date, while timestamp presentation converts to the selected named time zone with historical and daylight-saving rules. Time zones come from PHP's IANA-backed catalog, not a manual abbreviation table. Public prose remains artist-authored and the public language remains English; a signed-in administrator switching language or region cannot alter Public formatting. Exhibition dates and Public numbers use `RegionalFormats`, while authored `date_text` and `opening_text` are preserved verbatim. See [Admin language and regional display](../admin/ui.md#27-administration-language-and-regional-display) and [Exhibition Editorial](../content/exhibitions.md).

## Analytics boundary

Public Matomo tracking is optional runtime config. Analytics failure does not block rendering/navigation/viewer/Contact.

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
retain native browser navigation. The canonical server routes remain the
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
or widths. The Frame presentation is independent of the SPA transport.

## Site navigation

The persisted `menu_type` is validated by `PublicAppearance::menuType()`. Its sole supported value at this source boundary is `cyclic_inline` (artist-facing **Cyclic inline**); this is an explicit configuration axis, **not** permission to add a second navigation renderer. Existing one-row root/child cyclic-window behaviors below remain authoritative.


Navigation is generated from the canonical Site Node tree and persisted order/publication status, not hard-coded page arrays, legacy category assumptions or a separate menu-visibility toggle. Published nodes appear automatically; unpublished nodes remain publicly unavailable. Published children of an unpublished parent are promoted to public root navigation entries. The configured Skip Home routing option remains an explicit exception.

Main and child navigation use **one visible row** in the common public shell: entering a parent switches the rail to that parent's child-level navigation rather than expanding an additional row. An icon-only Back control with a distinct corner-up-left SVG icon and a fine separator leads back to the main level; the parent name remains in its accessible label but is not printed beside the arrow. The separate left/right chevrons are reserved for cyclic whole-item navigation. If the parent has its own public URL, its page is the first item inside the child level; navigation-only parents navigate to their first routable child rather than inventing a page. The active parent or active child branch is rendered in its correct level by Blade on initial response, with no opening/closing animation or transition timer. The central menu rail retains the configured content/artwork width and its chevrons remain in outer padding. Every level uses one shared cyclic window algorithm: display only complete Site Node items, show no arrows when all fit, otherwise evict opposite-side items and refill remaining space. At natural width, menu entries retain their Site Node order and align to the independently configured Menu alignment (Left, Center or Right); cyclic overflow still uses the same whole-item window and distributes the visible items within its available rail. Alignment is presentation-only and never reverses link order. Visible windows survive ordinary internal page navigations via the destination-scoped session handoff, including the previous main window while browsing children; only a real width change may refit it. Selecting a page does not move its window. Child browsing uses the same selected, hover, keyboard and focus rules as main navigation; Escape or the explicit parent return action brings back the main level. No global outside-click dismissal, duplicated DOM menus, polling or separate child-selection algorithm is introduced. Overwide single items may wrap their own text. Public icons use explicit inline SVG paths instead of platform-dependent glyphs.

**Menu alignment** is a separate General → Appearance → Menu setting with
exactly three persisted choices: **Left**, **Center** and **Right** (default
**Right**). It is independent of Title position and title text alignment:
Inside-title Left/Right, Above, Below and hidden-title compositions may all
use any Menu alignment without implicitly changing one another. The main
and child levels inherit the same reading-axis choice. At Right, the child
Back action appears after the divider at the right edge and its icon mirrors;
at Left the Back action precedes the divider at the left edge. Center places
the child action, divider and links together on the central axis. Authored
site-node order and the separate cyclic previous/next arrows are unchanged.
`menu_alignment` belongs to the existing Working/Committed Public settings
and `PublicAppearance` validation; the earlier `auto` value is retired.
Existing `auto` data is converted once by
`2026_11_19_020000_retire_automatic_menu_alignment.php` to its former visible
left/right alignment, and the database default becomes Right. Check this
migration on isolated data before a real cutover; no migration execution or
browser acceptance was established by Dev Worker 7.

### Group destinations and explicit navigation

A Page of type Group Node has no public content route. `Prints` is a
navigation-only parent, with Gallery children `Etchings & Lithography` and
`Cyanotypes`. Clicking or keyboard-activating the group in the main menu
navigates directly to the **first published routable child** in its persisted
order (normally `Etchings & Lithography`). The destination's server-rendered
active state opens the contextual child navigation in the existing single row.
Other children remain available as sibling links; no Gallery landing page or
redirect route is created.

An ordinary parent that owns a public page instead links to **its own page**.
Its page is already the first entry within the child-level navigation; the
child list follows in stored order. Parent pages are never redirected to an
unrelated child. If no child is routable and the parent has no route, a native
button may still reveal its non-link child navigation without inventing a
destination.

Hover and pointer movement **never open** a child level. The previous
two-second underline countdown, animation-completion handler and decorative
navigation transitions are retired, not preserved as alternate interactions.
Links follow ordinary Livewire document navigation and have a native browser
fallback. The active branch opens in its selected level on route rendering;
there is no animated opening/closing. Escape and the Back control still return
to the main navigation without changing the current page; the same cyclic
whole-item window, focus and keyboard behavior apply on all widths.

## Public paper, title and surface composition

The Public paper has two Frame styles: **Plain** (default, no outer
decoration) and **Backing** (one complete sheet under each existing Menu/Page
surface). The same real `site-navigation-surface` owns the Menu paper at all
viewports, including expanded Artwork where only the navigation inside it is
narrower. `#content` owns the Page paper. Both surfaces use one shared
offset and the same absolute full-size `::before` underlay. A matching
`::after` repaints each existing front paper color above that underlay and
below real page content; it is not another backing sheet. No box-shadow stack,
route-seeded contours, clipped edge pieces or separate renderer remain. Their backing follows natural
dimensions and scroll behavior without relying on the other surface's width,
divider setting or connectedness. The Menu's underlay is offset toward the
top-left, rather than trailing below its sticky edge into the moving Content.
The shared Backing offset is a restrained `.22rem`; its rear color follows the corresponding validated Menu/Page surface with a subtle brightness reduction rather than using a fixed beige layer. The Menu rear sheet reaches precisely to the Menu's lower edge, although
its top is offset upward: the full-width sticky Header masks the overlapping
top of the Content underlay, and stopping the Menu underlay one offset early
would leave a false gap in a connected paper view. The extension ends at the
Menu border and never trails into scrolling content. A transparent Page
receives no backing. Document scrolling and the independent Menu-to-page
divider, background, gradient and width settings remain unchanged.

The stored `frame_style` column remains 12 characters and defaults to
`plain`. A one-way migration changes former Backing-bearing `layered`
and `continuous` values to `backing` and `contours` to `plain` in
Working and Committed settings. Immutable historical checkpoints remain
unchanged: the canonical `PublicAppearance::frameStyle` storage-read boundary
normalizes their old values, whereas new editor writes reject the retired
choices.

The artist title uses one shared, HTML-escaped plain-text value (default `Lars Möller`) for its visible label, home anchor and accessibility text. Hiding it removes its reserved Menu column/row. An unset title color inherits contextual ink.

**Title Position** offers **Inside menu** (`inside`), **Above menu** (`above`) and **Below menu** (`below`). Inside uses two physical Menu regions: **Left** places the artist title to the left of navigation; **Right** reverses their order, with the title to the right of navigation. Center is not offered for Inside. Above is a permanent first row within the Menu paper; Below remains a content-sized row outside it. Above/Below retain all three desktop alignments. If an Inside title cannot share one row with navigation, it stacks above. At viewports of 40rem or narrower, Inside always stacks and follows Responsive alignment (Left/Center/Right); a fit-driven stack on wider screens still follows desktop Alignment. One public-header initializer measures actual Menu width on resize and font load without adding timers, scrolling containers or parallel positioning code. Working and Committed settings with the retired exterior position are migrated once to Inside; immutable older checkpoints remain readable via the canonical position normalizer.

An Inside title uses its **intrinsic text width**, not a hard-coded one-third
share of the menu. A fixed `1.5rem` gap separates the title and the
available navigation region, and the existing fit decision stacks the title
when its width plus that gap and a `15rem` minimum navigation region
cannot coexist inside the configured content inset. The compact
`40rem` viewport rule still stacks unconditionally. The public stylesheet
and `public-header.js` measure the same shared gap, avoiding a
stack/unstack feedback loop. The title's reading edge and cyclic-arrow
tracks use the same `--public-content-inset` as the page. The cyclic
arrow tracks may occupy the outer padding gutter without shifting the title
or the actual first/last links.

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


**Menu to page** supports five validated storage keys and the
existing independent Divider color:
- `fine`: **No divider** — no drawn line; when geometrically compatible,
  Menu/Content use a single structural paper frame.
- `menu`: **Menu divider** — one line across the Menu's white paper
  width (never the whole viewport), followed by a sticky-owned gap.
- `full`: **Full-width divider** — one line across the viewport
  followed by a sticky-owned gap.
- `separate`: **Separate surfaces** — individual Menu/Page backing
  and a sticky-owned gap, without additional divider.
- `full_gap`: **Full-width divider and separate surfaces** — a
  viewport-width line centered between independent surfaces.

Global **Frame style** offers only **Plain** and **Backing**.
The shared Public stylesheet owns both presentations on all pages; browser
acceptance is still required across Gallery, expanded Artwork, narrow and
long-page views and all divider configurations.

## Global public appearance surfaces

General is the authoritative global editor for three public background
surfaces — **Background** (outer viewport), **Menu** (both navigation
levels) and **Page** (content backing) — plus independent **Title** text
and **Divider** paints. All five share PublicAppearance's validated
Solid/Linear/Radial/Conic configuration, each optionally repeating with
2–12 positioned color stops. Linear uses the shared numeric/rotary popover control; Conic has a start angle and
center; Radial has a center and circle/ellipse shape. Repeating uses an
explicit span (pixels for Linear/Radial, degrees for Conic) so repetition is
visible. Missing JSON stop lists preserve the legacy two-color appearance.
The existing Page width and Content padding remain separate layout parameters.
Frame style is a separate validated presentation option; gradients remain
independent of that exterior edge treatment.

The `PublicAppearance` domain validates and projects all five paint definitions. Each can be independently disabled to inherit the existing public defaults without deleting its configured type or colors. The existing mode column stores an inactive `off:<mode>` variant; no new persisted flag is needed. Historical null modes retain their prior meaning, including legacy title/divider solid colors. Page-only Transparent remains a distinct active choice.
`PublicSiteContext` uses the existing committed-versus-preview content read
context; the public layout injects only normalized CSS custom properties into
the nonce-protected style block. Absent Menu/Page settings keep the original
white presentation. These surfaces must not introduce a second CSS-injection
pipeline, new UI color picker, uncommitted public state or browser timers.

The shared global CSS custom property `--public-content-background` provides
the default for every page. A future Pages editor may supply an optional
per-page override at the page content boundary, falling back to the General
value whenever unset; do not add those controls or per-page persistence as
part of the global General editor. Menu remains globally owned by General.

## Appearance editor control presentation

General's editor controls follow the [shared Admin paint-panel grammar](../admin/controls.md#public-appearance-controls-source-to-dev2ad31502ea4e); the public rendering and committed/Preview boundaries remain specified here.

## Public artist title gradient

Title is a **text paint**, not another panel background. Its previously
supported `header_name_color` remains authoritative for Solid. An unset color or explicitly disabled paint uses the existing CSS `--public-title-default` inherited color in each title-placement context. Historical null mode with a stored solid color retains that color. Only an explicitly selected gradient emits
`--public-title-paint` into the same nonce-protected public layout style and
activates `site-header--gradient-title`; the artist-name anchor clips that
validated CSS gradient to glyphs. No gradient-specific layout, polling, or
separate editor/normalizer is permitted. Every public title placement uses the
same shared rule, and forced-colors accessibility falls back to plain text.
The new title settings exist in both Working and Committed schemas.

## Menu-to-page divider paint

The existing `header_divider_mode` selects **whether** and **where** the
separator is drawn (none, Menu-width, full-width, separate backing, etc.).
In General → Appearance → Menu, **Divider color** is listed below Menu
background and uses the **same** Solid/Linear/Radial/Conic + Repeating editor
and compact color-stop list as the other global appearance paints.

The existing `header_divider_color` column is the **sole Solid color**.
The independent `header_divider_paint_mode` and validated
`header_divider_paint_gradient_*` fields describe optional gradient
painting without introducing a second solid-color record.
Unconfigured gradient mode retains the previous public divider color; explicitly disabling Divider color restores the inherited default without changing whether or where the divider is drawn.
For gradients, `PublicSiteContext` emits only validated CSS variables
within the existing nonce-protected public style. Menu-width dividers
paint the existing navigation border; full-width dividers use their
existing single pseudo-element line. No additional DOM separator or
alternate public styling pipeline may be introduced.

## Responsive/artistic presentation

The public site preserves the currently accepted Lars Möller visual character: artwork-first presentation, typography, spacing and restrained header/navigation/content treatment. Legacy breakpoint values are historical evidence only and are not target layout authorities.

Responsive behavior is content-driven across **Wide**, **Compact**, **Narrow** and **Minimal** states. Exact thresholds are chosen where the current composition would otherwise stop fitting cleanly rather than from named device classes.

- preserve the accepted wide/desktop composition unless current browser feedback requires a presentation change;
- keep navigation usable by pointer, touch and keyboard through narrow phones;
- keep artwork media and authored metadata legible without horizontal page overflow;
- prefer progressive composition changes over shrinking typography or reproducing legacy breakpoint mechanics;
- feature-specific Journal, Custom Page, Contact and Exhibition content follows the same responsive system while preserving its own semantics;
- Public pages keep native document scrolling and a `position: sticky` header. The artist explicitly restored visible Public scrollbar chrome on 2026-12-01: a thin neutral-gray native thumb. The root reserves one stable native scrollbar gutter; the existing paper frame balances its actual occupied width with painted inline-start padding so the shared Menu/Page axis remains centered without white native reserve strips. Chromium/WebKit paint the real scrollbar track with the configured full-viewport Background paint; native color-only scrollbar engines and locked gutters retain a neutral gray backing. Forced-colors uses native system scrollbar styling. The fullscreen Artwork Viewer and native exhibition map only lock root overflow while open; there is no scripted width compensation. This applies to the shared Public layout, including its Preview, not the Admin document. There is no independently scrolling `.site-scroll-region`. The same effective-shell-derived length `--public-content-inset` defines the visible Inside title, cyclic navigation and Page reading widths, while `--public-shell-gap` sets equal, positive margins above and below the content at every viewport width. Public presentation CSS alone owns responsive public padding. A future artist-selectable scrollbar presentation is **not yet designed or implemented**; native wheel, keyboard, trackpad and touch scrolling remains available.
- Artwork metadata and its adjacent category/detail navigation remain on one horizontal footer row at Narrow and Minimal widths; text may reflow within a control, but the controls themselves do not stack simply because of a viewport breakpoint.
- The configured Public artwork maximum and shell width jointly determine a single fluid `--public-content-inset`: it never falls below the mobile minimum or exceeds the authored padding, and reduces continuously as the shell approaches the artwork width. Navigation rails and content padding consume the same viewport/shell-derived **length**, not context-dependent percentages; an Inside title keeps the author-configured reading inset and 44px left/right cyclic-arrow tracks even when arrows are temporarily hidden. Narrowing the viewport must not make an existing rail or artwork area wider, increase the number of visible pages through a geometry reset, or remove necessary overflow arrows. The 46rem threshold belongs only to feature content whose actual composition changes there; it must not independently resize the shared navigation controls, header title or shell padding.
- The Public shell and its responsive navigation rail continue to derive horizontal geometry from General's `Page width` and `Content padding` settings. This cleanup does not silently change those saved values, add responsive controls, or introduce another breakpoint-specific geometry owner.
- Populated Public sheets size intrinsically to actual content rather than forcing a viewport-dependent or `15rem` minimum on every route. Only a genuinely empty Gallery, Exhibitions, Blog or Custom section **without an enabled page heading** expands its white content surface to the bottom of the viewport, leaving `--public-shell-gap` above and below without an unnecessary scrollbar on adequately tall viewports. This is detected from existing rendered child elements; no controller-side duplicate empty-state flags or separate render path are introduced. Longer content retains natural document scrolling. Its vertical inset (`2rem`) and the equal external page margins (`.75rem`) do not vary with viewport width. Header title area (`4.7rem`) and type (`1.75rem`) retain a stable vertical footprint; only the established left-to-center title composition switch remains.
- Individual Artwork pages retain the General-owned `3.55rem` section-spacing token. Public Gallery lists now have their own larger viewport-aware Artwork gap and image-height ceiling, local to `public-presentation.css`; this does not affect Home or Artwork detail. CV-specific presentation rules live exclusively in `custom-pages.css`; generic Rich Text semantics stay in `public-content.css`. Feature-specific responsive composition remains local to its component stylesheet.
- browser acceptance includes continuous resizing through intermediate widths, not only fixed desktop/tablet/mobile presets.

Reliability/accessibility/responsive improvements must not replace the artist-specific composition with generic portfolio/card templates.

## Home presentation

Home content uses one of three templates:

- **Hero Artwork** — deterministic hero Artwork from eligible public Gallery/Artwork sources;
- **Under Construction** — explicit gated structured component presentation;
- **Custom** — ordered structured Home components.

**Skip Home is routing state, not a content template.** It can be enabled independently of the selected Home content template and may point at an explicit eligible published top-level page. When no explicit valid target is stored, the target is the next eligible published top-level public page after Home in canonical Site Node order. If no eligible target exists, `/` renders the selected Home template rather than redirecting into an invalid route or loop.

Changing the Home content template does not implicitly enable, disable or retarget Skip Home. Existing legacy `skip_home` template rows are normalized to Hero Artwork plus enabled Skip Home routing. **Show in public navigation** is a separate Home-only setting in Pages → Home Edit, using the retained `site_sections.show_in_navigation` field. It defaults to off: `/` remains accessible through the artist-title link without a Home menu item. Turning it on displays Home in the public menu only while Skip Home is disabled. Skip Home always suppresses the entry, independently of this stored switch. Other page types continue to use publication state alone for menu inclusion. This control never affects admin navigation, publication or the root URL.

Artwork selection uses canonical Gallery eligibility, Artwork date and explicit tie-break semantics. An Artwork-level `exclude_from_home` flag (false by default) additionally hides that Artwork from Home candidates without unpublishing it or changing its Gallery eligibility. A Gallery must still opt in with `show_on_home`. Existing explicitly selected Home IDs are retained in saved settings even while an Artwork is temporarily excluded; they are not pruned by the eligibility filter. The retired `featured_on_home` marker is historical migration data, not a current artist-facing selection override. Ambiguous invalid state is surfaced rather than resolved by incidental DB order.

- Hero Artwork Home uses the existing resolved eligible Home group and shared `artwork-card` renderer. `show_details` controls the artwork information label; `show_gallery_link` controls Gallery-link visibility when only one Hero is displayed; when `show_navigation` enables cyclic previous/next buttons for a group with multiple eligible Artworks, the centered Gallery link is always shown and follows the category of the currently visible Artwork, even if the single-Hero toggle is off; and `enable_viewer` allows or disables clicking the Hero media to open the existing Artwork Viewer. Artwork information and viewer remain independent switches in the existing Home settings; Gallery-link visibility has the navigable-group exception above. Existing saved defaults remain unchanged (information on, Gallery link off when unset, navigation off, viewer on). Without viewer activation the Hero image/video is not an interactive link. When navigation is off, only the current resolved Hero member is rendered. No new publication filtering or Home selection algorithm is introduced.


### Hero Artwork source-local metadata overrides

In Gallery → Hero Artworks, a Gallery name is a navigation link, while the
source group's **Edit** opens Hero-only source settings. The **Edit** action on
an individual Artwork opens **Edit Hero Artwork**. Its canonical **Activate
Override** panel permits source-local Title, partial Date, Material and
structured Dimensions; inactive overrides leave their stored differences
available for later reactivation while the Hero inherits the original Artwork.
A Hero edit does **not** change the source Gallery's Artwork or primary Media
File. There is no separate Hero Media File/ALT, source-field edit, freeform
Custom dimensions input, Restore button or individual copyright visibility
panel. General Hero display and copyright visibility remain in Hero settings.

`GalleryHeroConfigurationService` owns the sparse
`gallery_hero_settings.configuration.hero_artwork_overrides` map keyed by
`sourceId|artwork:artworkId`; `GalleryHeroResolver` and the shared Hero
Artwork card consume enabled metadata overlays after source ranking. Historical
freeform dimensions from an original Artwork remain readable; they are not
silently rewritten by the Hero editor. **Verification:** source-reviewed on
`dev`, not PHP-runtime/browser/user-accepted. Pending browser review includes
source-specific editing, off/on retention, intentional null values, original
Artwork immutability, Stage and public Preview parity, and responsive dialogs.

### Hero Artwork Admin Stage and source-list review (deferred)

The current source implements one shared split Admin Stage for Hero Artwork:
the candidate/settings editor is on the left and the full Public Live
Preview is on the right, using the existing shared responsive Stage
geometry. Candidate clicks and Random/Sequential Stage simulation update the
private preview; simulated timing is not a public rotation schedule.

In the Hero source table, the Gallery has a dedicated first row with its
own Gallery actions and selection. Expansion adds one separate row per
Artwork/Storage candidate, including the first; their actions and selection
remain candidate-scoped. Expanded rows form a single visual Gallery group
without internal separators, retaining only the boundary before the next
Gallery. The left editor rail no longer has a separate Hero-only background
paint; it inherits the shared Admin Stage. The shared Live Preview still
retains its own white canvas fallbacks; do not confuse those with the Hero
editor's background.

**Acceptance and ownership:** These statements describe implemented source,
not executed browser tests or accepted rendering. Before work resumes,
verify expanded regular/Dummy groups, independent Edit/Enable/Remove/
Selection behavior, compact action alignment, Stage split at desktop and
mobile sizes, clicked candidate and simulation synchronization with the
private Public Preview, and background appearance in light/dark themes.
Hero Artwork work was explicitly paused by the user on 30 November 2026;
no active Dev worker owns these deferred checks until the user assigns one.

Home Custom/Under Construction and Custom Page share a single ordered public
component renderer and the `CustomPageSetting` component validation contract:
Image, Text (Heading/Rich Text), List, Divider (Thin/Subtle/Strong/Dotted),
Contact and Legal Disclaimer. Published state is independent per component
and per List/Contact child. Preview may show unpublished rows; normal public
requests suppress them. Contact form submissions are permitted when a
published enabled Contact Form belongs to an active, non-skipped Home
presentation or an eligible published Custom Page. Home and Custom media
references (including List media and child Rich Text) use the canonical
MediaAsset reference/publication contracts.

**Inline video controls are consumer-specific in current source:** Home Custom/Under Construction and Custom Page Image/video components share the stored `video_controls_enabled` setting (**Show video playback controls**, default on), edited in their existing component dialogs; `CustomPageSetting::videoControls()` reads historical missing values as enabled. The shared `component-sequence.blade.php` renders native `controls` only for a non-decorative video when that setting is enabled. The central page-scoped autoplay/visibility owner still applies; hiding native controls does not introduce a second playback engine or suppress the Artwork Viewer's separate controls. **Journal Cover/Gallery videos now use an independently saved per-usage `video_controls_enabled` flag** (source `dev@97973406`). The existing `JournalEntryEditorSchema` exposes **Show video playback controls** on Exhibition Cover and each Blog/Exhibition Gallery media row; Blog Cover remains image-only. `JournalEntryMediaService` saves/retains the choice in the canonical usage row and `JournalMediaRenderer` emits native `controls` only when enabled. Existing or absent values default to **on**; `image_viewer_enabled` remains a separate image-only enlargement choice. These controls were source-reviewed, not browser accepted. The Gallery/Home Artwork renderer has its own optional sound toggle, which is distinct from native video controls. This is a documented difference in **existing** consumers, not a claim that a Journal controls option has been implemented or browser-accepted.

## Gallery delivery and loading

The Standard public Gallery is **server-batched**, not a complete Artwork list
with image-only lazy loading. `PublicArtworkQuery::categoryBatch()` reads the
canonical Gallery presentation order and public/preview eligibility; the first
response renders at most six Artwork cards. Subsequent six-card fragments are
requested through the same protected section route and appended by
`public-gallery-batches.js` as the user scrolls. The existing
`gallery_page` query and real `Load more artworks` link provide a
page-by-page fallback when scripting or automatic loading is unavailable.
The transport does not create another Gallery renderer: all cards use the
existing `artwork-card.blade.php` and shared
`pages/artworks/partials/batch.blade.php`. A small ordered ID/position
outline supports deterministic lateral offsets and divider gaps without
eager-loading the media relationships for every Artwork.

The first two Gallery stills load eagerly (only the first uses high request
priority); all later stills use a single canonical `<img src>` with native
`loading="lazy"`, asynchronous decode and real thumbnail dimensions.
There is no separate `data-gallery-src` request queue and no duplicate
`<noscript>` image. `public-gallery-loading.js` retains the shared page
lifecycle for initial, cached, failed and newly appended images, and the
separate fitted Artwork-detail / Gallery-Hero consumers. The page-scoped
`public-media-playback.js` registers appended Gallery videos. The
Gallery-specific Viewer fetches the full canonical navigation metadata only
when opened; it can navigate Artworks not yet appended to the page.
All media requests continue through the existing PublicMedia revision/rights
selection and protected Preview routes.

The scrolling affordance is one accessible next-page link, progressively
enhanced into three restrained dots while requesting a batch. It keeps a
visible retry label after a failed request. Reduced-motion settings avoid
the dot animation. These are source-level implementation contracts, not
a substitute for runtime browser acceptance.

Public thumbnails are canonical, immutable WebP variants. Slow responses
or missing/preparing media cannot be repaired solely by adding scroll
batches; inspect actual network requests and media readiness before
changing publication, access, storage, caching or variant generation.

### Gallery index image composition

The Gallery keeps the authored Artwork sequence inside General's Content
width. Its current presentation values live on `.artwork-list`: an
image-height ceiling of `min(82svh, calc(100svh - 9rem))` and a vertical
Artwork gap of `clamp(8rem, 17svh, 10rem)`; narrow viewports use the
existing compact mobile gap. `GalleryPresentation::indexCardOffsets()`
derives five deterministic lateral placements without altering Artwork
ordering. Dividers and captions remain aligned to the canonical media track.

**The Artwork image/caption composition must have a definite width before
an image has loaded or decoded.** The intrinsic media size is not a safe
basis for an outer `fit-content` track while a caption is excluded from
intrinsic sizing via `contain: inline-size`. In that state, a tiny native
placeholder can shrink the composition and wrap ordinary Artwork caption
letters one per line. The existing Gallery stylesheet owns a definite
container-query-width budget; dimensioned items resolve the track from the
canonical thumbnail or video poster aspect and viewport media-height cap.
The link, media and caption share that stable track. Full-size media remains
uncropped and actual ALT text remains on its real image.

**Verification status (2026-11-21):** The user observed that server batches
appeared faster and requested the dots. The earlier duplicate-image and
native-lazy corrections did **not** resolve the brief vertical text in the
user's browser. Isolated Chromium reproduction identified severe caption-track
width collapse and showed that a definite composition width removes it in
that fixture. The later width fix (commit `03113241`) was source-implemented
but **has not been user-accepted or verified in the running application**.
Before calling it resolved, verify first paint, slow image responses, cached
and broken images, portrait/landscape widths, captions, mobile layouts,
Livewire navigation, no-script behavior, page batching, Viewer sequence
and inline video. The Testing workstream also needs to replace obsolete
tests that still expect the removed Gallery image-prefetch queue; Development
must not alter those test sources.

## Gallery and Artwork ordering

The persisted Gallery sort mode is interpreted by `GalleryPresentation`: Manual retains explicit positions (new drafts are placed first by the audited assignment owner), while Newest orders work chronology with deterministic ties. Reordering interactions are available only for Manual. Deleting an Artwork normalizes remaining Gallery positions within the canonical assignment service; removing an Artwork is not permission to remove a still-referenced MediaAsset.

Gallery presentation uses persisted Artwork `position` as authoritative order.

- deliberate reorder persists;
- IDs/timestamps/database order are not runtime fallbacks;
- moving Artwork preserves canonical media relations;
- unassigned Artwork is not part of public Gallery sequence;
- published Artwork cannot remain public through invalid/missing/unpublished Gallery relation.

Viewer previous/next follows the same public Gallery order.

## First-paint Artwork image readiness and shared viewer

When scripting is enabled, the canonical Artwork image remains in its pending state until its thumbnail has actually decoded; a real media failure transitions to an explicit error state rather than being silently treated as ready. This applies to eager and natively lazy Gallery images, Artwork detail and the shared Artwork-card presentation. `public-gallery-loading.js` owns the page-scoped Gallery image readiness and Artwork-detail decode/error transitions and is disposed during Livewire navigation. Hiding pending media is **not** permission to mask missing-media integrity failures or strip meaningful image ALT text. Stable Gallery media/caption sizing is owned by the composition rule above, independent of pending image paint. `public-spa.js` reconciles the saved Appearance presentation before showing initialized navigation; no default-style flash or second observer/polling engine should be added.

`PublicImageViewer` is the **single public image-to-viewer adapter** for permitted Home and Journal image occurrences. It safely renders Rich Text through the canonical `SafeRichTextRenderer` *before* decorating images with scoped viewer attributes. Journal structured Cover/Gallery and Rich Text use the same content viewer scope; image-only navigation is limited to that content context. Videos stay inline and a Journal image viewer must not expose Gallery Artwork detail-action links. The main Gallery Artwork Viewer retains its existing distinct Artwork/navigation context. Each content consumer has an explicit opt-in for enlargement; never globally make all images clickable merely because a viewer exists.

## Artwork presentation/media/viewer

Public Artwork exposes approved authored metadata and valid media.

Canonical originals remain authoritative; missing/corrupt/unavailable required media is readiness/integrity failure, not permission to choose unrelated fallback.

Informative public images require canonical ALT; explicit Artwork usage override takes precedence only where that consumer supports it.

Gallery Artwork primary media may be a canonical image or supported video. Inline Gallery/Home/Artwork videos use a single page-scoped playback owner (`public-media-playback.js`): muted looping video plays only while intersecting, the document and slide are visible, and reduced-motion policy permits it. Browser autoplay rejection is handled without a retry timer. An artist-enabled sound toggle is scoped by the Gallery/Home sound policy; the separate Artwork Viewer owns its own full-size player and navigation. Video uses the canonical immutable `video-poster-v1` WebP poster and its recorded intrinsic dimensions rather than an inline sizing workaround.

Artwork cards, Home Hero Artworks and Artwork detail pages use the shared unboxed `artwork-caption.blade.php`. The first line contains **Title, Year** (if present); the second contains **Dimensions, Material** (whichever is authored). Dimensions preserve saved cm/mm/in, while strict numeric legacy dimensions without unit use the existing editorial cm default and free-form text remains unmodified. Long lines wrap within the available artwork width without clipping or inventing missing fields. Optional MediaAsset file-rights attribution remains **separate from** authored Artwork information; the Gallery may align these as left/right regions under the media. Artwork descriptions stay separate on the detail page and follow the
available General Content width rather than the image-sized Artwork track
or an additional 36rem limit. Full Add and Edit Artwork use the same
Description panel with a persisted `description_enabled` switch and a
disclosure independent of that switch. Add starts enabled; the compact
Upload and Selected Stage do not expose Description. Disabled descriptions
remain stored but are omitted from the public narrative and
description-derived page metadata. Existing descriptions default to enabled
in Working and Committed. The narrative has no mandatory top divider.
Actual Artwork media and its metadata keep their independent centered size;
Museum description content follows below the two-column media/metadata composition.
On Gallery/Home Artwork cards the caption remains a detail link regardless of media viewer activation.

Individual Artwork detail pages preserve two **independent Gallery opt-ins**: **Expand landscape Artwork pages** and `portrait_detail_enabled` (portrait screen-height fitting), both OFF by default. Image orientation comes server-side from stored public thumbnail dimensions; video and nonmatching/square Artworks do not use either fitted image class. Gallery indexes, Home Hero and disabled Galleries retain General's ordinary paper/media sizing.

**Current source layout (`dev@74176c70`, browser behavior not yet accepted):** An enabled landscape or portrait image now adds the **same** `site-content--fitted-artwork` wrapper, with its own orientation class, so the page can distribute remaining viewport height between header/navigation, the image and naturally sized caption, narrative, divider and credits. The shared paper frame establishes a **definite** `height: 100dvh` for flexible image sizing but also has `min-height: min-content` so longer editorial content can extend the document (source fix `dev@74176c70`). The fitted Artwork detail uses a vertical flex layout and scales the image with `object-fit: contain` within the available width and height, without changing aspect ratio. Long authored text retains normal document scrolling rather than clipping itself or the credits. The image/caption footer stays in one centered media group; no separate detail renderer or new runtime image-measurement script is introduced.

For **landscape**, the available page/content width follows the viewport's public gutters instead of the older fixed **1000px paper / 960px image** envelope or General's usual artwork reading width; the menu keeps its own configured width and chosen surface gap. For **portrait**, the existing normal width is retained while flexible viewport height can enlarge the image within the remaining vertical space. Accordingly, do **not** describe the fitted image as always limited to its original pixel dimensions, or the old `calc(100dvh - 14rem)` maximum as active. Gallery-wide surface divider overrides remain separate from media fitting; the viewer stays a distinct presentation. **Verification remains open** for wide/tall images, short/long captions, optional narrative/credits, chosen surface gaps and mobile viewport behavior before declaring visual acceptance.

The shared `artwork-navigation.blade.php` keeps the Gallery name centered and both Artwork arrow targets on General's normal artwork-width track, even when a larger landscape image is displayed. Per-Gallery sequence-end choices remain **Disabled** (default), **Hidden**, or **Cyclic**; the latter wraps between first/last only when two or more Artworks exist. The original Artwork Viewer navigation is a separate interaction and remains unchanged. The responsive **main menu and submenu** arrows are distinct from Artwork arrows: on overflow their CSS grid reserves at least 44px for each arrow hit rail, preventing the buttons from being squeezed beyond the clickable area on smartphones. Whole-item cyclic stack behavior and no-overflow alignment remain owned by existing `public-navigation.js`.

Gallery Settings also control the shared Artwork caption/footer display: Artwork information (default on), Media File credits (default off), and effective copyright notice (default off) are independent visibility decisions. If rights are displayed, they appear on the opposite side from Artwork information; the Gallery can swap the sides. Values come exclusively from the canonical MediaAsset metadata and its configured copyright inheritance, never duplicated on Artwork; the existing public Artwork detail credit policy is not changed. Persist these Gallery settings in Working/Committed, with explicit public publication. Browser and migration acceptance pending.

Gallery Settings provide an Artwork ordering mode persisted in both Working and Committed: Manual (default, newly created Artworks placed first through the canonical audited Gallery reorder service) or newest Work date (year/date descending with deterministic tie breakers and missing dates last). The Admin and Public galleries use the same `GalleryPresentation::orderArtworks` query; drag/move actions require Manual. Existing manual order is retained when switching modes. Browser and migration acceptance remain pending.

Gallery Settings also expose an optional **Between Artworks** divider, defaulting to None, with the existing `DividerVariant` choices Thin / Subtle / Strong / Dotted. Its public markup reuses the exact `custom-page__divider` stroke styling already used in Home, Custom Pages and public headings, without a second set of gradients, colors or weights. The persisted option lives on `artwork_categories` in Working and Committed; public changes require explicit publication while preview uses Working. The Gallery's existing ordered visible Artwork collection produces precisely one divider between adjacent Artworks, never before the first or after the last; empty and one-artwork Galleries display none. Its gallery-specific spacing splits `--public-section-gap` equally above and below each divider, cancelling the usual card bottom margin only in divided galleries. Both the legacy undivided layout and the Gallery image buffering/viewer sequence remain unchanged.

Gallery Settings expose independent landscape expansion, portrait screen-height fit, Artwork page surface override and sequence-end navigation, without extra visible helper paragraphs. **Artwork page surface** is a Gallery-specific tri-state setting, stored as `artwork_page_surface_mode` on both Working and Committed Gallery records: **Follow General** (`inherit`, default) leaves the global header/divider presentation unchanged; **No gap** (`joined`) selects the existing General joined/fine mode; **Separate Surface** (`separate`) selects the existing separated Menu/Page surfaces. This override is applied **only** to the Artwork detail view using `GalleryPresentation::artworkPageDividerOverride()` and the shared `layouts.app` effective divider; it does not change the Gallery index, other Galleries, other routes or General's saved global preference. Preview uses Working state, while ordinary Public requires the Gallery change to be published. It is a layout choice, **not** a new divider-paint system, separate layout template or permission to add a gallery-wide gap.

Gallery Settings still expose sequence-end navigation without extra helper paragraphs. Both are persisted and audited in the existing Gallery editorial workflow and included in the Working/Committed publication lifecycle. The previous `landscape_detail_scale` column is retained solely as inert database history for compatibility with existing publication version schemas; no public or admin code reads/writes it, and no width form field exists. The former Folio motion engine and paper observer have no active runtime path; the canonical Plain/Backing implementation is owned solely by the shared Public presentation stylesheet described above.

The image viewer supports close/Escape, visible zoom, wheel/trackpad zoom, touch pinch/pan where supported, pointer pan when enlarged, previous/next with boundaries, viewport recalculation, loading/error state and correct accessibility/focus behavior. For video items, the same bottom Viewer toolbar replaces image-only zoom with event-synchronized Play/Pause, Mute/Unmute and an accessible volume range (0–100%). The native video UI retains seeking, playback speed and fullscreen, and both sets of controls operate on the same HTMLVideoElement. Video toolbar actions stay disabled until ready and after loading errors, and are removed from the accessible UI when returning to an image. The current volume and mute selection survive movement between videos in one Viewer session, resetting on a new opening; focused volume slider Left/Right keys adjust sound rather than navigating to another artwork. The top-right **Open artwork page** action uses the existing inline-SVG `arrow-right` from the shared public icon component, consistent across desktop and mobile. The distinct `external-link` icon remains only for links to external destinations such as exhibition sites and OpenStreetMap. Unused legacy double-chevron icon variants are removed rather than kept as alternative glyph implementations.

## Journals

Visible gallery credits follow the actual painted media width, not the surrounding gallery track. Sequence, Grid and Mosaic reserve the constrained thumbnail/poster width before decode; Slideshow and Carousel retain their fixed outer stages and align the active caption to the media, with exceptionally long captions scrollable within the stage. Captions are left aligned. Direct Storage Hero media uses the same Artwork caption row component and independent rights-side/visibility settings as Hero Artworks without inventing Artwork metadata. No caption is added where the consumer has disabled it. Full application browser acceptance remains open.

### Template switching

Blog and Exhibitions are separate content products sharing Journal placement/settings mechanics.

Switching the active Journal template does not convert/delete retained inactive rows. Public rendering exposes only the active template's eligible content; retained inactive content remains canonical editorial/reference data and can reappear when switched back.

### Blog

A Blog Journal lists only public Posts belonging to it and satisfying lifecycle/schedule. Body uses canonical safe Rich Text visual HTML or historical Markdown/media references. Structured Cover/Gallery media use canonical Journal media policy.

### Exhibitions

An Exhibitions Journal lists only `state=published` Exhibitions belonging to the active Site Section on an ordinary Public request. The protected Preview lists published Working entries. Only the authenticated Stage draft overlay may render the current unsaved target without writing or publishing it.

Exhibitions use one [canonical editorial contract](../content/exhibitions.md): title, independent `organizer` and physical `venue`, address (street/postal code/city/country), structured start/end dates, optional structured opening instant or date-free clock time and preserved historical text, rich description, external URL, Gallery and Map. Recorded opening details remain visible after their date; the former cutoff and visibility toggle are retired. The date-only chronology, organizer byline and geocoding responsibilities must not be inferred from one legacy `venue` string.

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
Illustrated entries alternate image side by illustrated-entry order; prose
flows beside and beneath an uncropped work. Text-only entries create no empty
cover slots. A content-fit threshold stacks the layout without changing fonts.
Blog index and article prose use the General-owned available inner Content
width; the older Artwork track limit (650px) and separate 38rem text cap
must not truncate Blog text or divider width.

Every Public page, including Home, Gallery, Blog, Exhibitions, Artwork detail
and Custom Page, shares the same artist-configured `#content` shell. Exterior
paper stacking is controlled solely by General's Plain/Backing choice at the
shared owner in `public-presentation.css`, not by Journal selectors or copied
feature-specific decoration. The Backing follows natural content dimensions,
including narrow viewports, and never alters artist backgrounds, reading
insets or media size. Blog index and article covers are unframed; the
experimental double-line mounts, shadows and corner strokes have been retired.
Gallery artwork images and existing labels likewise remain separated by natural white space.
Collapsed Exhibition entries remain undecorated. Expanded entries use at most
one subdued rule at a shared boundary, with no rule above the first or below
the last item. No duplicated separator when adjacent entries are expanded.
Neither surface gets framed records, date-axis timelines, decorative stickers,
repeated corner ornaments or new entry rules.
No artwork is cropped or covered.
The existing artist name and navigation retain their independent layout owners.

When Backing is chosen, each real Menu/Page surface gets one lower sheet.
Blog index entries and full articles have no synthetic corner strokes or
additional decorative rules around their headings, galleries or return links.
The alternating cover composition and reading layout remain unchanged. The
translucent headline washes, Exhibition date marks, heading backgrounds,
open-body corner strokes and tinted fact panels were browser-rejected and
removed. Do not restore them by accumulating overrides. Exhibition details
retain their existing artwork/visit/prose composition pending a separate
design pass. Do not revive numbering, date-axis nodes, graphical stickers,
clipped/castle corners, rounded corners, chips, repeated bordered entries,
fake old-paper textures, decorative bars, duplicated underlines or extra
Admin controls. Neither Journal view renders a timeline. The presentation is
reversible without changing Journal storage, publication or media contracts.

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
content and embedded media rules. The long-term site-wide copyright/footer
policy remains open for a separate explicit design pass.

Blog gallery presentation is an authored per-post setting with five options:
`sequence` (the existing uncropped vertical sequence and historical default),
`grid`, `mosaic`, `slideshow`, and `carousel`. Exhibitions offer Grid, Mosaic,
Slideshow and Carousel while preserving their Grid default and Gallery-enabled
publication gate. Both new and existing choices use the canonical editorial
validation, shared Journal Editor and existing Working/Committed
`gallery_presentation` string column; adding Carousel does not migrate or
change any existing saved selection.

**Slideshow and Carousel remain separate editorial presentation choices by explicit artist decision (20 November 2026).** They may evolve independently; they must not be collapsed into one Admin choice or coupled by an unrequested redesign. The current source reuses the shared Journal media/viewer infrastructure and a navigation owner where appropriate.

The shared `journal-gallery` Blade component and `journal-presentation.js`
own Slideshow/Carousel navigation. Slideshow and Carousel reuse a fixed,
responsive, uncropped media stage instead of allowing differently shaped
images to resize controls or following prose. Slideshow arrows use plain,
unboxed controls on reserved side rails outside the media; its unboxed media
counter lives above the stage. On tight content widths the arrows flank the
counter above, preserving usable image/video width and native video controls.
Slideshow media and credits form one centered vertical group; caption text
sits directly below its own image or video without the former fixed-stage
grid-row gap. The outer stage remains fixed across media switches.
Carousel retains its independent peek geometry and unboxed controls.
Carousel fills the available gallery lane, including the Exhibition text
column beside its cover at widths where that composition fits. The center
track is capped at 18.5rem and 55% of the lane, with two reserved 2.75rem
arrow rails immediately beside it. Remaining width is divided symmetrically
for uncropped neighboring artworks. With three/four media there is one
neighbor on each side; with at least five there are two per side, the nearer
receiving two-thirds and the farther one-third of the side track. Count,
not the retired 48rem/72rem breakpoints, selects the layout. Arrow positions
stay fixed as media change; previews are inert, hidden from assistive
technology and excluded from background playback. Carousel remains opt-in
and requires at least three Gallery media. Deleting down to one/two switches
the saved choice to Slideshow through the common Journal media owner;
historical invalid choices render as Slideshow until edited.

Slideshow uses one fixed stage width derived, when dimensions are available,
from the widest image/video aspect ratio across the *whole gallery*; the
layout and arrow position must not change on each slide switch. It otherwise
uses its bounded width. Both presentation modes place pagination above
media and credits closely below it, retain uncropped artwork and keep the
page flow stable across portrait/landscape changes.

`JournalMosaicColumns` continues to own Mosaic. The existing Gallery image
viewer, mixed image/video assets and optional Exhibition credits keep their
separate owners. No new model, route or persistence field is added. Browser
acceptance for varying artwork aspect ratios, caption lengths, small screens,
and video/Viewer navigation remains outstanding. **Qualification ownership:**
Testing Worker 1 (`testing` branch) must reconcile the current development
source and verify real Blog/Exhibition gallery navigation for 1–6 media,
count-driven three/five-slot layout at actual gallery widths, mixed image/video, rights credits,
carousel minimum-count save/reopen, modal viewer focus/playback and responsive
General Content settings. Source inspection and isolated synthetic markup
do not constitute passing browser tests. Docs Worker 1 (`docs` branch)
owns further source-to-document reconciliation when the accepted code is
transferred; no automatic cross-branch integration is implied.

Artwork images remain uncropped. The complete Blog detail remains an
editorial folio with an unframed cover, structured rich-text reading measure,
optional gallery and return link; the accepted external sheet silhouette is
retained.

No second Blog model, route, content source, publication path, editorial
action or settings control is introduced. Share only the outer-sheet identity
between Blog and Exhibitions; their internal editorial layouts remain distinct.

Journal typography has one fixed scale independent of the administrator's
chosen content width: Exhibition date 0.8rem, Exhibition title 1.34rem;
Blog dates 0.8rem, index titles 1.58rem and full-article titles 1.88rem.
Do not use content-width or viewport-relative title/date font sizing. Layout
may stack at content-fit boundaries, but the text does not change size.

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

The public Exhibitions Journal is an exhibition chronology, not an unbounded
list of expanded media. Its entries preserve the artist's manual
`position` order, including historical records with a free-form display date;
temporal state labels (Current / Upcoming) do not reorder that editorial list.

The closed entry presents the authored date, exhibition title and venue/place
as an open **exhibition catalogue**, not a timeline or a set of rectangular
cards. Dates and titles share the measured reading area with generous whitespace
and no fabricated image substitutes, vertical date spine or connection nodes.
Closed entries have no permanent separators; opened neighboring entries share
one restrained boundary line, without an extra line at the outer list edges.
The artist's manual exhibition order and fixed typography remain authoritative.

Optional material is exposed through independent native `details` disclosures
with the plain **Open / Close** control. Entries without additional material
render non-interactive summaries, and multiple exhibitions may stay open at
once. Opened bodies retain the existing cover/description/visit composition,
gallery modes, map dialog, media credits and external links. Their layout may
stack at content-fit thresholds, but fonts do not shrink.

Expanded content reuses the canonical cover, rich description, ordered
Gallery presentations (grid, mosaic or slideshow), vernissage, address and
external link contracts. Opened Exhibition folios compose their available
content rather than alternate images by row parity:

- With a cover, a single flow-root feature contains that cover, visit
  information and rich description. At sufficiently wide content sizes the
  cover floats at the left (up to 14rem, bounded by the existing title-axis
  tracks); text starts beside it and continues across the available reading
  width below the image. Below the content-fit threshold, the cover stacks
  naturally. No second rigid editorial column or fabricated placeholder.
- Without a cover, **all expanded content** (venue, address, actions,
  description and embedded Rich Text) begins at the existing detail body's
  left edge and uses its available width. The closed date/title overview
  retains its stable tracks even without a preview image.
- The optional Map action stays with visit information and opens the
  established on-demand dialog; only external destinations carry the
  external-link icon.
- Grid preserves the authored row-wise order. Mosaic uses stored source
  width/height to distribute images across two balanced vertical lanes
  before rendering. The two lanes begin **flush at their upper edges**;
  their unequal widths and independent image heights provide the composition,
  not an artificial top offset. Images and captions remain uncropped and are
  not moved by client-side JavaScript. Within each lane authored order is
  retained, but the visual composition is not a strict
  left-to-right reading of the global image sequence.
- Slideshow retains the authored sequence, has compact arrow navigation and
  the position centered above the image, consistent with the site's Artwork
  folio controls. Displayed images have a bounded, uncropped height.
  No large browser-default buttons, navigation row below the work, or
  new editorial presentation settings are introduced.
  The authored `position` values and editorial workflows remain unchanged.

No new Administration customization, Exhibition detail route or duplicate
media source of truth is introduced. Exhibition cover videos have an inert
closed-state preview; the preview's Play action opens the existing detail and
requests playback. The expanded video retains native controls for manual
playback and does not join the automatic muted/looping observer.

#### Exhibition design iteration: process failure and current baseline (reviewed 2026-11-03)

The artist has provisionally accepted the existing public Exhibitions layout
with real content, **not** declared the design complete or its current
composition the final artistic direction. The major failure of prior iterations
was **concept-to-implementation mismatch**: a substantial redesign and
noticeably different editorial rhythm were discussed and illustrated with
references, but the committed changes often amounted to a background,
decoration rollback, or the conditional `margin-top: 1.35rem` after one
image/no-image transition. The user did **not** request such a minor adjustment
as the final answer to a fundamental redesign. That rule was withdrawn.
This failure was **not solved** through a successful alternate composition;
do not claim a proven design improvement or a completed large redesign.

**Mandatory process correction for any future redesign:** first decide what
will *materially change* in the actual closed overview and expanded layout,
showing normal, coverless, long-text and gallery/video cases. Implement those
concrete structural decisions at the existing layout owner; review the diff
and a browser representation against the agreed concept, not just against
passing syntax or unchanged functionality. If the implementation amounts to
a minor spacing or color tweak, report it only as that and explicitly say
the redesign is **not delivered**. User constraints (artist-controlled
ordering, small previews, no extra page height, preserved workflows) are
boundaries for real design, not grounds for silently reducing the scope.
Do not introduce arbitrary per-item spacing based on the presence of media
or inferred exhibition importance; only the artist may supply an editorial
priority.

**Prior trials to avoid repeating mechanically:** a separate interactive
image stage with a secondary list, numbered catalogue with red accents,
persistent/double separator lines, and an isolated dark "Night Gallery"
were tried and not accepted in their presented form. They do not prohibit
future distinctly reviewed proposals. In particular, the warm
"Soft Paper" background gradients were **not intrinsically rejected**:
the user found them potentially attractive, but chose to return the default
to the site's centrally configurable white background. It was the pasted-on
image mats and shadows that the user wanted removed. Do not misrepresent
the earlier visual variants as the lesson; the central lesson concerns
unfulfilled design promises and misleading completion claims.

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
document is scroll-locked only while that modal is open, retaining the
shared stable native scrollbar gutters without changing the main content width. The map sizes its canvas from the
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
`public/vendor/leaflet/`. The public Content Security Policy permits exactly
the OSM raster-tile image origin, not third-party scripts. There is no new
gallery/map setting, geocoding workflow, map-scroll owner, timer or polling.
The obsolete `map_shape` selector, shape-dependent public classes and shape
validation have been removed. The historic database column stays inert only
until Publication schema compatibility allows its coordinated removal.
The Admin's existing map preview still consumes the canonical Exhibition map
presentation service.

## Rich Text public rendering

Canonical Rich Text public rendering accepts validated **visual HTML** and historical Markdown through the one `SafeRichTextRenderer`. Visual input is sanitized on the server before rendering, with `RichTextDocument` handling legacy conversion only when editing; no second public renderer or unconditional backfill is introduced.

Embedded Storage images resolve through canonical `MediaAsset` IDs in both historical `media:<id>` Markdown and current visual HTML. `ArtistImageLayout` owns the six inline/float placements and optional caption without changing ALT, permissions or shared file identity. `SafeRichTextRenderer` resolves the current media variant and canonical public ALT, never an editor-only image URL. The [Editorial Rich Text contract](../content/rich-text.md) is the canonical owner of editor/layout formats; Public owns only permitted presentation and publication eligibility. Do not reintroduce a Markdown-only public rendering assumption.

## Custom Pages, CV and Contact

Custom Pages are ordered structured components validated by `CustomPageSetting`. CV/Vita uses ordinary Image, List, Divider, Contact and Legal Disclaimer components, not a separate runtime widget. Root components and Image children remain independently publishable and reorderable through the same Admin row structure.

An Image marked `image_decorative` can own one ordered level of children: Text, List (without another image), Divider, Contact details (Email and Social links, not Form), and Legal Disclaimer. The Image editor controls media, size, independent Left/Right alignment and the Decorative flag; it never edits child content. Every child has the same complete Position, Type, Content, five Actions and Selection as a root component. Storage uses `image.children` solely for the parent relationship. Validation forbids child images, nested Contact Forms, image-bearing Lists and second-level nested content; the Legal Disclaimer remains unique across the page. Divider children are supported by the same persistence, Parent selector and native group-sorting contract.

The public image and its children share ONE native float formatting context. The selected Left/Right alignment controls the float side, independently of the Decorative flag; for a standalone Image it controls the image position without enabling text wrap. Children flow alongside the floated image while width permits and continue underneath. Following root components start after the Image group. The Custom Page root and page heading use the entire available General
Content width, not the 650px Artwork reading track. Images retain their
independent size and natural child text flow. The Custom Page renderer owns
ONE `--custom-page-component-gap` rule between adjacent components at both root and child levels: no type-specific trailing padding, no extra Divider margins and no special last-child spacing. Floated Images reserve horizontal clearance but **no bottom float margin**; the Image group's height and the standard following sibling gap supply the vertical clearance. This keeps top/bottom Divider clearance and Contact/Legal headings consistent without inserting blank spacer components.

The generic List presents each entry as a local two-column description-left/context-right row, allowing each column to wrap within its own width. The heading-to-first-entry separation is stronger than inter-entry spacing, and Contact details use compact shared label/value rows. Contact's platform selection reuses the existing Admin Toggle controls for each configured General profile; the old chip-based multi-select is removed. Visibility is still explicitly controlled by each Contact component, so adding a new General platform does not silently publish it. Deleting a General social profile cascades in the same transaction to all Custom Page and Home Contact selections, including nested Image children; the deleted platform is removed from stored selections and is not automatically restored when re-added. Hiding a configured General profile does not erase its existing Contact selection. Newly selected platforms must be available in General. An undated entry spans the available row. List Details and publication filters remain generic. Contact is one reusable Custom Page/Home component with full-width, vertically stacked Name, Email and Message inputs; form security and delivery behavior remain unchanged. The retired Contact Form `under_construction` presentation and status-text editor field must not reappear: a published Contact Form renders the real form, including old persisted under-construction entries; unpublished/hidden remains the only visibility control, and the submit controller no longer rejects a published form due to that obsolete flag. The Legal Disclaimer remains General-owned legal text with shared editorial heading typography; the component never invents legal copy.

Public Contact workflow uses English fixed UI labels and plain-text notification labels, CSRF middleware, a single named limiter with 5/minute/IP, 6/hour per HMAC-hashed sender address and 60/hour across the site (shared cache required), server-side validation (name 160, email RFC/320, message 5000 characters), and a hidden company honeypot. It accepts submissions only while an eligible published Contact Form is enabled, stores each received message, attempts delivery to the private recipient from the configured sender with the visitor's email as Reply-To, and returns a safe acknowledgement even if delivery fails. **180-day retention for database ContactMessage rows is implemented in source** using `ContactMessageRetentionService`, `contact:purge` (preview unless `--apply`) and a daily Laravel Scheduler registration. It deletes by submission creation time in bounded batches, including read, unread and mail-failed records. Mailbox copies, backup archives and their separately defined retention remain untouched. **Running scheduler/production execution and local tests are not verified**; activation requires checking the standard `schedule:run` operator, without deploying/altering server configuration in this workstream. The distributed-source quota limits total throughput, not bot identity, and can temporarily lock out legitimate messages; proxy trust, shared cache and production mail protection still require deployment review.

General owns public email/visibility, social links, favicon, private Contact recipient and truly global legal/public text. SMTP/DKIM/TLS remain runtime/platform secrets.

## Public media delivery

At the source-reviewed `dev@434975e1bd09` boundary, `MediaPreviewVariant` is the single selector for immutable image thumbnails (`public-v1`/`public-v2`) and video poster previews (`video-poster-v1`). New image previews use bounded libvips; new video posters are created with FFmpeg. Historical GD recovery remains separate. Publication/readiness may reject missing or corrupt required previews; it must not silently fabricate eligibility. These facts are source-only: no Validation/Production media, browser or migration was touched by this documentation pass.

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

**Open General presentation review:** On an isolated migrated Working/Committed
fixture, compare Menu Left/Center/Right against Inside Left/Right title,
Above/Below/hidden title, long labels, cyclic overflow and nested Back
placement at Wide and Narrow widths. Check Backing on connected/separate
Menu/Page, transparent Page, gradient colors, sticky scrolling, Gallery
and expanded Artwork. Confirm that changing Title or Menu values in General
persists and survives reload without visually snapping the Select back to a
stale value; an earlier report about Frame Style and Transparent Page was
not reproduced or resolved by source inspection alone. Browser/visual
acceptance and migration execution are separate gates, not inherited from
authored but unexecuted regression tests. The next **user-assigned General
Appearance development owner** owns source follow-up; the Testing workstream
owns isolated test execution when authorized.
