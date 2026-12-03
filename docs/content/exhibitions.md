# Exhibition editorial contract

**Source evidence:** Venue/Organizer inheritance, override and Hide controls, date-free Vernissage values, Stage preview and the shared calendar were inspected against `dev@14a3713e402936a5f047c720e89a5852571db752` (1 December 2026); earlier historical migration and gallery-ordering sections retain their previously pinned source review. No database migration, browser, native test or public runtime operation was executed in this Docs workstream. The integrated Testing source retains the date-free/non-expiring Vernissage, protected Stage-only unsaved target and seven Override/Hide contracts; the older Testing documentation about `show_vernissage`, expiry, general draft Preview and per-field Publish icons is superseded. The accepted executable transfer is documented in [Issue #34](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7333527351); it is not a new integrated-candidate run.

The Exhibitions Journal uses the canonical `Exhibition` model,
`ExhibitionEditorialService`, `JournalEntryEditorSchema` and public
`pages/exhibitions.blade.php` renderer. Do not introduce a second
editor, public list or geocoding path.

## Identity and location

- `title`: exhibition title.
- `organizer`: gallery, institution or other organizing party. This is the
  primary public summary attribution beneath the title.
- `venue`: actual physical exhibition venue, when different from the organizer.
- `location_text`: street address, not a venue or organizer name.
- `postal_code`, `city`, `country`: structured postal information.
- `external_url`: external exhibition information link, not an implicit
  organizer or venue identifier.

The public summary falls back to `venue` for unmigrated historical entries
that still use the ambiguous old field; it never silently appends `city` or
`country` to that byline. The detailed venue and OpenStreetMap map dialog
describe the physical location, not the organizer. Geocoding uses only the structured
street/postal locality/country fields; `organizer` and `venue` never
become address text. Changes to address inputs invalidate stored
coordinates via the editorial service.

The Organizer and Venue choices use the one shared editable/searchable directory control and their own reusable catalog records. Their two controls intentionally share a **single semantic form change after focus leaves both fields**, not a Livewire morph between Organizer and Venue selection; their individual values remain entangled throughout. The teleported saved-name popup, keyboard choice and batch trigger are described in [Admin Controls](../admin/controls.md#exhibition-organizer-and-venue-catalog-commit). **Directory inheritance supplies independent, saved Exhibition details, not live public references**: choose the Venue's address as a *whole* when at least one of its address fields is present; only when the Venue has no address at all use the Organizer's full address. Never splice missing Venue address fields from a different Organizer location. The Website independently prefers Venue website over Organizer website. The editor's read-only reference fields display the selected Organizer and Venue names; they do not create second editable copies. Inherited Website/Street/Postal/City/Country are actual field values (muted when matching the directory), **not placeholders**. On a directory-name change or on disabling a prior details override, refresh those snapshots through `ExhibitionEditorialService::projectDirectoryDefaults()`; explicit clears must remain explicit while editing overrides. The private Stage preview uses that same projection, not a second fallback rule.

The forward migration moves `venue` to `organizer` only for historical
`legacy-public-vita` records, whose migration proves the source field
was `organisation`. Other pre-existing `venue` values remain untouched:
their meaning cannot safely be inferred. They require artist review in the
Editor; their current byline stays visible as a compatibility fallback.
Both Working and Committed schemas receive the same new fields. Do not
rewrite retained publication checkpoints.

The 2026-10-20 legacy address reconciliation may copy the original dual
venue description for "Der blonde Hans" into the structured Address fields,
but only if the original source data remain unchanged. Description text is
not deleted. Public suppresses a description only when its content exactly
duplicates the structured address; no geographic pin is invented.

## Vernissage and dates

- `vernissage_at`: one optional opening value containing either a **real date and time** (canonical UTC timestamp string) or **time only** (`HH:mm`, 00:00–23:59). Time-only is local civil clock time, not an instant; it must not be assigned today's date or converted using an invented timezone/DST offset. Unset remains null.
- `opening_text`: preserved historical authored opening description, used for display only when the structured `vernissage_at` is absent.
- The **current public Vernissage display does not expire** when the date passes: `Exhibition::shouldShowPublicVernissage()` follows whether `vernissageDisplay()` returns structured or legacy opening content. A separate `show_vernissage` editing switch is **not** a current model authority.
- `starts_on` and `ends_on` are one **canonical partial-date format each**: `YYYY`, `YYYY-MM` or `YYYY-MM-DD`. `ExhibitionDate` validates calendar dates and the range without adding a separate precision flag. An empty Ends means a single date/period. Public display comes from those structured dates; legacy `date_text` is handled by strict historical conversion, not a current override of displayed or temporal dates.
- Temporal state is evaluated against each partial date's earliest/latest possible day. A definitely future range is Upcoming, a definitely passed range is Past, and **Current requires exact day precision**; an imprecise range encompassing today is Unknown rather than a fabricated precise current day.
- Admin uses the shared `AdminPartialDateControl` for Starts/Ends and its date/time variant with a **Time only** mode for Vernissage, not a native Filament DatePicker. `ExhibitionVernissage` normalizes valid clock strings and real date/time values; regional 12/24-hour formatting applies to display, but a clock-only value never undergoes timezone conversion. The same normalizer and model display path feed the Admin Journal row, the Public text and protected Stage preview; historical `opening_text` is fallback content. There is **no Apply button**: valid time changes use the existing field change/commit path. The single teleported shared calendar and the mounted Edit persistence boundary are described in [Admin Controls](../admin/controls.md#shared-partial-date-and-time-calendar). The forward migration changes the `vernissage_at` type in both Working and Committed `exhibitions` to `text` without inventing a second field or rewriting immutable historical checkpoints; its execution and historical restore compatibility remain unverified in Docs. Real popup/focus/keyboard/browser acceptance remains outstanding.

Changes use the existing transactional editorial/audit/notification path.
Ordinary protected Preview renders eligible published Working entries, while Public renders published Committed entries; an authenticated Stage-only draft overlay may show an unsaved target without publishing it.

### Automatic exhibition chronology

**Source reviewed at `dev@76121aae`:** `ExhibitionChronology::order()` is the shared date-order owner for the Admin Journal, its selected entries, and the standalone and embedded Public Exhibition lists. There is no manual Exhibition entry ordering. In order, the groups are:

1. Current: earliest closing boundary first.
2. Unknown with a start date: earliest latest-possible closing boundary first; this is an imprecise date range spanning today, not an undated entry.
3. Upcoming: earliest possible start first.
4. Past: latest closing boundary first.
5. Undated (no start): last, including an end-only legacy value.

An absent End uses the Start as the closing period. Equal dates are sorted by ascending saved positive record ID; unsaved drafts with temporary nonpositive IDs sort after saved ties. Sort keys are computed once per object before sorting, including distinct unsaved Preview objects. The timing filter `unknown` can include both imprecise and undated records even though they have different sort groups. Date changes can reorder an entry without a separate ordering mutation. The Blog retains independent manual ordering, and Exhibition Gallery media retain their own manual media order. Browser and runtime ordering checks remain unexecuted.

## Exhibition details override and public visibility

One **Override Exhibition Details** `AdminPanelControl` owns the details section in New/Selected Stage and Create/Edit dialogs. It contains the read-only selected Organizer/Venue references and editable Website, Street address, Postal code, City and Country snapshot fields. The reusable `AdminPanelControl::trailingCheckboxRow()` places a **Hide** checkbox to the **right** of each named field, not before or above it. The checkbox has a distinct UI key `hide_<field>`, which maps to the persisted inverse `show_<field>` once in `JournalEntryEditorSchema::detailsPayload()`; this must not be inverted again on Livewire hydration or during Stage/Selected transitions.

When **Override Exhibition Details** is disabled, individually authored overrides must **not** overwrite the stored directory-derived snapshot: its transition rehydrates inherited values and resets the seven Hide flags. `detailsPayload()` discards disabled edit values and lets the single editorial service project the current directory defaults. When enabled, an explicitly cleared editable field stays cleared and an individual Hide flag controls only public presentation, not whether the data remain editable. This one payload projection is shared by Create, mounted Edit, Stage New and Stage Selected, including the private preview. The source now uses the normal Edit autosave event path or the existing Stage native-change owner; it does not install an additional toggle autosave system. **Browser toggling and actual save/reopen behavior have not been independently accepted here.**

All seven `show_*` flags default visible when no override hides them. Public summary attribution, venue facts, website links, address composition and map-dialog text honor those persisted flags. A hidden Organizer never silently falls back to Venue when an Organizer exists; an independently visible Venue appears as its own detail fact. A historical entry without Organizer keeps its Venue byline fallback without duplicate Venue fact. Hiding an address label does **not** silently turn off `map_enabled`: enabled OpenStreetMap maps may expose coordinates. Disable the map separately to conceal the location itself.

Admin labels use Laravel's current `admin_language`; date and time rendering uses `RegionalFormats` with independently selected Admin and Public regions. The legacy `opening_text` is authored fallback content, and `date_text` is strict historical conversion input, **not** an active date display override. Address-only map geocoding remains one domain responsibility, independent from public Hide presentation.

## Exhibition editor layout and audit

Exhibition Create/Edit and Stage use the shared `JournalEntryEditorSchema`, with ordinary fields plus the **Override Exhibition Details**, Description and Gallery `AdminPanelControl` sections; these are not a second page-editor architecture. Organizer/Venue directory selections stay in the shared input row; the Override panel then owns the linked detail snapshots and right-hand Hide checkboxes. Vernissage/Starts/Ends share one three-field date row; no active free-text date override editor is added. Gallery presentation spans the full form width. Gallery media uses
one shared **ranked** `AdminTableRepeater` with visible one-based Position,
its own Drag handle and canonical Storage picker/actions. For the Exhibition
Edit action, the native `wire:sort` calls `JournalWorkspace::sortExhibitionGalleryMedia`
with the existing row key and zero-based target index. That owner rejects the
wrong Journal template, an unmounted/different Action, missing/invalid keys,
out-of-range positions and no-op movement; valid moves reorder the **current
mounted form state** and persist through the existing `callMountedAction()`
path. It is not a second media-storage service or a separate save timer.
The component reuses shared `admin-table__col-position`, Drag, media/control
and action tracks. Video playback preferences stay attached to the **same
selected media usage**, not to a visual row number. Select, move, add/remove
and other media edits follow the common Edit autosave and Publication boundary.
The source contains an authored focused Exhibition Gallery ordering test, but
this Docs review has not run it or performed a browser drag interaction. Validation and publication behavior are unchanged;
Blog retains its existing field order.

Per-field visibility changes use the canonical `exhibition.updated` audit
action and mutation snapshot, without unsupported audit metadata or a
separate action catalog entry. No-op visibility changes do not create audit
or notification records. The current details panel's form/Stage wiring has source-reviewed corrections, but isolated assertions do not prove every browser save, toggling or catalog popover interaction.
