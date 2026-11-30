# Exhibition editorial contract

**Source evidence:** Vernissage, date precision and the shared calendar were reconciled through `dev@c7625993401e585e7074844955685bb7573e4187` (30 November 2026); other editorial sections retain their earlier `dev@671d8214e060` source review. Neither review is a newly executed browser or application test.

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

- `vernissage_at`: optional **exact date and time** of the opening event, independent of the exhibition duration; an unset value remains unset and is never persisted as today's date.
- `opening_text`: preserved historical authored opening description, used for display only when the structured `vernissage_at` is absent.
- The **current public Vernissage display does not expire** when the date passes: `Exhibition::shouldShowPublicVernissage()` follows whether `vernissageDisplay()` returns structured or legacy opening content. A separate `show_vernissage` editing switch is **not** a current model authority.
- `starts_on` and `ends_on` are one **canonical partial-date format each**: `YYYY`, `YYYY-MM` or `YYYY-MM-DD`. `ExhibitionDate` validates calendar dates and the range without adding a separate precision flag. An empty Ends means a single date/period. Public display comes from those structured dates; legacy `date_text` is handled by strict historical conversion, not a current override of displayed or temporal dates.
- Temporal state is evaluated against each partial date's earliest/latest possible day. A definitely future range is Upcoming, a definitely passed range is Past, and **Current requires exact day precision**; an imprecise range encompassing today is Unknown rather than a fabricated precise current day.
- Admin uses the shared `AdminPartialDateControl` for Starts/Ends and its date-time variant for Vernissage, not a native Filament DatePicker. The single teleported shared calendar and existing mounted Edit persistence boundary are specified in [Admin Controls](../admin/controls.md#shared-partial-date-and-time-calendar). Region and timezone influence display/time conversion only. Real popup/focus/keyboard/browser acceptance remains outstanding.

Changes use the existing transactional editorial/audit/notification path.
Public preview may include drafts; normal Public is publication-filtered.

## Per-field public visibility

The existing exhibition Editor exposes small Publish/Unpublish icon actions beside
the labels for Organizer, Venue, Exhibition website, Street address, Postal code,
City and Country. Each action controls only that field's public presentation;
source values remain editable, retained and available for map geocoding.
All seven fields default to visible for existing and new exhibitions. New
drafts expose the visibility actions after their first save.

These actions use the normal audited exhibition domain and do not introduce
a second geocoding or publication system. Their changes are Working changes
subject to the usual site Commit; they are not instantly deployed to Public.

Public summary attribution, venue facts, website links, address composition and
map-dialog text honor these settings. A hidden Organizer never silently falls
back to Venue when an Organizer value exists: an independently visible Venue
appears as the detail fact instead. Historical entries without an Organizer
keep their Venue summary fallback without a duplicate Venue fact. The map's independently controlled
`map_enabled` option is **not** silently changed by hiding an address label:
an enabled map can still reveal coordinates through OpenStreetMap. Turn off
the map separately if the location itself should be hidden.

Admin labels are translated at render time through Laravel using the user's
`admin_language`. The date pickers, admin table and public date strings use
`RegionalFormats` with the respective independent admin/public region.
Legacy opening text remains authored content; historical `date_text` can be normalized only at the explicit strict conversion boundary and is not an active free-text date display field.

Visibility icons reconcile the optimistic `JournalWorkspace::entryEditorOriginal`
snapshot for their own flag and record timestamp, retaining edit-dialog
autosave and detection of unrelated concurrent changes. The historic rule
that entries lacking a genuine street address do not render an Address fact
is preserved; hiding an existing street can still show opted-in locality.

## Exhibition editor layout and audit

Exhibition Create and Edit use the same flat Filament schema with the shared
admin dialog spacing. There are no Basics, Organizer & location, Text, Dates,
Gallery or Map section wrappers. Organizer, Venue, Exhibition website and
Street address each occupy a full row; City and Postal code share a row;
Country occupies the next full row. Start/End partial-date and Vernissage date-time controls follow the cover field; no active free-text date override editor is added. Gallery presentation spans the full form width. Gallery media uses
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
or notification records.
