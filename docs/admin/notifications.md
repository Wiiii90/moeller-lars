# Admin Notification contract

## Scope

A project Notification **message** has two projections:

- the **Dashboard mailbox** stores a user-scoped `AdminNotification` record;
- the **header Notification surface** delivers the message immediately when its recipient is the admin currently using the browser.

**One `AdminNotifier::notification()` invocation produces one logical Notification.** Current source `dev@1a95bc30` adds explicit `AdminNotificationActivity` policies: **Canonical** ordinary success, **ActionSummary** for a confirmed batch or partial outcome and **Independent** for unrelated system feedback. One call still writes at most one mailbox row and sends one header/pending payload; an authored test is not runtime acceptance.

Activity and Publication remain separate domain systems. The header is never a persistence source and the Dashboard mailbox is never reconstructed from browser state.

## Canonical authority

`App\Domain\Admin\AdminNotifier::notification()` is the single Notification write API.

A Notification call:

1. normalizes bounded plain-text title, body, status and context;
2. resolves the recipient from an explicit user or the authenticated admin;
3. selects the optional `activity` policy (`Canonical` by default): Canonical **success** consumes still-recorded Audit presentations, Canonical non-success **discards** them, `ActionSummary` consumes them **regardless of severity**, and `Independent` neither consumes nor discards unrelated pending Activity;
4. for **one** Canonical success Activity, uses its headline/Change and Details (falling back to the caller's body when Details is empty) and source `activity:<id>`; **multiple** Canonical Activities or **any** ActionSummary with recorded Activity retain caller-authored title/body/severity, use the last ID as audit link and include ordered `metadata.audit_event_ids`, defaulting source to `activity:<last-id>` when none is provided; with no consumed Activity the supplied message remains;
5. calls `recordAndSurface()` **once**, deduplicating only the mailbox record for `(user_id, source_id)` while surfacing a message to the matching browser actor (or bounded session queue). A different recipient receives no header in the current browser.

There is no parallel `inbox()`, `both()`, framework-toast or compatibility API.

Background jobs and other server-side processes use the same method with an explicit recipient and stable `source_id`. Without a matching browser actor, only the durable mailbox projection is produced.

Pre-authentication messages cannot have an admin mailbox recipient. They may use the same immediate session/header transport, but they do not fabricate an `AdminNotification` owner.

**Source trace and open runtime boundaries:** The [Notification transport architecture](../architecture/admin-notification-transport.md) follows Audit context, `firstOrCreate`, Livewire/session delivery, JS FIFO, per-user Dashboard reads and the pin/retention boundary inferable from `pruneFor()`. Its source review does **not** replace executed acceptance of this normative contract.

## Source identity and idempotency

Every durable Notification has a `source_id`. The database uniqueness contract `(user_id, source_id)` is authoritative.

Callers should provide a stable source id for retryable external/domain conditions, for example:

```text
publication-failed:attempt-481
media-processing:asset-72:job-938
storage-capacity:critical:2026-09-14
```

Ordinary one-off admin messages receive an origin-generated Notification source id.

With **one Canonical success** Activity, `AdminActivityNotificationContext` supplies the factual headline/Change, Details and audit ID. With several, one action-level Notification retains the caller's result and all `metadata.audit_event_ids`. **ActionSummary** keeps caller-authored copy and severity **even for one Audit**, including warning after partial success. **Independent** must not consume or discard another action's request-local Audit presentation. Append-only Activity stays forensic, and the Notifier is not an implicit success detector.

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
Use **Canonical** for ordinary successful edits with one factual Activity headline/Details. Use **ActionSummary** for a batch or partial outcome retaining the user's meaningful result/severity and every successful Audit ID, even if severity is warning. Use **Independent** only for a separate system message that must not consume or discard the ongoing action's Audit context. Do not add a second notifier or request-local queue. Non-admin/background services may need a different recipient and no immediate header event.

**Required proof:** for representative edit/selection/ordering flows
including Pages/Home heading, native Custom Page Contact, General, Journal,
Custom Page, Gallery and Storage, exercise the **real** Livewire action/
form-update path. Assert persistence, Activity and **action-level Notification cardinality**: one Canonical message for a single ordinary Activity; one authored ActionSummary with ordered audit IDs for a partial-success warning or multiple Audits; and Independent messages that leave request-local Activity unchanged. Assert the matching mailbox row and header event for the actor; separate user actions remain separate Notification calls. Repeat the same value and
test invalid input: no success Notification and no duplicate audit.
Close/reopen edits to confirm persisted state. A test merely asserting
a Domain service updated a row does not prove Notification delivery.
Source inspection and unexecuted tests are hypotheses, not runtime proof.

## Header single-line message geometry

**Current source through `dev@232ef1af` (1 December 2026):** The persistent [`admin-header-notification.blade.php`](../../resources/views/filament/partials/admin-header-notification.blade.php) contains one status-icon grid cell, **one** message-content cell and one timer/count/dismiss cell. The message content contains its title (`strong`), an optional colon, and an optional body (`span`) **in the same inline text flow**, rather than a stacked title/body row. [`notifications.css`](../../resources/css/admin/notifications.css) uses `grid-template-columns: auto minmax(0, 1fr) auto`, `align-items: center`, fixed native Header-control height and `white-space: nowrap; overflow: hidden; text-overflow: ellipsis` on that middle cell. Title/body **never create a second header line**. The status icon is a fixed **1rem** grid and SVG, vertically centered on that line; it must not appear above its message baseline. Keep the existing clear leading icon rail and separate trailing control rail; do not make a wider inner box or adjust body font size until the real available width is exhausted.

[`admin-notifications.js`](../../resources/js/admin-notifications.js) sets the title and body with `textContent` (not HTML injection), shows the colon only when the body exists, and sets the content element's native `title` tooltip to the **complete message** even when it is ellipsized. The timer, pending-count chip and X dismiss retain their own right-side positions and queue lifecycle. The source **does not truncate the durable mailbox fields to one line**; this is a Header-only presentation rule.

**Validation boundary:** Inspect actual long canonical Activity headlines, explicit action Notifications, localization expansions and mobile Header with timer/count, and compare icon-to-text alignment and tooltip accessibility in real Filament/Livewire browsers. CSS and JS source alone establish the intended one-line geometry, **not** which long messages were seen by users, an executed Screenshot/browser result or a guarantee of screen-reader tooltip access. Fix accidental multi-line headings in the *single header presentation owner* where possible, without imposing one-line limits on Dashboard messages or replacing the canonical notifier.

## Header shell

The header surface is a persisted SPA-shell element rendered through the panel-level `BODY_END` hook, **after** the page's `.admin-workspace` element in document order. It is deliberately outside Livewire page/topbar components so Livewire `@persist` can keep the same DOM while the one-time `admin-notifications.js` controller keeps queue, timer and remaining-lifetime state across `wire:navigate` visits. This order is required for CSS anchor positioning: Filament's native scroll lock fixes the document body for scrollable pages with an open dialog, and an earlier fixed Notification cannot anchor to a later workspace in that state. Neither the scroll-lock owner nor Notification sizing/animation has an alternate modal-specific path.

Its only ingress is the project-owned `admin-header-notification` event plus the bounded session queue used for real full-document/redirect boundaries.

The runtime owns only presentation state:

- current message;
- bounded FIFO queue;
- absolute `expiresAt`;
- bounded seen ids;
- status;
- remaining visible lifetime.

It does not own persistence. Navigation must not restart the visible lifetime. Queue order must survive normal SPA navigation. The visible Header Notification has one dismiss control after its timer and queued-message count. Dismissing the current message starts the existing leave lifecycle and advances the same bounded FIFO queue. This is presentation-only: it neither marks nor deletes the durable Dashboard mailbox entry. The dismiss button stays on the Header layer above blocking dialog backdrops, without changing Filament's modal open/close or scroll-lock ownership.

The Header enters as a single full-width surface (440 ms), with a short upward-offset fade and a restrained status-colored light sweep behind the text in both themes. It leaves with a 300 ms fade and slight upward movement. Do not mask, compress, blur or separately animate message glyphs. Countdown ticks update only the timer text; message and icon geometry stay stable.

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

## Dashboard Notification grouping: adjacent identity, not a time-window guess

**Current source through `dev@1a95bc30`:** [`DashboardFeed::projectNotification()`](../../app/Domain/Admin/DashboardFeed.php) derives an optional `notification_group_key` per durable row. [`DashboardFeed::groupConsecutiveNotifications()`](../../app/Domain/Admin/DashboardFeed.php) calls `AdminActivityPresentation::adjacentGroups()`: **only neighboring rendered feed items with the same nonempty key** share a collapsed group. An unrelated Contact, Release item or Notification breaks adjacency regardless of how close its timestamp is. No new persisted group, notification merge or inferred all-events-in-one-minute window is created.

- **Ordinary editorial changes:** successful single-object `*.updated`/`*.slug_changed` with real Audit can share `edit:<actor>:<entity-type>:<entity-id>`; a submitted ActionSummary is excluded even when it has just one Audit.
- **Ordering:** a real state-continuous `AdminActivityOrderingProjection` provides its `projection_id` as `ordering:<id>`; similar-looking messages at a similar time are not enough.
- **Repeated feedback without Audit:** identical warning/danger/info messages **with a nonempty body** may group by a hash of the stored **user, severity, type, title, body, entity, publication, action and metadata**; this is a message group, not proof of repeated edits.
- **Other messages:** do not group. [The Dashboard feed row](../../resources/views/filament/pages/partials/dashboard-feed.blade.php) supports Open, Pin, Read/Unread, Delete and Selection over the **individual persisted members**, not a synthetic extra row. Its actions remain subject to user scope, confirmation, retention and real Livewire change detection.

Real checks remain necessary for different actors/targets, interrupted groups, ordering projections, mixed warning/context, page boundaries, preserving authored ActionSummary copy and group-level bulk actions. Source inspection is **not** Dashboard browser acceptance.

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

Ordinary **Canonical** successes reuse factual Activity headline/Change and Details; explicit **ActionSummary** results preserve their own title/body/status and associated last/full Audit ID references. **Independent** system feedback does not consume unrelated pending Activity.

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

- a single-Activity Canonical success produces one factual mailbox/header message; one ActionSummary with one or several Audits produces an authored-result message with all ID metadata (including partial-success warning); Independent feedback preserves pending Activity;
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
