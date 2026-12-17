# Admin control contract

This document defines the canonical control grammar for the artist admin. It applies to Filament forms, dialog schemas, workspace filters, table controls and specialized editor controls.

## Core rule

There is one visual control language. A field may be rendered by Filament or by Blade/native HTML, but equivalent controls must share the same geometry, typography, focus treatment, validation treatment and semantic commit behavior.

Do not create page-local input/select/checkbox/toggle styling when the shared control contract fits.

## Filament adapter

Use `App\Filament\Support\Controls\AdminControl` for ordinary fields in admin schemas:

- `AdminControl::text()`
- `AdminControl::email()`
- `AdminControl::url()`
- `AdminControl::number()`
- `AdminControl::textarea()`
- `AdminControl::select()`
- `AdminControl::checkbox()`
- `AdminControl::checkboxList()`
- `AdminControl::toggle()`
- `AdminControl::date()`
- `AdminControl::dateTime()`
- `AdminControl::file()`

The factory returns native Filament fields. Filament continues to own state, validation, accessibility and popup behavior. The factory only applies the shared admin wrapper contract.

`AdminControl::register()` is the panel-wide visual authority for ordinary Filament fields. TextInput, Textarea, Select, Checkbox, CheckboxList, Toggle, Date/DateTime, FileUpload, MarkdownEditor, ColorPicker and OneTimeCodeInput therefore enter the same wrapper/control grammar even when a framework integration or an existing schema constructs the concrete Filament field directly.

Every PanelControl has the same compact density in Stage, Settings and Edit dialogs; there is no separate dense variant or caller-specific checkbox size. Header and Boolean rows share one minimum height, the disclosure has one narrow independent track, and labels use the available width on one line before ellipsis. Truncated labels expose their full text through the shared title handler while the Help icon remains independently reachable. In PanelControl inline rows, native and searchable single-selection fields share the same adjacent label/value axis, control height and text inset. Dropdowns use a filled triangle with the same size, terminal inset and reserved text space in both renderers. PanelControl disclosures retain a separate outline chevron; icon-only workspace pickers keep their own glyph, and clearable values keep the terminal clear action. Standalone compact sections retain equal-width field groups, intrinsic label widths, a compact label/value gap and a distinct inter-group gutter, with equal frame insets and no empty disclosure-height reservation. Single selected values and option labels stay on one line; the shared Admin title handler supplies their full current text on hover without changing the saved value or expanding the layout. Classic OS-native option popup tooltip behavior remains browser-owned. The selected value remains on one line; only insufficient available width may truncate it with an ellipsis. Search and full option labels remain available in the existing picker. Multi-selection badges and their natural height are not subject to this single-value rule.

New project-owned schema code should prefer the factory helpers when they express the field clearly because ownership is explicit. Direct core Filament construction is not a second visual language and does not require a page-local styling path; use `AdminControl::decorate()` only for a field type that is outside the globally registered set.

Boolean fields are part of the same grammar: Checkbox/Toggle and their labels share one vertical field axis; framework default top offsets must not create a second alignment system. CheckboxList shares the same checkbox size, label typography and dense panel rhythm while retaining native array state and validation. The shared factory uses row order; a redundant visible group label can be hidden without removing its accessible name. Required Select fields keep validation semantics but do not allow their neutral placeholder as a selectable state. In an Edit dialog persisted required state is already populated, so the UI suppresses required-star decoration without weakening validation. Optional semantic null states such as a page parent of `No parent` remain available when the domain explicitly supports them. The shared HierarchyParentField opts into a selectable placeholder explicitly; new Pages start with null and the same option is available when clearing a parent. The compact Gallery/Storage view selector uses the globally themed native Select (including the selected-option checkmark), not a separate action menu.

## Specialized canonical controls

These are intentionally specialized and remain canonical:

- `MediaAssetSelect` for reusable Storage media selection;
- `AdminControl::catalogCombo()` for the one reusable editable Organizer/Venue/Artwork Material suggestion control, with directory/preset creation owned by the existing editorial save;
- `AdminRichText` for rich text plus canonical Storage media insertion;
- `AdminColorControl` for the General appearance color workflow;
- `AdminPartialDateControl` for the shared Year / Month / Exact Day calendar and the Vernissage date-time variant.

Do not create alternative media pickers, rich-text editors, material selectors or color controls for one page.

## Rich Text and reusable media selection

The single editable visual surface is `AdminRichText`, using Filament's RichEditor/Tiptap and the shared `RichTextEditorPlugin` for Journal, Home, Custom Pages and nested text. **[Editorial Rich Text](../content/rich-text.md)** owns supported HTML/legacy Markdown, image placement, inline link editing, caption, safe rendering, toolbar behavior, and the existing Edit-dialog blur/save boundary; this control contract owns only shared field/control geometry. Do **not** reintroduce MarkdownEditor-specific insertion panels, a generic Attach Files upload, a nested LinkAction modal, another editor store, a special per-page image picker or a second autosave timer.

`MediaAssetSelect` is the one reusable Storage query/selection owner for Gallery, Journal, native Home, Custom Pages, Rich Text and Site icon. A PanelControl dims its own field body from the same state that disables
those fields. A nested switch (for example **Title color** inside
**Title**) does not dim the outer panel or its sibling controls.

**Current source through `dev@8ffcc2b1` (1 December 2026):** `makeId()` and relationship-backed `make()` use the same [`MediaAssetPicker`](../../app/Filament/Support/MediaAssetPicker.php), retaining Filament's state binding, validation, relationship and saved change callbacks. **Only the options transport is paged** via the existing exposed renderless `loadMediaPage(offset,search)` method: **16 matching assets on initial open/new search**, then **30 per additional page**; `hasMore`/scroll demand continue without a total list limit. The current [`MediaAssetSelect::pageOptions()`](../../app/Filament/Support/MediaAssetSelect.php) fetches only the minimal Asset fields plus **available canonical WebP thumbnail/poster candidates**, leaving `MediaPreviewVariant` responsible for actual preview integrity and uniqueness. A selected value can separately resolve its canonical label by ID. Empty search sorts newest first; bounded filename/ALT text search sorts by filename. Do **not** restore eager full-library preload or mistake the initial 16 as an all-results cap.

The single top-layer **native `popover="manual"`** escapes Stage, table and modal scroll clipping while keeping one Filament/Alpine field state. It has a **stable preferred width of 544 px for visual options or 336 px for compact**, independently of trigger width or the number of loaded images, bounded to the available viewport. Vertical placement is clamped above/below the trigger; loaded options grow **within the fixed list scrollport**, not over the trigger edge. The current `schedulePosition()` coalesces window scroll/resize with one pending `requestAnimationFrame` and ignores scrolling **inside the option panel**. It closes when the trigger leaves its visible Stage/dialog scrollport and cancels pending positioning on close, preventing a stale top-layer popup. Demand-based next pages load only if the list has no overflow or scroll approaches the end; a short initial viewport may be filled once, but proximity of the bottom row alone must not trigger unbounded eager fetches. The list exposes `aria-busy` and explicit Retry on request failure. The integrated picker also treats the nearest open native popover as a valid trigger scrollport, not just Stage or modal content. This keeps the Storage selector anchored within its owning Rich Text popup instead of testing an unrelated outer scroll boundary.

Choosing or clearing an asset emits one completed change only when the selected value actually changed: Live fields use the existing state-updated callback, and non-Live Edit dialogs use the native semantic `change`. Typing in the search field does **not** persist an Asset choice. The Rich Text toolbar must dismiss the picker on insertion, Cancel/X, Escape and click-away without closing its owning Edit dialog. A reference never grants separate filesystem ownership; [Media](../media.md) owns ingestion, public eligibility and deletion. Browser acceptance is **still open** for intermittent slow first-open, variable-width menus, clipped previews, options loading, keyboard/focus, popup positioning on nested scroll and save/reopen. Source changes are not measured performance or actual browser regression results.

## Session-scoped Admin presentation state (source `dev@671d8214e060`)

For small, explicit **Livewire-owned** workspace preferences, use its native `#[Session]` attribute: report mode, page size, stable status/type choices on Pages, Gallery, Home, Journal, Custom Page, Storage, Analytics and Dashboard. Restore must validate allowed values and must **never** retain record selections, free-text searches, unsaved editor data, pagination cursors or map targets. Keep the distinct owners: **Storage list/grid/dense view mode is now a validated native Livewire `#[Session]` property** (changed on `dev@9f56660c`, with the former `admin_storage_view` cookie and Cookie queue removed), Activity query-string state, Dashboard user notification preference and Sidebar presentation. This session behavior applies to view mode, not selection, free-text search or pending mutations. Earlier `dev@b289a9102a3b` contains authored `WorkspacePresentationSessionTest.php` coverage, **not executed** in this Docs pass; the new Storage change likewise has **not** been browser- or runtime-accepted here.

The shared `x-admin.stage-switcher` stores only explicitly allowlisted reversible presentation choices in the **current browser tab's session storage**: its active pane and optional parent-managed state. General uses the same owner for selected Appearance tab and Preview desktop/mobile choice; restore does not send a Livewire mutation or remount its preview frame. An inactive tab cannot determine the expanded pane's height. Shared Stage tabs use a 160ms background/border transition with a quiet hover surface on unselected tabs, preserving the selected accent border, fixed geometry, separate Help hover and keyboard focus outline. Pointer hover is limited to hover-capable devices. General Appearance keeps four equal tabs in one row. Legal editing and the fixed Copyright Notice live in Constants, not in a second Stage tab strip. This is not a generic license to persist every search filter, transient popup, scroll position, unsaved form field or private session across devices. One shared owner eliminates page-local persistence implementations.

Stable Admin table group disclosures use the same [presentation preference owner](../../resources/js/admin-remembered-presentation.js) for explicit expand/collapse choices. General Constants scopes the allowlisted group IDs to the current Admin account and browser tab. Returning to the page or reloading restores those choices without a request; temporary reveals for matching filters or group selection do not replace them. Groups with no current rows have no heading or replacement row. The filter can still report when the whole table has no matches.

Constants table checkboxes project the same Livewire selection for individual rows, groups, and the table header. A checkbox click requests a toggle but does not commit its own native checked state. The scopes send toggle requests in click order so Livewire cannot coalesce two identical toggles into one. The shared input renders checked, mixed and accessible state from the authoritative selection; table morphs do not overwrite those input properties.

Constants presents groups and entries alphabetically. This does not change order on the Legal page or in the Footer. There is no group-level Edit or Reorder action. The existing per-media fallback Copyright Notice is a fixed, editable Texts entry; it is not selectable or deletable.

Each Legal value has its own compact language selector; the Edit dialog also switches editions after saving the outgoing one. The stored authoring choice stays with that text after reopening General; changing it does not change any other row or the public language settings. Normal Value clicks use inline controls, the Rich Text continuation, or the anchored Storage picker, never a modal. Edit keeps the record's type fixed, and the Add dialog's Clear resets values without switching the chosen type.

**Edit field event boundary:** `AdminDialog::edit()` is the owner of the ordinary native semantic `change` path; selected Filament controls and date pickers that do not produce the expected parent event may bridge through the shared `AdminControl` adapter to the *same mounted Edit Action*, not install a second autosave executor. Native Select selection/closing semantics remain owned by Filament; do not force an ad hoc synthetic event into every Select or remount a picker on color change. `ExhibitionEditorialService` handles per-field audit/notification eligibility and the Gallery Media table uses the existing shared table/repeater. Verify changed/no-op/validation failure and close/reopen in real Livewire before claiming acceptance.

## Native/Blade adapter

Workspace searches, filters, pager controls and compact inline controls may remain native HTML where Filament state is not useful. They must use the shared admin field classes owned by `resources/css/admin/data-workspace.css`, `resources/css/admin/forms.css` and `resources/css/admin/task-surfaces.css` rather than page-local control styling. Table-level direct editors use the shared `admin-inline-select` / `admin-inline-input` geometry; static values aligned with those controls use `admin-inline-control-value`.

A native control is not a separate design system. It is another renderer of this contract.

### Shared partial-date and time calendar

*Source boundary: `dev@4b11f949` (1 December 2026), including the time-only Vernissage mode and the simplified Clear/placeholder presentation.*

`App\\Filament\\Support\\AdminPartialDateControl` uses one project-owned Blade field and `resources/js/admin-partial-date.js` for Year (`YYYY`), Month/Year (`YYYY-MM`) and Exact Day (`YYYY-MM-DD`). These are **three precision choices in one canonical stored date string**, not parallel date fields or a separate persisted `precision` property. The same renderer supplies an opening-date-plus-time variant for Vernissage, and also a **Time only** mode that saves an `HH:mm` local wall-clock value **without a date**. Full date/time values use the configured Admin timezone and regional time display, not a guessed browser timezone. The standalone clock-only form is never converted into a timestamp or shifted by a timezone offset; display may use the configured 12/24-hour style. Date-only values remain the existing canonical ISO precision strings.

The shared calendar is an Alpine-controlled panel **teleported to `body`**, with `x-show`, explicit open state, and measured viewport positioning outside the Stage scrollport and Filament dialog. It is **not** a native HTML `popover="manual"` calendar; the shared Admin Help tooltip retains its *own* native top-layer popover but yields when a date calendar opens. Reuse this one owner for Stage, Selected and mounted Edit dialogs instead of adding local overlays, duplicate date-state models or ad hoc z-index patches. A completed picker choice or valid Hour/Minute change dispatches the same existing semantic change path to the mounted editor action; there is **no separate Apply button** or second autosave mechanism. The Time-only mode is available only in the date/time variant, not the Starts/Ends precision fields. **Clear date** (or **Clear date and time**) is now the shared gray X icon button in the **top-right picker header**, beside the precision/mode choices, rather than a bottom footer button; it is disabled when the value is empty. The closed trigger's neutral placeholder is the concise **Choose date**, not the previous lengthy date/time instruction. Do not revive the removed footer, an Apply action, or a feature-specific Clear control. Popup opening, focus, outside-click/ESC, scroll positioning, time-zone edge cases and dialog interaction still require real browser testing; source inspection and value-only JS tests cannot certify the click-to-open behavior.

**Task-state owner (source `dev@478bccc1`):** The shared `x-admin.clear-filters` follows the actual active Search/Filter fields and is disabled when every corresponding value is already neutral; workspaces must not create a second, always-clickable Reset. Repeater action rails, responsive columns and media choice subtitles (ALT plus dimensions on one line) reuse the shared table/control grammar.

### One shared Help lifecycle

**Shared Help contract:** `AdminHelp::label()` and `resources/views/components/admin/help.blade.php` remain the canonical label and tooltip owners. The same 1rem bulb glyph is used at fields, Stage tabs and toolbar controls. Its independent hover anchor is only .72rem × .85rem, regardless of the larger field/toolbar slot, and a 240ms dwell precedes pointer-triggered Help; keyboard focus remains immediate. Hover changes the bulb color gently without a glow or click-pinned state. Keyboard focus can reveal the same tooltip. Clicking the standalone bulb performs no command; within a Stage tab the bulb is a passive hover anchor inside the one native selection button, so clicking anywhere on the tab selects it. Tab labels are centered independently of their attached trailing bulb, with equal-width tracks. The tooltip is a native browser top-layer `popover="manual"`, shown only after its connected and unobscured anchor is measured and its viewport position is set. Its client-owned position is retained across Livewire morphs. Pointer exit closes it after a short grace period for movement into the bubble; Escape, focus loss, another Help/date picker, a newly opened modal, click-away, a covered or clipped anchor and window blur dismiss it. The shared tooltip cannot become a permanently pinned overlay or appear at the viewport origin. Help text remains on demand. This is the hotfix source contract; real browser review is pending.

General Legal quick edit mounts one field- and locale-keyed Rich Text editor inside the selected Constants row. Changing the active row or edition commits the existing document before remounting its successor. The shared deferred document and explicit editor commit own persistence; native blur commits do not form a second request path. Stale pane-specific commit events cannot write a newly selected field. A newly selected legacy field enters the same native state cast before editing.

### Artwork Material combobox and creation boundary

**Current source through `dev@8ffcc2b1` (1 December 2026):** The old `ArtworkMaterialSelect` class is **removed**. [`ArtworkEditDialog::schema()`](../../app/Filament/Support/ArtworkEditDialog.php) now uses the shared `AdminControl::catalogCombo('medium', 'Material', ...)` for both submitted Artwork Create and existing mounted Edit; selected/staged compact forms reuse that same field. It obtains stored material names through [`ArtworkMaterialPresetService::orderedNames()`](../../app/Domain/Artwork/ArtworkMaterialPresetService.php) (a sorted name-only SQL projection, **not** an eagerly loaded collection of preset Models), filters those literal names as the artist types, provides one arrow to show all saved entries, and permits a new typed name without a separate Create Material dialog. `maxlength=240` and the existing Material validation apply.

**Render-time options (`dev@b20f2dc4`):** `AdminControl::catalogCombo()` accepts either a list or a deferred callback returning a list. It resolves that callback inside the field's `viewData` closure, filters non-string entries, deduplicates and reindexes the option list before rendering. Artwork Material passes the name-only `orderedNames()` query as a callback; Organizer and Venue likewise pass their separate alphabetically ordered, name-only queries. Constructing a form schema for a non-rendering Action therefore does not itself query those directories. A subsequent render can see a newly saved name through the same option source. This does not imply a cross-request cache, zero database reads per actual render, or per-keystroke server search.

The shared [`admin-catalog-combo.blade.php`](../../resources/views/filament/forms/components/admin-catalog-combo.blade.php) teleports its listbox to `body` and resolves the **actual listbox ID** when detecting outside clicks or blur. The one live text value now uses native Alpine `x-model`, and the popup caches its serialized option source, re-parsing only after **that source actually changes**. It positions against a **bounded predicted list height** instead of measuring an unconstrained rendered list during every scroll. Option labels use escaped `x-text` and are the **literal stored names**, with no second decoded-label map or alternate display identity. It keeps focus on its input when a saved suggestion is chosen, supports Arrow keys/Enter/Escape and removes teleported options when the native Edit Action closes; a popup from a previous Edit must not float over the Gallery Stage. The independent Material field emits one semantic change through its **existing form owner** when its value is truly changed. The Organizer/Venue pair is different: its parent marks `data-admin-catalog-batch` and emits **one** change only after leaving both inputs, not between them. Do not blanket-apply that two-field batch to the standalone Material control.

**Integrated catalog owner identity (`dev@430bcd97`):** the option-list ID is derived from the Livewire component ID and full field state path; the input and trigger point to that same ID via `aria-controls`. A click inside the teleported list dispatches `catalog-select` to the corresponding owner element, where the owner's `choose()` handler updates the field. The popup does not rely on an Alpine `$id()` evaluated in the transplanted scope or call a possibly detached `choose()` handler. Preserve the existing one-change/paired-row commit boundary. The integrated [dialog lifecycle browser spec](../../tests/browser/e2e/admin/dialog-lifecycle.spec.mjs) covers paired catalog selection, popup ownership and close without a detached listbox; the accepted Testing result is distinct from new Dev execution.

**Persistence is not triggered by typing or opening the popup.** [`ArtworkDraftService::resolveMaterialName()`](../../app/Domain/Artwork/ArtworkDraftService.php) calls `ArtworkMaterialPresetService::resolveName()` **inside an actual Artwork Create or Edit domain transaction**. Create retains its explicit Submit boundary; the current mounted Edit uses the existing **discrete change autosave**, so an unknown name can legitimately be created when that edit change is saved (not necessarily when X closes the dialog). An unchanged historical medium value must **not** resurrect a previously deleted preset. Existing names are matched case-insensitively in the Domain. Although the **current dropdown displays raw stored names rather than decoding HTML entities**, manually entering a uniquely decoded legacy equivalent can still resolve to its **original stored identity** through `ArtworkMaterialPresetService::resolveName()`; ambiguous decoded matches are rejected. Only a genuinely new name gets a new directory row and `artwork_material_preset.created` Audit; no keystroke-level preset or parallel autosave channel exists.

[Gallery Materials viewer](dialogs.md#gallery-artwork-editcreate-and-materials) retains separate explicit Add/Rename/Delete operations. Source code is not browser proof: test new typed Material in Create/Stage/Selected/Edit, reopen, duplicate names, legacy entities, cross-dialog popup closure, consecutive Organizer/Venue selection and Audit/Notification counts. A Dev change to postpone Edit material creation **until closing the dialog** would be a different persistence contract requiring an explicit reliable close/commit owner; it is **not** a feature this source review may claim.

### Exhibition Organizer and Venue catalog commit

**Current source through `dev@a4dbd85e`:** Organizer and Venue use one `AdminControl::catalogCombo()` family with a native editable text field, server-provided saved names, type-to-search suggestions and an Alpine listbox teleported to the document body. The shared `JournalEntryEditorSchema::directoryFieldsRow()` deliberately marks the **pair as one batch**. Each input updates its own entangled form state; selecting an Organizer and immediately moving to Venue must **not** dispatch a Livewire save/preview response between focus changes, because that response could morph away the newly opened Venue listbox.

The combobox tracks actual value changes and sets the row's dirty flag. **One semantic `change` event is dispatched when focus exits the entire Organizer/Venue row**, using the existing Stage/Selected/Edit form change owner; Create still only maintains a draft until its explicit Submit. The existing `AdminCatalogCombo` control does **not** create a second autosave API, duplicate directory state, independent validation store or a new saved catalog record on every character. The teleported suggestion list is checked using its actual document ID for click-away/blur, not a local Alpine ref that may be outside the parent DOM. Picking an option refocuses the associated combobox before committing and maintains keyboard Escape/Enter/Arrow handling. Save-time `ExhibitionEditorialService` may create an unknown name through its canonical directory service; it is not an implicit form-level `Create Organizer` request. Actual user interaction, back-to-back choices and persistence/reopen acceptance remain unexecuted here.

### Toolbar interaction states

`x-admin.controls` is the only ordinary editorial toolbar presentation owner.
Its hover, focus, open and selected treatment is scoped to
`.admin-data-controls` in `resources/css/admin/controls.css`; it must never
change ordinary table row Actions, Selection popup actions or dialog buttons.

- Search and inline filter input/select controls have one neutral baseline.
  Hover emphasizes that baseline, while focus (including an opened native
  dropdown) uses `--admin-control-border-focus`.
- Toolbar actions (Settings, Add, Preview, Clear, View and the shared Filters
  trigger) use the same **single 1px bottom border** as Search and native
  filter fields: neutral on hover, accented for active View, focused actions
  and expanded Filters. Never simulate a second or thicker underline using
  box shadows, backgrounds or additional pseudo-elements.
- Selection underlines the **whole group**, including Selected, count badge and
  the final table-selection padding/rail, using exactly one 1px pseudo-element.
  Its button must not draw another underline; the open/focus state changes
  color, never thickness.
- Disabled task actions do not gain a hover underline. The active/expanded
  underline is presentation-only; state remains with the existing Livewire or
  Alpine owner. No new click or persistence mechanism is allowed.
- Storage View-specific hover/active fills are obsolete; its native
  `aria-pressed` state participates in the shared toolbar grammar.

Native single-selects and pager selects stay on one native render path. Shared CSS in `resources/css/admin/layouts.css`, `resources/css/admin/data-workspace.css` and `resources/css/admin/task-surfaces.css` owns their trigger, typography and popup theming; Chromium's customizable-select surface is progressive enhancement only. Do not add a JavaScript-generated replacement select, duplicate popup DOM or a second presentation path. Opening a dropdown must never add document height, change the page scrollbar, call window scrolling APIs or reserve layout space for the popup.

## Persistence semantics

Persistence must never be driven by a debounce timer. Read-only search is the one deliberate debounce use-case and is defined separately below. Animation, clocks and browser render scheduling are presentation concerns; they are not persistence timers.

Use discrete semantic commits:

- text / email / URL / numeric input: normal change or blur; Enter may explicitly commit where supported;
- textarea: normal change or blur;
- select / checkbox / toggle: discrete selection/state change;

Filament 5's Toggle renders an Alpine-backed switch button, not a native
input. `AdminControl::register()` gives Toggles a single post-click semantic
`change` event **only inside** `AdminDialog::edit()` so its existing
`wire:change` owner performs the one normal editorial save. This bridge
does not call an Action, save directly, intercept Filament's click, or use
timers. Live entanglement alone is state synchronization, not persistence.
Gallery and Exhibition map switches use the same central control contract.
- date / datetime: completed picker change;
- Media File selection: completed asset selection/removal;
- color: completed color value change, never each intermediate drag sample;
- file upload: successful completed upload/attach;
- reorder: completed move/drop;
- rich text: semantic editor change/blur according to the canonical editor flow, not a timer.

Always normalize and compare with the persisted value before writing. Activity/Audit records successful writes; it is not the persistence trigger.
Nor is it the Notification trigger: after validating a changed persisted
value, the owning admin Action/callback must call the canonical
`AdminNotifier` to deliver the mailbox + immediate header projection.
Keep that call in one owner. Duplicate modal `wire:change` and
`afterStateUpdated` paths must never produce two writes/Notifications.
Test changed, no-op and invalid values plus close/reopen in Livewire.

`wire:model.live.debounce.*`, Filament `->debounce(...)`, `searchDebounce(...)`, `setTimeout`-based persistence and polling-based persistence are forbidden **when they trigger writes**. Changing a timer value does not make timer-driven persistence acceptable.

### Search and remote typeahead

Search is read-only and intentionally live. All ordinary admin workspace search inputs use the shared `x-admin.search-input` primitive with one canonical **300 ms** debounce. The debounce may only update search/filter projection state; it must never submit a normal form, navigate the page, write editorial data or trigger persistence.

Remote searchable Filament selects use the same 300 ms transport throttle through `AdminControl::SEARCH_DEBOUNCE_MS`. Their search callback is read-only; choosing or clearing the final option is the semantic state change.

Rules:

- one canonical 300 ms search debounce, not page-specific values;
- no `requestSubmit()`, browser navigation or full-page GET from a debounced search;
- no debounce on persisted text, numeric, rich-text, color or settings fields;
- text-like persisted controls commit on change/blur; Enter may explicitly commit where supported;
- select/toggle/checkbox/media choices commit on their discrete change;
- Storage measurements refresh from upload completion or an explicit refresh action, never from a timer or polling loop.

`MediaAssetSelect` and Hero Artwork search are the canonical remote-typeahead examples.

## Toolbar geometry contract

Standard search/filter/action/selection rows use `x-admin.controls`. Metric-backed toolbars use its shared six-unit ruler through `metric-grid`; feature CSS must not recreate that geometry with page-local `grid-template-columns`, arbitrary span profiles or a second Selection layout.

Toolbar sizing is always **content minimum + shared ruler**:

1. derive each non-search control's minimum from its longest legitimate visible value/label plus icon, gap, padding and native control affordance;
2. round that minimum **up** to the smallest shared ruler subdivision that fits. The six-unit ruler may be subdivided into 12/24 equivalent tracks when finer placement is required, but the outer ruler remains divisible by both 2 and 3;
3. keep Search at the far left and elastic. When another control genuinely needs more room, Search yields whole ruler subdivisions first;
4. keep filter/action groups compact inside their assigned region. Spare width is not permission to stretch one or two buttons across arbitrary bandwidth;
5. keep Selection terminal at the far right. Its selected-count circle reserves `--admin-table-selection-width` and stays on the exact same horizontal axis as the table select-all and row checkboxes;
6. preserve full dropdown values and action labels whenever their calculated minimum fits. Ellipsis is an emergency fallback, not normal sizing;
7. when full utility labels no longer fit, use the shared complete-label → icon-only/overflow transition before clipping, adding a second toolbar row or introducing horizontal scrolling;
8. toolbar group headings are structural anchors. Query/Filter headings remain visible through Minimal. Task/Selection headings may yield at Narrow together with their action/value labels when doing so creates one stable icon cluster instead of a later collision state;
9. Clear belongs to Query/Filter, not Task actions. Its full label is retained through Minimal when the calculated Query/Filter region can still fit it;
10. overlapping controls or headings are never a supported responsive state. Metric-grid toolbars use the six-cell ruler with 24 quarter-cell subtracks when needed; Search donates subdivisions only at named state boundaries, filters gain space before their legitimate values become unreadable, and intentional empty ruler tracks may separate Query/Filter from a compact task/Selection icon cluster.

Responsive metric presentation does not replace the underlying ruler. A visible three- or two-metric state still uses a refinable ruler from which six-/three-/two-column alignment can be reconstructed.

Before changing a toolbar, verify the longest content, its intrinsic minimum, the ruler subdivision chosen for it and the remaining Search allocation. Do not choose spans by screenshot appearance. If the shared primitive cannot represent the required composition, extend the shared primitive rather than bypassing it locally.

## Dialog ownership

Dialog content uses the same controls as route-backed forms. Dialog width, header actions and lifecycle are owned by `docs/admin/dialogs.md`; controls do not implement their own dialog chrome.

## Accessibility and state

The shared contract must preserve:

- native labels and descriptions;
- validation messages;
- required/disabled/read-only state;
- visible keyboard focus;
- popup/listbox keyboard behavior;
- native Filament modal focus trapping and Escape handling.

Do not replace framework semantics merely to match presentation.

## Public Appearance controls

**Scrollbar (Appearance → Page):** One enabled-by-default, collapsible `AdminPanelControl` uses the shared compact inline pair for Width (Extra thin/Thin/Normal/Medium wide/Wide) and Colors (System default/Custom). The separate Arrows toggle works independently of both width and colors and defaults to on. Shared Help explains the pointer-based enhancement and native touch/browser fallback. Custom exposes ordinary hexadecimal `AdminColorControl` pickers with adjacent semantic labels: Thumb color on its own row, Track color paired with Opacity (0–100%). The compact pair stays on one row until the shared narrow-panel breakpoint; the control factories and PanelControl CSS own the geometry. The editor combines hex and opacity into the existing single stored RGBA track paint without rounding. Switching to System default or disabling the panel preserves authored width, arrow and color preferences. Existing General autosave refreshes the Working preview after actual changes. See [public appearance](../public/site.md#global-public-appearance-surfaces) for the rendering contract.

**Current source through `dev@a76840e2` (1 December 2026):** General reuses **one** `AdminPanelControl::make()` for five independently enabled paint fields: **Background** (Global), **Title color** (Title), **Menu background** and **Divider color** (Menu), and **Page background** (Page). Off by default where no explicit paint was configured, the PanelControl disclosure starts collapsed but remains independently expandable; its body fields are disabled while the paint is off. This is the existing rectangular, non-pill PanelControl with a trailing enable checkbox and shared Help/label grammar, not five parallel custom widgets. The first Global row shares Site icon and Frame style with equal tracks, with a compact native Storage icon selector; the former More Space setting and extra Stage-expansion action have **been removed**.

`AdminPanelControl::inlineFields()` and the global Admin Control adapters keep ordinary one-line Type, numeric and native Select values **beside** their semantic label instead of stacking a second uppercase field heading over the value. Solid uses the existing `AdminColorControl` / native Filament `ColorPicker`, not a bespoke palette. For Linear/Radial/Conic the current shared `appearanceColorStops()` presents a **non-table native Repeater**: color and numeric percentage on each compact row, native delete action, and **Add color**. There are **2–12** stops; positions determine the gradient order, including coincident positions for hard edges. Do **not** restore the former `x-admin.table` color-stop interface, duplicate hidden inputs or a second color dialog.

`AdminAngleControl` remains the existing editable numeric value with one teleported rotary popover (Linear/Conic only). Radial uses Shape, and Radial/Conic use Center X/Y. Repeating can expose a typed repeat span. **Transparent** is offered only for Page background and is not a fifth gradient family. All values use the **single `PublicAppearance` validator**, normalized colors/modes/positions/repeat dimensions and the existing per-field persistence and semantic change path; do not emit one save for every intermediate drag sample.

Disabling a paint writes the existing mode field as `off:<mode>` and preserves its selected mode, color, stops and parameters. Re-enabling returns to that mode; legacy null mode or old Solid title/divider color retains its historical presentation until explicitly changed. Merely opening General must **not** write inferred default stops or null-to-Solid changes. The Public editor never becomes a second Livewire persistence store and the iframe refreshes only on a real persisted change. [Public rendering](../public/site.md#global-public-appearance-surfaces) owns the CSS/nounced LIVE/Preview boundary; browser acceptance of color popovers, dialog focus, cross-tab Select stability and scaled Preview is still outstanding.



### Popovers from scrolling Stages

The Stage retains its own height and scrolling. The color picker and Help use
the native top layer without moving their field or breaking component state.
They open beside their reference, flip when the viewport requires it and can
extend beyond the Stage. Available viewport space, not the Stage scrollport,
limits the open panel.


The shared time-zone field presents one initial suggestion per matching known UTC-offset transition schedule over ten calendar years. Full IANA identifiers remain searchable, valid and stored unchanged, including the currently selected location. This is a reduced presentation, not a time-zone alias or persistence migration.
