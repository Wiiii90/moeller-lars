# Admin responsive composition

Single responsive contract for all Admin workspaces; [Admin UI](ui.md) remains the common design entrypoint.

Admin responsiveness is driven by actual content pressure and **Wide / Compact / Narrow / Minimal** semantic states, rather than device names. Task components should respond to their own available container/workspace width; Topbar/Sidebar transitions may remain viewport-driven.

## Cross-surface responsive invariants

Responsive transitions are **monotone** for the actual content: when Sidebar changes to Burger, reclaimed space may **not** promote Dashboard, General, Pages, Gallery, Custom Page, Journal, Analytics, Storage or Activity to wider metric/toolbar/table/card/stage presentation after those components reached a narrower legitimate pressure state. Shell viewport and task container widths are distinct.

Use existing CSS/Alpine state for resize and presentation; do not send browser-width/resize changes to Livewire/Laravel, invent timers or polling synchronization. Preserve accepted wide/desktop composition until reviewed fitting evidence warrants change. Historical legacy-public breakpoint values are migration evidence only. A source review does not establish browser acceptance.

## Shared implementation ownership versus accepted task-specific behavior

These rules **do not create a second CSS/control implementation authority**. Shared controls, filter panels and toolbar geometry belong to [Controls](controls.md); shared table role order, split/fold classes, action/checkbox alignment and pagination belong to [Tables](tables.md); modal sizing and scroll lock belong to [Dialogs](dialogs.md). This contract records **which semantic content stays/merges/yields on each page**, not license to duplicate the corresponding primitive in feature CSS.

## Native select value readability

- The central native/select grammar in `layouts.css` and `task-surfaces.css` reserves the picker-icon rail and uses a one-line ellipsis only as the final fallback. Do not shrink type or overlay an arrow on the selected value to accommodate an undersized column.
- Give columns and toolbar filter tracks enough width for the longest ordinary selected label while the control is inline: Pages Template includes “Under Construction”; Activity Type includes “Archive / delete”. Pages gives Template the necessary width in Wide and removes that supportive column at its established Compact transition. Four-filter toolbars use the **same single filter-popover mechanism** when workspace width reaches 76rem; three-filter toolbars retain their 54rem switch. Never let longer labels force row wrapping or overlap the fixed action/Selection rail.
- Check both Light/Dark native select renderings and narrow widths after changing option labels. Do not duplicate select state or reintroduce custom select JavaScript.

## Shell/header geometry

- Header controls use one shared equation: **1rem outer edge + 2rem circular control + 1rem separation to header content = 4rem control rail**.
- Desktop/sidebar mode uses one globally centered horizontal workspace frame. Filament may center its internal page frame in the post-sidebar main area, but the visible admin workspace compensates that residual-area bias so its midpoint matches the **whole browser viewport** whenever Sidebar clearance permits. Sidebar participates only as a collision limit: as the viewport narrows, the centering shift reduces before the workspace could cross Sidebar + the canonical gutter.
- The desktop User control owns a fixed 4rem viewport/header rail: 1rem outer gap + 2rem circular control + 1rem inner safety gap. The desktop Main reserves this rail as a real right content inset so the User badge never overlaps workspace content while the viewport contracts; the User rail is not a second centering origin. The visible Selection count keeps its fixed circular size when moving onto the terminal checkbox rail.
- Desktop Header Notification is exactly as wide as the actual .admin-workspace content box, from its left to right edge, and never extends to the User rail or over the Sidebar. CSS anchor positioning (anchor-name: --admin-workspace-frame) makes the persistent Notification consume the real workspace geometry, including centered Main shifts and SPA navigation, instead of duplicating calculations in notifications.css or measuring it with JavaScript. The User badge stays outside the content frame.
- Desktop .fi-layout uses the document scrollport width (100%), never 100vw; fixed header surfaces and page content must not live in different scrollbar coordinate systems.
- In the burger shell, the desktop workspace frame is reset. Page content below the topbar uses only the canonical 1rem shell inset on both sides; Burger/User rails remain confined to the header.
- Header Notification remains between Burger/User controls and may therefore use different horizontal insets from burger-mode page content below it.

## Metrics

**Central geometry:** `.admin-metrics` owns Narrow as **three equal columns**, with dividers at 1/3 and 2/3, and Minimal as **two equal columns** with one centered divider (true 50/50). Feature code chooses semantic visibility/priority, not its own responsive spans or duplicate metric divider borders; no one-column metric lists. Analytics, Storage and Activity explicitly use full-cell columns 1/2/3 in Narrow and columns 1/2 in Minimal, rather than preserving stale spans that yield asymmetric geometry. These tracks do not force visual-stage breakpoints.

- Wide keeps the accepted single-row strip where it fits cleanly.
- Compact reduces non-essential detail before changing the grid.
- Six-metric strips normally move to a three-column intermediate grid before the smallest retained two-column grid. Track count and semantic visibility switch atomically; six visible metrics in a three-column 3+3 intermediate state is invalid.
- **Dashboard is an explicit exception:** Wide and Compact keep all six metrics; Narrow keeps exactly three semantic metrics (Visits, Published Artworks, Recent Changes); Minimal keeps exactly two (Visits, Published Artworks).
- **General uses 6 / 6 / 3 / 2** across Wide / Compact / Narrow / Minimal. Narrow retains Public email + Contact delivery + Legal; Minimal retains Public email + Contact delivery. Like Dashboard, General may enter the 2-metric Minimal state **only after the sidebar has collapsed to the Burger shell and the workspace itself is <=38rem**; a narrow desktop/sidebar workspace remains the 3-metric Narrow state. The first visible metric is determined semantically, never from its original DOM nth-child position; only the actual left visual cell loses its leading inset.
- **Pages, Gallery, Custom Page and Journal also use 6 / 6 / 3 / 2**, with semantic priorities:
  - Pages: Published + Unpublished + Galleries -> Published + Unpublished.
  - Gallery: Artworks + Published + Visits -> Artworks + Published.
  - Custom Page: Components + Visits + Views -> Components + Visits.
  - Blog: Published + Scheduled + Draft -> Published + Draft.
  - Exhibitions: Published + Current + Upcoming -> Current + Upcoming.
  - Analytics: Visits + Unique visitors + Tracked actions -> Visits + Unique visitors.
  - Storage: Original storage + Remaining + Files -> Original storage + Remaining.
  - Activity: Changes + Pending + Commits -> Changes + Pending.
  - Home Hero Artwork: Visits + Eligible Artworks + Candidate Group -> Visits + Eligible Artworks.
  - Home Under Construction / Custom: Components + Images + Media References -> Components + Media References.
  - Home follows Dashboard's state gating: the Narrow set is exact thirds across the full metric strip; the two-metric Minimal set is exact 50/50 and may engage only when the Burger shell is active and the workspace is <=38rem.
- Dashboard uses four effective presentation states only: Wide, Compact, Narrow and Minimal. The burger/mobile shell is not an additional Dashboard state; shell collapse may force Narrow but must never create a parallel responsive composition.
- Never reduce a metric strip to a one-column list.
- Minimal may omit a metric strip entirely only where that feature's own contract allows it; this does not override the Dashboard 6/6/3/2 rule.
- Metric importance is semantic; do not hide arbitrary nth children merely to fit.

## Toolbars

The canonical order is always **Query / Filter -> Task actions -> Selection**.

- **Every toolbar is exactly one row at every supported responsive state. Two-row toolbars are not allowed.**
- Search, filters and **Clear** stay in the Query/Filter region; Clear is not a task action. Filter-reset UI is always named **Clear**, never Reset, and uses the shared Clear icon/action primitive. While filters are inline, Clear remains inline. When the shared Filters overflow is active, the same reset action appears inside that panel and the inline Clear copy is hidden; Clear is never shown twice.
- Selection stays the terminal, visually distinct bulk-action region. Selection triggers use the shared multi-selection icon before the Selected label. The shared trigger-label container centers its contents, so an icon-only multi-action state is centered inside the same control field on Dashboard, Home, Pages and every other Selection surface without page-local offsets.
- Width pressure is solved inside that one row: redistribute ruler tracks, preserve readable filter controls, and compact task actions from full icon+label directly to icon-only or an explicit overflow action. **Hiding a label and leaving its old track width behind is invalid**: the same responsive rule must collapse that control/track so Search or adjacent content immediately receives the released space. Burger/sidebar collapse alone is not a task-action density trigger; reclaimed shell width may keep or restore complete labels until the actual control/table container is tight. Filter overflow is owned exclusively by `x-admin.controls`: three/four-filter toolbars move their existing filter controls into the shared Filters panel at Narrow pressure, two-filter toolbars do so only at Minimal pressure, and zero/one-filter toolbars remain inline. Consumers must not create page-local filter popovers.
- Never abbreviate action labels into fragments such as `O…`, `P…` or other clipped pseudo-labels. A visible label is complete; otherwise it is hidden and the accessible icon action remains.
- Filter popup placement is owned by the same Alpine controller in `x-admin.controls`: after the compact panel becomes visible, measure the actual panel content height and the free viewport space above/below its trigger; prefer a side that fits, otherwise use the side with more space, and limit the panel to the **actual** available height with its own scrolling. Also clamp the horizontal frame inside the document scrollport so it never overlaps the visible document scrollbar. No fixed-height guesses or page-specific positioning rules.
- The underlying Livewire filter fields remain the authoritative controls; presentation-only compaction must not send resize state to the server. The only Filters owner is `x-admin.controls`: the container query activates one popup layout with full-width, one-column shared fields and the same Clear action (no fake divider); when expanding back to inline mode, CSS *immediately* deactivates all popup properties and the existing resize handler closes the open state. Opening at Narrow then expanding must never reveal an additional Clear row or leave extra filter controls behind. Do not give child controls inline grid positions inside the popup or duplicate the filter inputs.
- Icon-only actions keep accessible labels/tooltips and semantic DOM order.
- Do not rely on uncontrolled flex wrapping to invent intermediate layouts.
- Pages, Custom Page and Journal use elastic one-row toolbars: Search absorbs spare width down to one metric cell; filters and right-side utility controls consume only the width they need, with action labels collapsing to icons before data/filter controls are removed.
- Gallery uses the same one-row principle in its custom toolbar; its Selection trigger still terminates on the shared Selection rail.
- Analytics, Storage and Activity follow the same one-row rule. Analytics has Search + Report + Range and stays inline until Minimal pressure. Storage and Activity have four filters, so Narrow replaces those four inline controls plus inline Clear with the shared Filters trigger/panel; Search stays directly usable and View/Selection remain terminal. Their action labels collapse to icons before the row may wrap.
- Home uses its native Gallery, Journal or Custom Page workspace (the former Under Construction template and independent Home component editor are retired); each reuses the appropriate content-minimum one-row pressure model rather than retaining a second Home toolbar. Historical Home-only toolbar geometry does not authorize another live workflow. Search is elastic, filter selects retain readable intrinsic widths, Clear is intrinsic, the active-template action group uses real content width, and Selection terminates on the checkbox axis. Filter and Selection headings are not rendered visually; the active template heading remains. Home Selection uses the same structure as Dashboard: multi-selection trigger and selected-count circle are separate siblings, with the count centered on the terminal table-checkbox rail. Settings + Add artwork/component + Preview and Selected compact as one density step under genuine workspace pressure; once compacted they stay compact through the Burger transition instead of re-expanding when the sidebar disappears. The three Home task icons are adjacent fixed control-height slots.

## Tables and Selection

- Journal's current split/fold states, action-rail compacting, single-line Date/Vernissage and identity-summary ellipsis are exclusively owned by the [canonical Journal table contract](tables.md#journals-splitfold-composition). This responsive index intentionally does not duplicate its widths or implementation rules.

- Ordinary admin tables do **not** use horizontal scrolling as a responsive strategy. Do not reserve horizontal-scrollbar space and do not merely hide a scrollbar over overflowing content.
- Fit tables by semantic column priority: essential, supportive, optional. Merge supportive information into a primary cell/second line or remove optional columns before the table would overflow.
- Tables may enter a narrower state earlier than metrics or stages because each component responds to its own available width.
- **Metric separators are the preferred soft alignment grid.** On a page with a six-cell metric strip, toolbar regions and major table-column boundaries should align to the same 1/6 separators whenever semantics and fit allow. Deviate only when content needs it; do not invent arbitrary tracks while a clean metric boundary is available.
- General Social Media uses the same six-cell ruler at Wide/Compact: Position + Drag + Platform end on 2/6, Profile URL ends on 4/6, Actions owns the final two cells. Platform is a direct shared inline select and Profile URL is a direct shared inline text control; do not duplicate either value into responsive metadata. A separate Edit action immediately before Delete opens the shared autosaving Small dialog for Platform, Profile URL and Position, with no Save profile action. A stable platform identity prevents later edits after reordering from targeting the wrong row. It uses the canonical social-links persistence/validation path rather than a second editor state. The row action rail is the shared fixed four-axis Move up / Move down / Edit / Delete pattern: each semantic action owns one stable slot so icon axes stay vertically aligned across rows. The Actions cell has the same terminal edge inset as the leading Position cell; no dummy Selection column is added. Under table pressure those same slots compact to icons before either editable field is sacrificed; Position/Drag become the shared fixed rails while Platform and Profile URL remain directly editable.
- Dashboard feed controls use real content minima rather than fixed state quotas: Search owns all remaining width; Type keeps only a readable intrinsic width; Clear is intrinsic and remains left of the Dashboard utility group. Dashboard keeps its heading, while Filter and Selection do not render redundant headings. Wide/Compact show Settings as gear + “Settings” and bulk Selection as multi-selection icon + “Selected”; at Burger/Narrow the two labels collapse and the Settings + Selection icons become one adjacent pair under Dashboard. The selected-count badge stays separately visible immediately after that pair and remains centered on the same terminal axis as the table select-all/row checkboxes. Invisible labels may not leave their former track widths behind.
- Dashboard table priority is fixed by content pressure, not one magic width: row Actions keep complete readable labels in four fixed semantic slots with invariant icon axes across every row; Pin/Unpin and Read/Unread must never move neighboring icons, and Delete must never truncate. Sender yields only around a 50rem table; Type + Date + Time fold together around 44rem or at Burger. Burger keeps that folded metadata composition but continues to show the four complete action labels while the table is wider than 38rem; only genuine table pressure at roughly 38rem compacts the same four axes to icons. Position/Drag, Title, Actions and terminal Selection remain explicit.
- Pages/Custom Page hierarchies protect Position + Drag geometry centrally; their square position badges must never be clipped. Pages owns the Dashboard-style 6 / 6 / 3 / 2 metric state machine, with the final 2-metric state gated behind Burger + <=38rem workspace. Its one-row toolbar is Search -> Type -> Status -> Clear -> Pages actions -> Selection; Filter and Selection headings are omitted, Pages remains, the visible bulk label is “Selected”, and the count is a separate terminal circle on the hierarchy checkbox axis. Pages action and Selection labels compact together under genuine workspace pressure and stay compact after the Burger transition; removing the sidebar must never make labels reappear. In icon-only state the multi-action icon is centered in the same control-height square as the neighboring task icons. In the Pages hierarchy, Template yields first. Page type remains an explicit editable column at every supported table width; do not duplicate it as Name metadata. The five fixed action axes compact to icons before Page type is sacrificed, stay compact through Burger, and never overlap neighboring axes. Custom Page never folds the Component dropdown into Content: it retains distinct editable Component/Kind and Content columns through all responsive states. Shared Action rails compact first, with meaningful content ellipsis only when required.
- Journal drops supportive media/publication/schedule columns before Status/Timing. Blog and Exhibitions keep their action rail icon-only before removing operational state.
- Gallery remains a contact sheet rather than becoming a table; it moves 3 -> 2 -> 1 cards while its control bar stays one row.
- Storage table drops Preview + Used in first; Type + Size fold into Media only at Minimal. Status, Actions and Selection remain explicit.
- Activity event/commit tables drop Who + Publication first. Minimal event view then folds Area + Type into Change metadata while retaining Change + When + Target + Actions + Selection; commit view retains Commit + When + Summary + Actions + Selection.
- Analytics detail tables remain fixed-layout/no-scroll and keep their report-specific six-cell distribution; identity cells absorb text pressure before numeric columns are removed.
- While the surface remains tabular, toolbar Selected-count, header select-all and row checkboxes share one terminal Selection rail at every responsive state.
- Preserve table semantics where practical; do not default narrow tables to card stacks.
- Shared table pagination is always one row: Per page left, result range centered, Previous/Next right. Narrow states may tighten gaps/padding but never stack the range above the controls.
- Do not reduce shared semantic font sizes merely to recover width.

## Visual Stages

**Stage geometry has one shared token owner and one consuming component:** [primitives.css](../../resources/css/admin/primitives.css) defines `--admin-visual-stage-height`; [stage.css](../../resources/css/admin/stage.css) uses that height and defines `--admin-stage-orbit-size` for the common orbit. Both remain canonical across responsive states; do not redefine those tokens in a breakpoint or add page-local alternative stage-height/orbit-size tokens without an explicit accepted contract change. Change component visibility/composition, not the central stage height. This does not authorize generic narrow vertical stacking.

Shared desktop stage geometry does not imply shared narrow composition.

- Never automatically stack the existing desktop panes vertically as the generic responsive solution.
- Every stage defines an intentional Narrow/Minimal composition for its own task.
- Preserve required operations and domain state; optional/redundant charts, distribution visuals and parallel previews may disappear.
- A narrow stage may become one focused surface and may use a small local presentation-only selector when equivalent views still need to be reachable.
- Sidebar/burger collapse is monotonic for Pages, Gallery, Custom Page and Journal too: removing the sidebar must never make metrics, columns, labels or Gallery card density jump back to a wider state.
- Analytics/Storage/Activity burger/sidebar collapse is monotonic as well: it must not reintroduce Geography, the Storage triptych, Activity Clock, wider table columns or denser Storage cards.
- General keeps the parallel Live Preview in Wide/Compact. Narrow/Minimal omit it and expand the single Appearance controls pane across the full stage. Page width and Content padding are ordinary General Appearance fields in that same parent form/persistence path; they must not live in a nested Livewire bridge or a detached pseudo-footer. The bounded Appearance pane scrolls when necessary but keeps its scrollbar chrome hidden. General has one container-owned Narrow composition (up to 64rem workspace) rather than a second viewport/Burger copy; the preview therefore cannot reappear or partially revert when the sidebar collapses. Live Preview fitting responds immediately to its ResizeObserver and must not animate width/height between observer ticks.
- General status metrics and the Appearance Stage share the same schema-backed stage block so only the canonical stage margin separates them; Filament schema gaps must not add a second vertical offset.
- General Appearance reuses the shared Stage switcher and has one active-tab-only expansion behavior; the fixed controls, Preview lifecycle and details are defined in [General Appearance Stage and Live Preview](#general-appearance-stage-and-live-preview).
- General Site icon reserves a stable field footprint whether empty or selected; media thumbnail appearance must not move the controls below it.
- General → Appearance → Global exposes one Frame style selector, and Menu exposes the five Menu-to-page options. Their rendered paper/contour semantics are owned by [Public navigation and frame](../public/site.md#site-navigation) and [global public appearance](../public/site.md#global-public-appearance-surfaces), not by an Admin responsive breakpoint.
- Analytics preserves its desktop Map (2 cells) + Geography (1 cell) composition through Narrow. Only Minimal removes Geography and lets Map occupy the full shared stage.
- Storage preserves Upload + Capacity + Distribution as three equal stage cells through Narrow. Only Minimal becomes the compact full-width Upload + Used/Remaining/Allowance + Refresh/Reclaim composition; donut and Distribution disappear there.
- Activity preserves Calendar + Clock + Next Publication as three stage cells through Narrow. Only Minimal becomes publication-first: Next Publication owns the full shared stage while Calendar + Clock yield; Pending/Preflight/current-live context and Review/Reset/Commit remain visible/reachable.
- **Dashboard keeps Storage | Activity | Analytics as three simultaneous stage cells through Wide, Compact and Narrow. Only Minimal may switch to the local Storage / Activity / Analytics selector and show one stage cell at a time.** The one-cell Dashboard stage must not engage before the burger/sidebar shell has collapsed; shell collapse alone must not trigger it either.
- Dashboard stage captions/facts remain visible and one-line through Narrow. Use deliberate compact labels/copy when needed; primary values and facts must not fall back to ellipsis. The Dashboard stage owns a smooth container-relative height; footer wrapping must never change graphic vertical position.
- Presentation-only switching stays local (CSS/Alpine); Livewire/Laravel do not track resize state.

### Editorial Editor/Preview Stages (current source through `dev@e1218132`)

Pages, Custom Pages, Blog/Exhibitions Journal, Gallery and Hero Artwork now share the **same Stage outer frame**: `admin-visual-stage admin-visual-stage--split admin-visual-stage--editor-preview`, a bounded editor pane and the canonical `x-admin.live-preview` pane. The reusable `stage.css` owns the 50/50 desktop editor/preview split, the **2:1 editor/preview split when the Preview is in a mobile profile**, the shared vertical divider, pane insets and equal header rail. Stage headings such as **Editor**, **Live preview** and Settings-related controls retain the common `admin-visual-stage__heading` and stage-tab/toolbar treatment rather than page-specific title sizing. The Gallery-specific `gallery-stage__workspace-tabs` and selected-item arrow rail are task adaptations, not separate Stage systems. A page may have New/Selected/Settings or Upload/Selected/Settings and its own domain data, but the outer geometry, header hierarchy and footer actions do not drift.

**One bounded scroll owner:** Every editor form and Settings pane uses `admin-visual-stage__field-scroll` with the shared header and tabbar **outside** the scrolling fields. The scrollbar is native, restrained, and its gutter is stable while conditional fields change; the common Stage form spacing is not corrected with per-feature margin patches. The accepted scroll-edge fade now belongs to **every** shared editorial scrollport, not just Hero Artwork: `stage.css` applies the bottom fade to the padding area without masking the scrollbar gutter. The mask is disabled while a native or fixed-position Select is open; MediaAsset picker/help remain on their established top-layer and fixed-position paths. **Do not solve a clipped popup** by expanding scroll overflow, raising an arbitrary feature `z-index`, or duplicating the fade in Gallery/Pages/Journal styles.

**Live means reactive, not static:** The single `x-admin.live-preview` component owns device profiles, orientation, fit/zoom/pan and `admin-live-preview-updated` refresh, with a `ResizeObserver` for dimension changes. A real editorial field change must refresh the applicable preview from the owning page mutation/state path, without requiring the user to close and reopen the Stage; conversely a local tab or device switch must not create an editorial mutation or a second preview engine. The Pages/Journal/Gallery Stage controls may update the visible pane optimistically and synchronize the actual selected source through their **existing** Livewire methods. Do not promise that merely switching a tab persists an editorial change.

**Selection, editor focus and Preview are separate states (source reviewed through `dev@db4febe1`):** A checked row or card determines its visible selection frame; the active **Selected** editor identifies an eligible checked item; Auto-focus determines whether that change navigates the Preview. Selecting/reconciling an item must not silently activate Selected when the editor is intentionally showing New/Upload/Settings. Filter/page updates preserve eligible selections and mounted drafts, replacing the active editor only when its item is no longer in the visible selected set. Gallery and Journal arrow navigation follows the visible selected-item order and is a no-op with fewer than two members or an invalid direction. Hero source selection is a separate eligibility/bulk-action selection, **not** a Selected editor. A pure Stage tab switch retains existing pane/form DOM when possible; only mounting a missing Selected editor requires a full morph. These are current source boundaries, not claims that rapid switching has been accepted in a browser.

**Preview transport and the Auto-focus boundary:** `resources/js/admin-live-preview.js` remains the sole iframe navigation owner. An `admin-live-preview-updated` event with `focusOnly: true` and the same underlying document changes only the embedded anchor/scroll target, without a new HTTP load. Actual content refresh navigates the existing iframe; when no new target was requested it retains the viewed page and restores its scroll position, while a pending navigation keeps its **destination**, not the outgoing iframe document, as the current target. When Auto-focus is off, draft updates use `onlyIfViewing` to refresh the **specific currently viewed draft** but must not redirect an artist who manually browsed a different Public page. No feature-specific iframe replay engine, blind reload per checkbox click or navigation driven by a mere tab switch. Verify edits, selection paint, rapid selection, Auto-focus on/off, pending loads, same-page anchor scrolling, scroll preservation, narrow/desktop transitions, popup overlap and publication isolation in a real browser before claiming accepted behavior. This passage is a **source-level reconciliation**, not a report that every Stage has passed browser review.

### General Appearance Stage and Live Preview

General → Appearance reuses the established **admin-stage-tabs** and
**admin-action** grammar from responsive Dashboard/Storage via the canonical
`x-admin.stage-switcher`, never Filament Tabs/chips. Its toolbar and
icon-only More/Less space action are a **fixed first row** above the
**only scrolling field pane**; scrolling Appearance fields never moves the
tabs. The General controls pane owns three explicitly sized rows: Appearance
heading, fixed tabbar and one bounded scrolling field pane. This prevents
the tabbar from absorbing the scrolling grid row.

All four Appearance panels remain mounted as single Filament Groups and
are selected locally via Alpine (no Livewire tab writes). The **Appearance
scroll container itself** is the one CSS Grid owner. Because Filament inserts
nested Group wrappers, only the wrapper ancestors of these panels are flattened
with a scoped `:has(.general-appearance-stage__panel)` rule. The real panels
therefore occupy the **same grid-area: 1 / 1**, instead of four sequential
rows. Inactive panels remain visually hidden, inert, aria-hidden **and out of the layout flow** in both regular and expanded modes. Only the selected panel contributes to the active grid track and vertical scroll range; changing tabs can expand **and contract** the Stage. The fixed header/toolbar and responsive layout remain independent of inactive tab heights.
No duplicated measurement DOM, ResizeObserver, JavaScript pixel height,
animation, or timer is involved.

The existing Stage divider follows the expanded Stage. Live Preview may
stretch within that new space with a viewport-relative upper bound and its
existing frame-fit/aspect-ratio logic; it is never remounted or given a new
iframe URL for this purely local More/Less space action. The iframe refresh
remains owned only by persisted Appearance-change events. The arrow is
icon-only, with More/Less space in its tooltip and accessible name.

**Global** owns Site icon/Background. **Title** uses paired rows for
Title/visible Text, Position/Lettering, Alignment/Responsive alignment,
Color/Size and Responsive size/Minimum size. **Menu** places Menu to page and
Divider color in one row; its background selector reads **Menu background**.
**Page** owns Content width, Content padding and **Page background**.
The heading of Live Preview occupies its own Stage heading row; below it,
the `x-admin.stage-tool-row` shared primitive places all controls flush
right with the same underlining and full-control-height separator strokes as
the Appearance tabs and the inline unit fields. Device icons (Desktop/Phone),
the existing special Zoom Out/percentage/Zoom In group, Pan and Open preview
retain their original behavior, disabled/selected states, tooltips and
accessible labels. The redundant device-dimensions text is removed from
the toolbar, not from the preview's internal device width/height dataset.
The old General-specific icon and separator styling has been deleted;
`primitives.css` and `stage.css` own the common look. Preview content
begins after the same toolbar-to-content spacing as the Appearance pane.

No duplicate forms, special responsive tabs, or independent CSS buttons are
introduced. All actual Appearance changes still use the existing autosave
methods and explicit `general-appearance-updated` iframe refresh event.
Local tab switches and Stage expansion do not reload the preview.

Browser review must continuously resize through transition regions, not only check named device presets.

