# Admin Notification contract

## Scope

A project Notification **message** has two projections:

- the **Dashboard mailbox** stores a user-scoped `AdminNotification` record;
- the **header Notification surface** delivers the message immediately when its recipient is the admin currently using the browser.

**One `AdminNotifier::notification()` invocation generates one logical Notification.** With several verified Activity presentations from the same action, it aggregates their audit IDs into one action message; with a single ordinary successful edit, it uses the canonical Activity presentation. Confirmed partial action outcomes preserve their authored severity and summary with surviving Activity references. Source-reviewed through `dev@1a95bc30`; integrated runtime and browser acceptance remain unverified.

Activity and Publication remain separate domain systems. The header is never a persistence source and the Dashboard mailbox is never reconstructed from browser state.

## Canonical authority

`App\Domain\Admin\AdminNotifier::notification()` is the single Notification write API.

A Notification call:

1. normalizes bounded plain-text title, body, status and context;
2. resolves the recipient from an explicit user or the authenticated admin;
3. resolves the typed `AdminNotificationActivity` policy: `Canonical` consumes surviving Activity on success and discards pending context on non-success; `ActionSummary` consumes surviving Activity for a verified committed action outcome, including partial success, retaining its authored title/body/status; `Independent` leaves the current action's pending Activity untouched;
4. one canonical successful audit uses its Activity headline/details and `activity:<id>` source (retaining authored body if no Activity details exist); action summaries and multiple eligible audits retain the authored result and complete ordered `metadata.audit_event_ids`, with the last audit as the representative reference/default source. The request context has no nine-audit truncation. If no eligible Activity exists, the supplied message is used;
5. the single `recordAndSurface()` call creates at most one durable row per `(user_id, source_id)` and surfaces the message only for the matching browser actor (or places it in the bounded session queue). A nonmatching background recipient gets mailbox persistence without an immediate header event.

There is no parallel `inbox()`, `both()`, framework-toast or compatibility API.

Background jobs and other server-side processes use the same method with an explicit recipient and stable `source_id`. Without a matching browser actor, only the durable mailbox projection is produced.

Pre-authentication messages cannot have an admin mailbox recipient. They may use the same immediate session/header transport, but they do not fabricate an `AdminNotification` owner.

**Architecture evidence and open runtime boundaries:** The descriptive [Notification transport graph](../architecture/admin-notification-transport.md) traces the audit context, `firstOrCreate`, Livewire/session header, JavaScript queue, user-scoped Dashboard reads and the pin/retention boundary derived from `pruneFor()`. Reconcile its source baseline with the current notifier; source inspection does not replace executed acceptance of this normative contract.

## Source identity and idempotency

Every durable Notification has a `source_id`. The database uniqueness contract `(user_id, source_id)` is authoritative.

Callers should provide a stable source id for retryable external/domain conditions, for example:

```text
publication-failed:attempt-481
media-processing:asset-72:job-938
storage-capacity:critical:2026-09-14
```

Ordinary one-off admin messages receive an origin-generated Notification source id.

With exactly one eligible Activity, `AdminActivityNotificationContext` supplies the canonical Change/Details and audit ID. With **multiple** eligible Activities, one action-level Notification references the last `audit_event_id` and retains the complete `metadata.audit_event_ids` list; append-only Activity stays the forensic record.

**Idempotency scope:** `AdminNotification::firstOrCreate()` deduplicates only the **mailbox row** for a stable recipient/source pair. The current implementation calls `surfaceNotification()` even when `firstOrCreate()` returns an existing row. Thus a retry with the same source id can still yield an additional header event or pending-session message. This is a **source-observed behavior**, not a claim that duplicate presentation is the intended acceptance contract. A focused runtime test should determine whether header delivery should also be suppressed on a repeated source. Do not claim exactly-once UI transport based on the database uniqueness key alone.

## Admin mutation feedback integration

**Persistence, Activity and Notification are independent**, not an
automatic pipeline. `AdminAuditService::record()` appends Activity and
`AdminActivityNotificationContext` holds a presentation to be consumed if
someone calls `AdminNotifier::notification()`. Neither automatically
sends a Notification after a database write.

Every authenticated **editorial** UI mutation owner must enforce:
`validate → mutate via canonical Domain service → inspect actual changed
result → refresh UI state → AdminNotifier success (if changed)`.

Inbox-only user interactions (mark read/unread, pin/unpin, dismiss or
delete a Notification) are explicitly exempt from creating another
Notification, preventing self-generating messages. Such exceptions must
be documented at the owning user action, not inferred for unrelated edits.
Notification delivery must happen after successful mutation; a no-op,
failed validation or rolled-back operation emits no success message.
For nested/selected actions, put feedback at the single existing
mutation boundary; do not duplicate notifications in outer Actions.
If the operation also generates Activity, ordinary successful edits consume its
canonical presentation rather than creating competing descriptions. Confirmed partial
outcomes use `ActionSummary` at the existing action boundary, preserving their failure
reasons and actual surviving audit evidence. Independent system feedback uses
`Independent` and must not consume or discard another action's pending context. Non-admin/background services may need a
different recipient and should not be forced to emit an admin UI event.

**Required proof:** for representative edit/selection/ordering flows
including Pages/Home heading, Home List/Contact child, General, Journal,
Custom Page, Gallery and Storage, exercise the **real** Livewire action/
form-update path. Assert persisted data, Activity and **action-level Notification cardinality**: one for a single-Activity edit, **one aggregate message** for one submitted action with multiple eligible Activities, and full `metadata.audit_event_ids`. Assert the matching mailbox row and header event for the actor; separate user actions remain separate Notification calls. Repeat the same value and
test invalid input: no success Notification and no duplicate audit.
Close/reopen edits to confirm persisted state. A test merely asserting
a Domain service updated a row does not prove Notification delivery.
Source inspection and unexecuted tests are hypotheses, not runtime proof.

## Header shell

The header surface is a persisted SPA-shell element rendered through the panel-level `BODY_END` hook, **after** the page's `.admin-workspace` element in document order. It is deliberately outside Livewire page/topbar components so Livewire `@persist` can keep the same DOM while the one-time `admin-notifications.js` controller keeps queue, timer and remaining-lifetime state across `wire:navigate` visits. This order is required for CSS anchor positioning: Filament's native scroll lock fixes the document body for scrollable pages with an open dialog, and an earlier fixed Notification cannot anchor to a later workspace in that state. Neither the scroll-lock owner nor Notification sizing/animation has an alternate modal-specific path.

Its only ingress is the project-owned `admin-header-notification` event plus the bounded session queue used for real full-document/redirect boundaries.

All statuses share one fixed-height inline message line. Icon, title, colon and body share the typographic flow; icon alignment uses font-relative capital-letter height. On insufficient width the text ellipsizes without changing the stored message. The full current text is available through the native hover title and, for authenticated recipients, the durable mailbox; hover alone is not a guaranteed touch or keyboard disclosure. No separate multiline danger layout or narrow-screen body suppression.

The runtime owns only presentation state:

- current message;
- bounded FIFO queue;
- absolute `expiresAt`;
- bounded seen ids;
- status;
- remaining visible lifetime.

It does not own persistence. Navigation must not restart the visible lifetime. Queue order must survive normal SPA navigation. The visible Header Notification has one dismiss control after its timer and queued-message count. Dismissing the current message starts the existing leave lifecycle and advances the same bounded FIFO queue. This is presentation-only: it neither marks nor deletes the durable Dashboard mailbox entry. The dismiss button stays on the Header layer above blocking dialog backdrops, without changing Filament's modal open/close or scroll-lock ownership.

Local `setTimeout` callbacks may drive the active presentation/countdown. Do not introduce polling, intervals, requestAnimationFrame loops, observers or periodic Livewire requests for Notification persistence or delivery.

## Dashboard mailbox

`AdminNotification` is the durable user-scoped record and remains a source in `DashboardFeed`.

Mailbox behavior includes:

- read/unread state;
- deletion;
- pinning;
- configured retention;
- filtering/search;
- optional bounded action/entity/audit/publication context.

Deleting or pruning a Notification never deletes Activity or Publication history.


### Consecutive notification groups

The Dashboard groups consecutive successful single-audit editorial edits of the same
record by the same actor into one **expandable table presentation**, regardless
of which eligible field was changed. Successful single-audit ordering messages
reuse their canonical Activity ordering projection identity. Consecutive non-audit
warning, danger and information messages with a nonempty body may group only when
the stored title, body, status, recipient and available type, entity, publication,
link and metadata context match. Such groups count **messages**, not changes or
proven identical object edits. Action summaries are not grouped as single-target
edits of their final audit. An intervening unrelated visible entry interrupts a group.
There is no time threshold and no additional stored group or synthetic
Notification. Grouping is limited to the visible page; filtering and ordinary
pagination retain their existing semantics. Pinned entries remain individual
priority rows.

Collapsed groups retain the canonical table columns and provide **Open all**,
**Pin all**, **Read/Unread all**, and **Delete all**. Opening presents the real
messages in one viewer and marks those messages read. If any member is unread,
the group's read command marks all as read; only when every member is read does
it offer Mark all unread. Pin applies to each real Notification. Group deletion
removes each underlying Notification once, preserving user-scoped permissions,
pin cleanup and retention rules. Expanding keeps each child message's regular
actions. Group and multi-selection operate only on real message keys, never an
additional parent identity.

The shared Dashboard deletion confirmation may offer the canonical **Delete
messages without confirmation** checkbox. Checking it changes the saved
Dashboard preference only after the destructive action is confirmed; cancelling
does not change the preference. When the preference is already enabled,
deletion uses the established direct-action path.

The Notification title identifies the edited object and field concisely. Its
viewer displays available canonical Audit field changes as labeled **Before**
and **After** values rather than repeating the same detail in both title and
body. The same structured detail presentation is reused for individual and
grouped messages. Historical generic titles can be projected more
informatively when linked Audit evidence survives, without rewriting mailbox
or immutable Activity records. Other non-Audit messages retain their authored
content. Action-summary viewers load all surviving linked audit references in stored
order on open, not per list row, display their available change details and identify
missing historical references without inventing evidence.

## Versioned Dashboard release communication

Announcements and Changelogs are immutable, Git-owned Markdown documents,
projected by the existing `DashboardFeed` rather than persisted as editable
Notification content. Their read/unread and automatic highlight-pin receipts
are **per-admin** in `dashboard_feed_release_states`. New documents are
unread until opened or explicitly marked read; marking unread is reversible.
The newest Announcement is the first default pin and the newest Changelog
the second. Older automatic highlights lose their automatic pin when
superseded; explicit admin unpin or reordered/manual pins are respected.
Announcements and Changelogs cannot be deleted from the Dashboard.

Ordinary administrator Notifications remain separately persisted, deletable
and subject to retention; their sender is presented as System, not as a
human administrator. Contact messages retain their actual sender.
Bulk read/unread applies to all readable feed entries, whereas delete actions
remain restricted to Contact and Notification records. These inbox interactions
must not recursively generate a Notification.

## Activity relationship

Activity is immutable factual history of successful administrative mutations.

For successful mutations, Notification copy should reuse the canonical Activity `Change` and `Details` presentation when available. The Notification may link to the related audit event through `audit_event_id`.

This does not make Notification a second audit log: Activity remains the forensic record, while Notification is the user-facing mailbox message and immediate status projection.

## Publication relationship

Publication state and history remain owned by the Publication domain.

Publication success/failure may create Notifications through the same canonical notifier. A failure can include a stable source id and an action back to Activity/preflight. Notifications never become a rollback or publication-state mechanism.

## User isolation

Every durable Notification belongs to one admin user.

Reads, read/unread changes, deletes, pins, filters and retention must remain constrained by `user_id`. A browser must never receive another user's immediate header projection.

## Transaction semantics

A successful Notification that describes a database mutation must only be created after the mutation is known to have succeeded. No-op or rolled-back mutations must not leave durable success Notifications.

Failure Notifications may be created from a failure path when the failure fact itself is valid to retain.

## Forbidden parallel paths

Do not maintain:

- header-only administrative Notification APIs for authenticated users;
- a separate inbox-only API;
- a `both()` compatibility method;
- Filament framework notification cards for normal project Notifications;
- DOM scraping/observation as a Notification source;
- window mirrors or secondary Notification stores;
- page-local Notification renderers.

## Verification

Coverage should prove at least:

- a simple single-Activity success produces one canonical mailbox message and header event; an action with multiple eligible Activity presentations produces **one aggregated message** and header event with full audit-ID metadata;
- repeated stable `source_id` values deduplicate stored mailbox rows; investigate whether a repeated header event is intended or should be suppressed (not yet runtime verified);
- explicit `source_id` values remain idempotent per recipient;
- background delivery persists without requiring a browser session;
- mailbox reads/mutations remain user-scoped;
- Activity-backed success Notifications use canonical Activity presentation/context;
- the header surface is rendered at `BODY_END`, **after the workspace DOM**, outside Livewire page components, and uses `@persist`;
- the header queue and remaining lifetime survive SPA navigation;
- no parallel notifier API or framework notification renderer remains.

## Per-user language is presentation, not a new stored notification

At `dev@74e629274ac2`, `AdminNotifier::recordAndSurface()` keeps canonical durable English titles/bodies and source references. `translatedSurfaceMessage()` translates the **recipient-visible** header/pending message at render or dispatch time; old Activity/Audit and historical mailbox records are never rewritten into a user's temporary language. The per-user locale middleware covers authorized Filament and Livewire actions; this does not alter the single-notification-per-success-action cardinality, no-op policy, source ID or multiple `metadata.audit_event_ids` contract. [Admin language/regions](ui.md) owns language preferences. No newly executed Livewire delivery test is claimed.
