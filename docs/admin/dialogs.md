# Admin dialog contract

Admin dialogs are native Filament Action modals with one shared presentation and lifecycle contract. Project-owned dialog semantics live in `App\Filament\Support\Dialogs\AdminDialog`; shared frame/chrome live in `resources/css/admin/dialog-contract.css` and `resources/js/admin-dialog-geometry.js`. Framework-owned blocking subdialogs (for example Filament MFA setup/recovery flows) keep their vendor workflow semantics but adopt the same measured admin content frame and globally registered control grammar. Do not copy those vendor workflows into a second project implementation.

Do not create page-local modal families, custom close behavior or footer button systems. Do not use Livewire `wire:confirm` or browser-native confirmation prompts in the admin; confirmations go through `AdminDialog::confirm()`.

## Placement and naming

Keep application-level dialog terminology separate from Filament's native modal API:

- shared dialog infrastructure lives under `app/Filament/Support/Dialogs`;
- page and resource code consumes that shared infrastructure instead of creating local modal families;
- concerns whose primary responsibility is exposing dialog actions use the `...Dialogs` suffix; `...Modals` is legacy application terminology and must not be introduced;
- `PublicationStateControl` is Livewire state/event infrastructure, not a dialog, and therefore lives under `app/Livewire/Admin`;
- its Filament `BODY_END` mount wrapper is `resources/views/filament/partials/publication-state-control-hook.blade.php`, while the Livewire component view remains `resources/views/livewire/admin/publication-state-control.blade.php`.

References to Filament's own `modal*` methods or native modal behavior are expected where the framework API requires them. Application-level semantic names use dialog terminology.

## Backdrop, measured frame and focus placement

The **blocking backdrop** covers the complete application viewport, including the Topbar and Sidebar. Light and Dark may use different scrim opacity, but **not** different modal/backdrop geometry. The actual dialog window is bounded independently to the current admin content frame **below the topbar**, including the frame's canonical inline padding, and remains horizontally centered in the available measured frame.

The dialog's position must derive from the **actual post-sidebar Main/document scrollport**, including its native scrollbar width. Never translate the `.fi-main` ancestor or use viewport-width (`vw`) compensation to guess the dialog center: transformed ancestors would capture Filament's fixed modal layer and make its positioning depend on document scroll. Adding/removing a classic vertical scrollbar must not shift the modal or create asymmetric side space.

Use the existing single `x-modal-opened` measurement owned by `admin-dialog-geometry.js` and persistent CSS variables, not an additional per-page layout process. Conditional form fields may alter height, not the top position. The dialog remains keyboard-reachable: native Escape, focus trap and restoration, nested popovers/select lists above the modal, scrollable lengthy content, and restoration of the original workspace state after close all remain required. These are part of the shared Filament modal lifecycle, not a reason for a second overlay implementation.

## Native full-viewport backdrop and nested picker boundary

The Filament **backdrop hit surface is full viewport**, including Topbar, Sidebar and the space outside the centered Admin content frame. Clicking anywhere on the actual backdrop is the native click-away action; the dialog's own framed scrollport and any legitimate nested popover must not be treated as backdrop. `AdminDialog`/Filament retain modal ownership, Escape, focus trapping, lifecycle and X. The shared backdrop/layout styles provide geometry, not another global click listener or nested modal manager.

The Rich Text Storage select/link/caption panels open **inside the same Edit dialog** with independent, shared popup dismissal; clicking outside the popup closes that popup without destroying the owning editor or committing a fake success. The visual image Select must use its native Filament selection-close lifecycle, not its editor shell as a large click-away region. Source rechecked at `dev@74e629274ac2`; the precise mobile/focus interaction still requires a real accepted browser run.

## Dialog types

Exactly five semantic dialog types are supported:

### Edit

Pages and Home share one `PageHeadingFields` schema for the optional public
content heading. Each heading field persists once through Filament's
`afterStateUpdated` callback to `SiteSectionEditorialService`: toggles
and selects on change, text on blur. The shared field owner emits the
canonical `AdminNotifier` success event only when that persisted field
actually changed. The general Edit action must not save heading fields a
second time: its modal-level `wire:change` remains solely for other fields
and is not required for heading persistence or notification. The native
X never submits data. Heading state is separate from page identity/navigation,
disabled by default, and supports an optional 160-character override,
left/center/right alignment plus none/thin/subtle/strong/dotted divider styles.


Edits operate on an existing record or settings object.

- editorial edit dialogs use the `Large` width by default;
- `Small` is for deliberately compact utility editors with one or a few simple controls;
- `Default` is the real medium edit width for bounded forms that need more room than `Small` but do not benefit from the four-unit editorial surface;
- explicit `Small` / `Default` / `Large` choices are preserved by the shared adapter; feature code must not simulate width with page-local CSS;
- changed values persist through the canonical discrete autosave path;
- no Save/Apply/Cancel footer exists;
- the native Filament `X` closes the dialog and does not trigger another write;
- text does not save per keystroke and no debounce timer is used;
- where the current edit session has reversible receipts, an Undo changes action may appear immediately left of `X`;
- required validation remains active, but Edit dialogs do not render red required-star decoration because persisted required fields enter the editor with a value;
- required selects do not expose a selectable null/"Select an option" branch. Optional semantic null values such as `Top level` remain explicit options/placeholders where the domain requires them.

Use `AdminDialog::edit()`.

**Custom Page Contact is a single parent editor.** Optional Heading
(default display `Contact`) and a Contact Form toggle are edited with the existing native-change Edit autosave;
the form defaults on for Create. The Contact row projects a heading and
one summary; there are no standalone Contact child rows, child actions or
child selection. Retired Legal Disclaimer blocks appear as invalid,
delete-only rows; use the standalone Legal page or a Text component
instead. Home uses its native Gallery, Journal or Custom Page template,
not a retained Home List or Under Construction editor. The [canonical
Custom Page Table owner](tables.md#component-sequences) describes the current
component and Layout row structure; legacy List/Divider content belongs only
to the documented historical conversion boundary.


### Create

Creates collect a complete new object before persistence.

- opening the dialog must not create an empty/placeholder record;
- compact create tasks may use `Small`;
- multi-field editorial create tasks use `Large` and the same responsive form composition as edit dialogs;
- the commit/check action creates the record atomically;
- `X` cancels the uncommitted create task.

Use `AdminDialog::create()`.

### Command

Commands collect parameters for a discrete existing-domain action such as Move, Schedule or Attach.

- no mutation occurs until commit;
- the commit/check action executes the command atomically;
- `X` cancels;
- one- or two-control commands normally use `Small`.

Use `AdminDialog::command()`.

### Confirm

Confirmation dialogs guard a concrete action without editable form state.

- all confirmations use the shared `Small` width; feature code does not override confirmation width;
- confirmation is an application-level semantic over a normal Filament Action modal; `requiresConfirmation()` is not used;
- the header contains only the heading and actions; concise consequence text belongs in the **body below the shared header divider**, followed by any relevant impact/review content. The shared `AdminDialog::confirm()` clears Filament's `modalDescription` and renders the evaluated description and optional content in `filament.partials.admin-confirmation-content`. Confirmation content supplied as a server-owned Blade View is rendered as markup at this shared boundary; ordinary text remains escaped, and trusted Htmlable values retain their contract. Dynamic record labels must remain escaped inside the content view. A null description is appropriate only when an always-visible explanatory body or schema already conveys the consequence. Do not mount a heading-only confirmation, duplicate the heading as a description or introduce consumer-local spacing rules;
- the optional dialog condition controls whether the modal opens; when false, Filament executes the Action directly instead of opening a modal;
- the header confirmation icon executes the action;
- destructive confirmations use the danger treatment on the shared `AdminIcon::DialogSubmit` check icon (the trash icon identifies the originating Delete action, not the current confirmation submit);
- `X` cancels;
- no bottom action row.

Use `AdminDialog::confirm()`.

**Pages and Custom Page deletion impact (source checked through `dev@b900ee55`):** The confirmation body describes removal from Working; it does not imply immediate removal from the committed public site. When actual additional child Pages are involved, the shared `PageDeletionImpact::describe()` builds plain-text consequence lines listing display names and types under their owning parent's name. These lines are passed as the escaped confirmation description, not as a nested View or rendered HTML string. The shared description style preserves line breaks. Do not substitute generic wording such as "any editor page" for the actual affected records.

- [Pages](../../app/Filament/Pages/SitePages.php) queries the **direct** children of the selected parent IDs, orders them by parent/position/ID and groups them under eligible parent labels. The per-user Delete without confirmation preference cannot bypass a parent-child cascade: a child-existence check forces the dialog for single and bulk deletion. The list is an impact preview, not a guarantee of deletability.
- The [Custom Page component actions](../../app/Filament/Pages/Concerns/CustomPageWorkspaceComponentActions.php) resolve embedded component Pages against the actual owner, parent, type and template through `CustomPageComponentPageService`. Only successfully resolved pages enter the impact list, deduplicated by Page ID. A real linked editor Page forces confirmation despite the bypass preference; conversion to another type also requires confirmation if content would be lost or an actual editor Page would be removed. Missing or mismatched references are not invented as additional deletion targets.
- **Pages transaction boundary:** `deleteSectionTree()` locks the parent and its direct children, deletes those children through the Gallery or configurable Page domain service, then deletes the parent. A domain validation failure rolls back the entire parent operation, including its audit. Home cannot be deleted; ordinary Gallery deletion requires hidden state, no Artworks and no remaining children; configurable non-Journal Pages require hidden state, and Journals must contain no Blog Posts or Exhibitions. All configurable Pages must have no remaining child Pages. The ordinary Pages selection excludes component-owned editor Pages. The current cascade is **not recursive**: if a direct child Custom Page still owns an embedded editor Page at the next level, the remaining-child guard blocks the operation rather than silently deleting the grandchild. Bulk Pages deletion removes redundantly selected direct descendants from the operation roots and processes each root in its own transaction; successful roots remain committed in Working if another root fails validation.
- **Custom Page transaction boundary:** `CustomPageEditorialService::deleteBlocks()` validates the selected targets and remaining Layout dependencies under lock and deletes any resolved embedded Pages through their existing domain owners before persisting the component sequence. The whole selection is one database transaction, unlike Pages bulk deletion. Embedded deletion may first hide the resolved editor Page in that transaction; populated Galleries/Journals still reject deletion. An obsolete component whose editor Page cannot be resolved can be removed without deleting an unrelated Page. A failed component deletion rolls back its changes; it is not a partial-success batch.

Browser and isolated database acceptance remain unexecuted: verify the body below the divider, actual listed names/types, confirmation bypass with and without dependent Pages, stale links, nested-owner rejection, per-root Pages rollback/partial success and whole-selection Custom Page rollback. See [Tables](tables.md#component-sequences) for the independent hierarchy and component-placement contract.

### Viewer

Viewers display detail/preview content without form persistence.

- no submit/cancel footer;
- contextual actions may appear immediately left of `X`;
- image/media viewers normally use `Large`;
- compact text-only details may use `Default`;
- `X` closes the viewer.

Use `AdminDialog::viewer()`.

## Widths

Dialogs align to the same six-unit desktop workspace used by the admin summary and table geometry. Use `AdminDialogSize` rather than page-local width values:

- `Small`: 2/6 (`26.667rem`) — compact commands and deliberately small utility forms;
- `Default`: 3/6 (`40rem`) — medium forms plus intermediate read-only/detail surfaces;
- `Large`: 4/6 (`53.333rem`) — genuinely wide editorial edit/create forms and media/detail viewers.

All sizes are desktop maxima. The measured admin content frame and its canonical inline padding provide the actual viewport-safe bound.

## Content layout

Width and content composition are separate concerns. A `Large` dialog must use its horizontal space instead of becoming a wide single-column scroll tunnel.

Fields in editorial dialogs should follow the **actual editing task and related controls**, not the persistence schema's property order.

For multi-field `Large` create/edit dialogs:

- compose normal controls as a responsive two-column grid on desktop;
- collapse to one column on narrow viewports;
- long text, rich-text editors, repeaters, uploads/media pickers and content that genuinely needs width span both columns;
- keep related fields adjacent where practical (for example title/slug, start/end, width/height);
- do not remove, hide or truncate form fields merely to make a dialog shorter.

For the Journal (Blog and Exhibitions), Custom Page and Gallery Settings dialogs:

- use the same responsive `md` two-column form grammar as Pages; compact Settings stay at `Default` width without introducing special dialog geometry;
- resolve Journal identity (title, optional navigation label, slug redirect and synchronized uncustomized listing title) through the existing `SiteSectionIdentityService`, and its non-destructive template switch through `SiteSectionEditorialService` just as Pages Edit does;
- a blank navigation label resolves to the page title, and a previous label that merely repeated the previous title follows a title change; a separately customized navigation label remains independent;
- Custom Page navigation parent follows the global nested-navigation policy from Pages Settings, including domain validation; and
- do not add explanatory helper text to settings fields when the label is self-explanatory (notably URL/redirect narration and Material presets).

For media/detail viewers:

- keep the primary visual first;
- place related metadata/detail sections side by side beneath the visual when two meaningful groups exist;
- collapse those sections to one column on narrow viewports;
- text/detail viewers use the shared `admin-detail-dialog` / `admin-detail-dialog__meta` presentation owned by `dialog-contract.css`; feature CSS owns only domain-specific inner content;
- every Viewer keeps the shared visible dialog heading. If the heading already carries the record identity, do not repeat that same title/change as the first content field; detail content starts with genuinely additional metadata.

Compact summary/fact cells are optional inside dialogs. They are a layout device, not a requirement and not necessarily numerical metrics. Render only meaningful facts, and use exactly as many cells as the content and available width justify; never manufacture or pad a dialog to a fixed metric count.

## Chrome and actions

The native Filament close control is always the final top-right control. The shared title row reserves the action rail; an exceptional description on its own row uses the full content width beneath it. All dismissible nested actions created by the common `AdminDialog` factory expose the shared Back icon through Filament's native cancel-action slot. Back unmounts only the child and restores the previous dialog; native X, Escape and backdrop cancellation dismiss the full action stack without executing the child or parent submission. Root dialogs have no Back. Mandatory acknowledgment dialogs without a close button and non-blocking click-through surfaces are exempt; their own explicit completion requirements remain intact. Within a native wizard, Previous on later steps returns to the preceding step, while Back on the first step returns to the parent dialog. The centered informational-group style is opt-in and does not change ordinary field alignment. Filament continues to own modal state, focus trapping and Escape behavior.

Contextual actions are native Filament Actions lifted into the shared header rail. The shared adapter explicitly keeps modal and footer-action alignment at `Start`. Confirmation dialogs deliberately remain normal Filament modals so Filament cannot introduce a second confirmation-specific width, alignment, warning-icon, alert-role or footer-layout branch underneath the shared adapter.


- the heading starts at the canonical content inset and occupies the same first-row vertical axis as the header actions;
- `X` is always at the far right;
- contextual actions sit immediately to its left in semantic order;
- header reserve is derived from the number of actual header actions. Do not reserve a fixed empty action rail;
- task headings are concise noun/action phrases, normally one or two words (`Edit file`, `Delete page?`, `Page settings`). Viewer headings may use the record title when identity is the point of the dialog;
- descriptions are exceptional: keep them only for a material consequence, ambiguity or safety rule that the controls themselves do not communicate. Do not restate the heading or narrate obvious form behavior;
- use `AdminDialog::headerAction()` with the canonical `AdminRowAction` role for row-mirroring Edit/Viewer icons; domain commands and their confirmation semantics remain with their existing owners;
- keep available contextual Edit actions in the same semantic order as the table (Move up, Move down, publication/workflow, Delete); do not duplicate the Edit action inside its own dialog or add inapplicable actions as placeholders;
- changing a row's position while its Edit dialog is open must refresh the mounted target, never keep an outdated array index;
- use `admin-dialog__header-action` and canonical `AdminIcon` entries;
- commit actions use the primary treatment;
- destructive actions use the danger treatment;
- never use local SVGs or emoji;
- never add a redundant bottom action row.

## Shared mounted-action persistence boundary (current dev)

The ordinary Edit action, eligible custom Selects and non-native date picker changes now share the **same** `AdminDialog::edit()` mounted-action persistence boundary. The shared `AdminControl` adapter bridges only controls that need it; Filament Select's native change/close lifecycle is otherwise untouched. This eliminates page-local second save actions and preserves the mounted modal while the transaction succeeds. No-op, failed validation and closing via X or click-away must never produce duplicate success/audit/Notification records. Exhibition media table edits and visibility icons use their own canonical domain change detection and the same audited editorial transaction policy. These persistence rules were source-reviewed at `dev@671d8214e060`; the nested-dialog draft-state refinement below was additionally inspected at `dev@795261dff937` (30 November 2026), not a new browser pass.

**Draft baseline across nested Actions:** The single `resources/js/admin-dialog-draft.js` owner associates each dialog draft with its **native Filament modal Action index and Action name**, rather than assuming the last mounted Action is the editor. When a parent dialog quietly closes so a nested Action can open, then reopens upon return, the parent's original opening baseline persists; that return is **not** a new clean draft. The shared comparison checks semantic field values, including pending native inputs, without treating object-key order or null versus an empty text input as an edit. A real modal close resets the baseline; another Action's data must not rewrite it. This is only the existing client-side draft/Submit-readiness projection, **not** a second database save, modal controller or undo snapshot. The Dev worker reported eleven focused isolated JavaScript assertions, but **no end-to-end browser acceptance** of nested modal return, X/Submit, Clear, media selection or date inputs.

## Edit persistence and Undo

Edit autosave must follow `docs/admin/controls.md`: discrete semantic changes only, never timer/debounce persistence.

`AdminDialog::edit()` routes discrete `wire:change` events through Filament's native `callMountedAction()` lifecycle (form validation, Action hooks and its database transaction). Its shared `after()` hook calls Filament's `Action::halt()` after successful persistence, committing the transaction while leaving the Edit modal mounted. This avoids a second project-owned Action executor. The native `X` only closes/unmounts the modal; the domain service remains responsible for comparing persisted values and recording actual changes in Activity/Audit. No separate `Save` or `Save and exit` path is added.

The native Filament `X` executes only `unmountAction()`. A text input's final browser `change` on blur remains an ordinary autosave event; suppressing that event would discard the last edit. The upstream `filament/support` v5.7.6 modal close button originally inherited a **non-targeted** `wire:loading.attr="disabled"`. In the integrated v5.12.1 distribution, `aria-disabled` and the `fi-disabled` class replace that behavior, but the latter still blocks pointer events during unrelated Edit autosave. The one reviewed install-time `scripts/patch-filament-modal-close.php` scopes `wire:target` to `unmountAction,unmountFormComponentAction` on the **native** close button. It is invoked by Composer before `filament:upgrade`, checks the reviewed vendor version, exact modal and icon-button artifact identities and template replacement, is idempotent, and fails closed on unexpected upstream changes. It does not add click interceptors, retries, a second close lifecycle or a parallel autosave implementation; a source-level patch is **not** evidence that a specific browser has the correct generated vendor assets. Livewire 4.4 queues non-async Actions on the same component while another Action request is active, so edit persistence and native close require no second client-side close handler, custom lock, timeout or focus-interception path. The shared Edit `after()` hook only keeps the modal open. **Neither**
`AdminDialog::edit()`, a Domain save, nor the Audit context automatically
produces a Notification. The existing Action owner or an intentionally
shared mutation-feedback boundary must call `AdminNotifier` after verifying
an actual change. Dynamically visible fields using `afterStateUpdated`
may use that field boundary instead of the form Action, but not both.
The shared adapter does not install a second success/failure channel.

An Edit regression must prove the complete observable lifecycle: change
persists, Activity is accurate, one durable mailbox Notification and one
immediate `admin-header-notification` event are created on real change,
the dialog remains mounted, and close/reopen shows the value. No-op,
validation failure and a duplicate modal-level event cannot create a
success Notification. Test both form-level and field-level callbacks. See
`docs/admin/notifications.md` and `docs/operations/testing.md`.

Undo must extend the existing Activity/Audit receipt architecture. Do not create an independent dialog snapshot/rollback system. An Undo action may only be shown for mutations that have safe current receipts; applying Undo creates inverse editorial actions through the canonical `AdminUndoService` path.

## Pages dialog identities

These examples apply the existing shared Create/Edit Action lifecycle; they do not introduce a page-specific persistence engine.

- **Pages · Settings:** The retired `ManagesSitePagesSettings::pagesSettingsAction()`, `PagesSettingsDialog` and Home-routing helper modal are not current actions. The native `SitePages` **Settings Stage** now owns site-wide Page Heading defaults in `pagesHeadingSettingsPanel()` and persists changes through the existing `AdminSettingsService::updatePublicContent()` path, with the shared Stage/Preview contract. Do not revive a second modal-only settings store. [Pages Stage implementation](../../app/Filament/Pages/SitePages.php).
- **Pages · Add page:** `ManagesSitePageCreateDialog::addPageAction()` is a full Create dialog; its submit uses the canonical `AdminIcon::Pages` instead of the generic checkmark. Other Create tasks retain their normal shared confirmation icon.
- **Pages · Edit page:** `ManagesSitePageEditDialog::editPageAction()` uses `AdminDialog::edit()` with the **actual persisted Site Section title** as `name`, never the navigation display label. Its mutation uses a row lock and compares the latest stored state with the expected modal baseline; `updateDialogIdentity()` preserves an independently authored `navigation_label` (and lets only labels following the old title follow a genuine rename). The former documented presentation-label-to-title collision is an **older source defect**, not the current `dev@50998968` behavior. Browser concurrency/no-op acceptance remains separately unverified.

**Source:** [Pages Create](../../app/Filament/Pages/Concerns/ManagesSitePageCreateDialog.php) and [Pages Edit](../../app/Filament/Pages/Concerns/ManagesSitePageEditDialog.php). Actual browser interaction was not re-executed for this documentation change.

## Journal Blog/Exhibitions edit actions

Blog New, Selected and Edit use the Exhibition editorial text and Gallery panel builders, with real independent visibility switches and the same media picker/table composition. The ordinary Title/Cover row is followed by a plain two-field Alignment/Size row visible only while a cover is selected; it is not a separate disclosure panel. Schedule publication follows in a central switched panel with the date/time control inline. No persistent field-help prose or duplicate Rich Text headings are rendered. Override Defaults remains Edit-only.

[`JournalWorkspace::editPostAction()`](../../app/Filament/Pages/JournalWorkspace.php) and `editExhibitionAction()` reuse the native `journalEditHeaderActions()` projection. Each action carries the **persisted entry ID**, not a mutable row position. Move up/down remounts the current Edit Action for that ID while native journal domain commands retain their existing audit and publication guards:

- **Blog:** Move up/down, state-dependent Publish/Unpublish/Cancel schedule/Restore and Delete. Published or scheduled items block Delete; archived items block Publication. Schedule is not a header or row action. The shared Schedule publication panel in New, Selected and Edit (including the standalone Edit resource) uses the central date/time control and the existing domain scheduling transition. A cleared date cancels a schedule; an unchanged date is a no-op.
- **Exhibitions:** Move up/down, Publish/Unpublish and Delete. Published Exhibitions block Delete. Domain actions remain on `JournalWorkspace`; field autosave belongs to the mounted native Edit Action.

Blog and Exhibition Create Actions remain `Large` tasks with one explicit Create commit. Stage New and Add use the same personal Journal auto-publish preference; eligible submissions become Published in Working when enabled, otherwise Draft. Explicit Blog schedules take precedence. Schedule changes are atomic with the editor save and never bypass the separate Publication Commit.

The shared [Convenience Settings panel](../../app/Filament/Support/PageWorkspaceSettingsDialog.php) serves Pages, Custom Pages, Gallery and Journal Settings dialogs only, with the canonical Help bulbs. Journal uses one personal scope for both templates. Its deletion preference bypasses confirmation for single and explicitly selected entries; only entry-owned media usages disappear, not independent Storage assets or other content. Pages and Custom Pages retain mandatory independent-dependent-content review, and Gallery retains its original-file and bulk review rules. When a Journal Delete confirmation is required from Edit, the native nested action retains the parent editor. Back leaves the same saved Edit mounted. X, Escape and backdrop dismiss both dialogs without deleting. A successful deletion still closes both actions through the existing domain completion path. Published/scheduled protections are unchanged.

**Current Exhibition form source (reviewed through `dev@50998968`):** [`JournalEntryEditorSchema`](../../app/Filament/Support/JournalEntryEditorSchema.php) owns the shared New/Selected/Create/Edit fields. Its Exhibition-specific **Override Exhibition Details**, Description and Gallery PanelControls share the native stage and dialog control grammar, while the separate Organizer/Venue directory row and Vernissage/Starts/Ends row remain ordinary fields. The details toggle/Hide checkbox projection and directory fallback are owned solely by [Exhibition Editorial](../content/exhibitions.md); do not introduce a parallel modal editor or stale section wrappers. Source inspection is not live browser acceptance.

## Gallery Artwork edit/create and Materials

The Gallery uses one [`ArtworkEditDialog::schema()`](../../app/Filament/Support/ArtworkEditDialog.php) for its two Artwork editing modes; [`GalleryWorkspaceArtworkDialogs::artworkCreateFormSchema()`](../../app/Filament/Pages/Concerns/GalleryWorkspaceArtworkDialogs.php) reuses the same schema with `creating: true`, including slug-uniqueness checks. Create still requires an explicit submit; mounted Edit uses the existing **discrete semantic-change autosave** path. Sharing field definitions does not create an alternate persistence owner.

**Artwork Description (source reviewed through `dev@b20f2dc4`):** Full **Add Artwork** and **Edit Artwork** dialogs use the same collapsible **Description** `AdminPanelControl::make()` with the persisted `description_enabled` toggle and the existing panel-embedded `AdminRichText` field (hidden duplicate label, 10,000-character limit). Add initializes the toggle to true; Edit hydrates the saved value. Turning it off hides the editor body without erasing the saved `description`. The compact Stage variant still omits this panel; do not infer a duplicate Stage toggle or second Description model. The same canonical `ArtworkDraftService` validates and saves the optional Boolean. The new column defaults **true** in Working and Committed, preserving prior descriptions. On public Artwork detail the narrative and description-derived meta text are rendered only if enabled and nonempty. The old hardcoded description divider is removed entirely, including when a description is visible. [Public Artwork](../public/site.md) owns the rendering; persistence and Browser re-open checks remain distinct.

**Integrated Create persistence correction (`dev@430bcd97`):** `AdminPanelControl::make(..., saveDisabledValues: true)` explicitly keeps the disabled panel group's values in submitted form state. `ArtworkEditDialog` enables this option only for Create (`saveDisabledValues: $creating`), so entering Description text and disabling visibility before Add Submit retains the authored text and false visibility. Edit remains an ordinary native autosave; do not make all disabled panels persist their fields indiscriminately (inherited Exhibition details and other panel-specific rules differ). [GalleryArtworkEditingTest](../../tests/Feature/Admin/Gallery/GalleryArtworkEditingTest.php) now covers `creates an Artwork with existing Storage media and retains authored Description visibility without manufacturing an ALT override` with both visibility values.

The Gallery Edit header uses [`artworkEditHeaderActions()`](../../app/Filament/Pages/Concerns/GalleryWorkspaceArtworkDialogs.php): Move up/down remount against the persisted Artwork ID, Publish/Unpublish reuse the row's domain publication owner (with confirmation on Unpublish), and **Remove only detaches the Artwork from this Gallery**; it does not delete the Artwork record or its media. Remove is unavailable for a published Artwork. The existing mutation owner supplies feedback and refresh; reading this source does not prove complete Livewire Action flow acceptance.

**Artwork Position in Gallery Edit (source `dev@ac5d6c9b`):** The one-based Position field appears only when editing inside a Gallery. Manual sorting allows positions **1…Gallery size**; automatic date sorting displays the current rank read-only with advice to change Gallery sort mode. The same audited gallery/order transaction accepts both this one-based rank and the normal zero-based native drag target. Invalid, out-of-range, unchanged or auto-sort moves cannot silently reorder or report success; actual browser save/reopen remains to verify.

**Materials dialog (current source through `dev@232ef1af`):** `GalleryWorkspaceUploadSettings::materialPresetsAction()` is a `Default`-size **`AdminDialog::viewer()`** headed **Materials**. The modal displays the shared material directory; **Add, Rename and Delete each invoke their existing canonical material preset service immediately** through `saveMaterialChange()`. Validation failure reports no false success and unchanged input is a no-op. It is **not** the former draft Repeater/Command dialog with a batch `Apply changes` footer. The shared **Materials viewer** and editable **Artwork Material combobox** are distinct: the former immediately applies explicitly requested catalog Add/Rename/Delete; the latter merely supplies a changed material name to the already-existing Artwork Create Submit or Edit semantic-change autosave. An unknown typed name is created or reused only by `ArtworkDraftService::resolveMaterialName()` inside the actual editorial transaction, not by opening the list or typing each character. This does **not** promise to postpone an Edit autosave until its native X is clicked. The old `ArtworkMaterialSelect` is removed. The current combobox displays the **literal stored Material name**; only `ArtworkMaterialPresetService::resolveName()` retains a backwards-compatible case-insensitive lookup for a uniquely typed HTML-entity-decoded historical value, without rewriting the existing preset's stored identity. [Shared control details](controls.md#artwork-material-combobox-and-creation-boundary) own focus, dropdown, validation and grouped Organizer/Venue differences. No browser interaction or persisted-name test was executed here.

## Exhibition map autosave

The Exhibition Map uses the same `AdminDialog::edit()` semantic-change pathway as the other fields, without another Save Action, timer or competing `->live()` transport. Enabling/disabling, atomic geocoding failure, coordinate projection and resetting a rejected toggle are owned by the [Exhibition Map architecture](../architecture/exhibition-map.md), not a duplicate map lifecycle in this dialog contract.

## Controls

Dialog schemas use the canonical controls from `docs/admin/controls.md`. A dialog does not get a separate form design language. The panel-wide `AdminControl::register()` adapter means ordinary Filament TextInput/Select/Checkbox/Toggle/etc. instances still receive the canonical wrapper and geometry; specialized editors continue to use their named canonical control components.

## Motion

Admin dialog motion is shared rather than page-local. Standard task dialogs open and close on a short top-right-origin path aligned with the native close control:

- enter: 220ms, from scale(.985) with a slight up/right offset into the resting position;
- leave: 200ms, back toward that same top-right point;
- overlay: 260ms, so the dialog clears before the dimming fully disappears;

Do not add page-specific modal transforms, animation timings or alternate close trajectories.

The frame uses one restrained corner radius. On a wide viewport with a
fine primary pointer, the shared header can move a dialog by dragging or
by pressing Alt plus an arrow key while the header is focused. On touch-first
devices, including landscape phones, and in narrow viewports dialogs stay
in their original position. Touch gestures and header controls retain
their native behavior, and desktop moves stay within the dialog work area.

## Scrolling and responsive behavior

Width modifiers are desktop maxima, not fixed mobile widths. On narrow viewports the shared contract reduces the viewport gutter and lets the dialog fit the available screen. Long content scrolls inside the native modal behavior; page-local horizontal compensation is forbidden.

Dialog-internal scrolling remains visibly discoverable. The shared contract styles the internal scrollbar as a narrow, low-contrast thumb with a transparent track; it must remain wheel, trackpad, touch and keyboard scrollable. Do not hide dialog scrollbars by default.

**Accepted regression evidence and upgrade gate (2026-10-11):**
- Preserve the long-page, short-page and nested-dialog cases in
  [`tests/js/filament-scroll-lock-patch.test.mjs`](../../tests/js/filament-scroll-lock-patch.test.mjs)
  and the currently authored browser cases in
  [`dialog-lifecycle.spec.mjs`](../../tests/browser/e2e/admin/dialog-lifecycle.spec.mjs) and [`dialog-scroll-lock.spec.mjs`](../../tests/browser/e2e/admin/dialog-scroll-lock.spec.mjs).
  Existing browser acceptance is a protected input; reading or running a
  source test alone does not repeat that acceptance.
- `composer.json` applies [`scripts/patch-filament-scroll-lock.php`](../../scripts/patch-filament-scroll-lock.php)
  before `filament:upgrade` publishes vendor assets. The production Docker
  image must contain the patched build output. Filament Support upgrades
  require deliberate review of the patch's version guard and lifecycle.
  The failed-fast version check must not be silently removed.
- Do not replace the accepted long/short behavior with upstream
  `overflow: hidden`, `scrollbar-gutter: stable`, permanent body padding,
  synthetic short-page scrollbars or independent application lock counters.
  Validate no scrollbar flash through the actual close/leave animation.

Opening or closing a blocking admin task dialog keeps Filament as the sole lifecycle and document-scroll-lock owner. The pinned `filament/support` v5.12.1 bundle is corrected **at build time** by `scripts/patch-filament-scroll-lock.php` before `filament:upgrade` publishes the asset; the runtime retains one Filament lock counter. The lock preserves a preexisting native vertical scrollbar without reserving space on short pages. Its existing Filament lock counter has two legitimate states based on the document at first acquire: on a scrollable page, the body is frozen while root scrollbar width and scroll position are retained; on a short page, only root overflow is hidden, because there is no background document scroll range to freeze. In particular **never set body position, min-height, or a forced scrollbar on short pages**: detaching and restoring the body produces a brief scrollbar flash during modal close. All touched inline styles and the original scroll position are restored on final unlock. The patch verifies the exact pristine distributed bundle (including reconstruction on repeat), rejects unreviewed versions or bytes and never adds a second Alpine modal or application-level global scroll interceptor.

Filament owns: modal state, background lock, focus trapping, Escape, native X, animation, destroy and lock cleanup remain framework-owned. The shared dialog-geometry companion may only measure the current Main frame, apply placement variables to the persistent HTML root and reset dialog-internal scroll on the actual `x-modal-opened` transition. The Filament modal's frame CSS is declarative and cannot disappear when Livewire replaces the modal element after a field change. Its native backdrop blocks wheel/touch overscroll chaining into the still-visible document scrollbar. It must not remeasure on Filament's `open-modal` signal, which can be repeated when a mounted Action updates without closing. It must not call `window.scrollTo()`, change document overflow/padding, install global wheel/touch/key scroll interception, preserve a second lock counter or add a modal-lock class. The native window remains in Filament's grid row 2, but the shared admin dialog frame fixes row 1 at zero and lets the final row absorb unused height. Conditional fields therefore change the window height without changing its top position. The outer modal container is positioning geometry only; `.fi-modal-content` is the sole dialog-internal scroller. Page-local scroll-lock workarounds are forbidden.

## Header Action continuity in current editors

At reviewed `dev@434975e1bd09`, non-destructive editor header Actions (such as Publish/Unpublish and Move) retain the active Filament edit modal when supported, and refresh its editorial projection instead of silently closing an unfinished editor. Gallery explicit Upload/Edit and artwork Unpublish have their own navigation/projection semantics; the published primary asset may not be silently detached. The framework retains sole modal, focus and scroll-lock ownership. Source inspection is not browser acceptance; regressions for nested Contact autosave, dialog closure, stale editor identity and no-op Audit/Notification remain eligible for direct-`dev` tests.

