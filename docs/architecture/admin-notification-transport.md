# Admin Notification transport and Dashboard grouping

**Source-only review:** current `dev@1a95bc30a39376e93227f80232910634afce7de0` (1 December 2026), including [`AdminAuditService`](../../app/Domain/Admin/AdminAuditService.php), [`AdminActivityNotificationContext`](../../app/Domain/Admin/AdminActivityNotificationContext.php), [`AdminNotificationActivity`](../../app/Domain/Admin/AdminNotificationActivity.php), [`AdminNotifier`](../../app/Domain/Admin/AdminNotifier.php), [`AdminNotification`](../../app/Models/AdminNotification.php), [`DashboardFeed`](../../app/Domain/Admin/DashboardFeed.php), [`AdminActivityPresentation`](../../app/Domain/Admin/AdminActivityPresentation.php), and the [Header controller](../../resources/js/admin-notifications.js). This is a **trace of owners and source-level limitations**, not executed database/Livewire/browser acceptance. [Admin Notification contract](../admin/notifications.md) is the normative product owner; [Activity and Publication](../admin/activity-publication.md) owns the forensic history and transaction lifecycle.

## One logical message, several independent projections

| Boundary | Authoritative source | What it does, and does not do |
| --- | --- | --- |
| Editorial action | Existing Filament/Livewire Action or field callback | Tests actual domain change and **explicitly** calls `AdminNotifier::notification()`; Domain save/Audit by themselves create no mailbox entry |
| Audit and presentation | `AdminAuditService::record()`, `AdminActivityPresentation`, request-local `AdminActivityNotificationContext` | Writes append-only factual Audit and captures Change/Details/headline by ID; duplicate ID is replaced, and `consumeRecorded()` rechecks that a valid Audit row still exists |
| Activity selection | `AdminNotificationActivity` parameter on the **single** `notification()` API | Defaults to Canonical, or explicitly chooses ActionSummary/Independent; no second notifier or hidden status-to-Activity heuristic |
| Durable user mailbox | `AdminNotification::firstOrCreate()` | One row per `(user_id,source_id)`, recipient-owned context and read state, with created-hook retention; it is **not** an email sender |
| Immediate response | `AdminNotifier::surfaceNotification()` | Only for a browser whose current admin matches recipient; Livewire component event or a bounded pending session payload |
| Persistent Header | Panel-level `BODY_END` hook, [Header partial](../../resources/views/filament/partials/admin-header-notification.blade.php), [JS](../../resources/js/admin-notifications.js) | `@persist` retains current display and FIFO across SPA visits; **8 queued** messages, **48 seen payload IDs**, absolute expiry and explicit X dismiss; no mailbox writes or read/delete |
| Dashboard | `DashboardFeed`, `DashboardFeedPins`, `DashboardNotificationRetention` | User-scoped inbox queries/read/unread/pin/delete/retention; adjacent visual grouping is derived rather than stored |
| Release feed | `DashboardFeedReleaseState`, `config/dashboard-feed.php` and versioned Markdown | Separate source-controlled Announcements/Changelogs and per-user read/pin receipts; no `AdminNotification` or `AuditEvent` per static entry |

**Activity is not the Notifier's implicit source of success.** An Action that returns unchanged, rejects validation, or rolls back must not request a successful Notification at all. The Notifier does not inspect a generic Domain result. A failure/warning can be a factual outcome, but its context policy must be chosen by the authoring Action.

## Exact Activity-context selection

[`AdminNotifier::notification()`](../../app/Domain/Admin/AdminNotifier.php) accepts `activity: AdminNotificationActivity`, default `Canonical`:

| Policy | On success | On warning/danger/info | Copy and Audit linkage |
| --- | --- | --- | --- |
| **Canonical** | Consume recorded request-local Activity | **Discard** pending Activity presentations | With one Audit: use its factual short headline and details, or the supplied body when details are empty; source `activity:<id>`. With several: keep authored action result and full ordered Audit IDs |
| **ActionSummary** | Consume recorded Activity | **Consume** recorded Activity | Keep authored title, body and severity **even with one Audit**; last Audit link plus `metadata.audit_event_ids` |
| **Independent** | Neither consume nor discard | Neither consume nor discard | Use explicit unrelated message/source; preserve pending Audit context for its original action's later Notification |

`AdminActivityNotificationContext::push()` replaces a matching Audit ID in its request-local array. `consumeRecorded()` filters IDs by existing rows and nonempty Change text, then clears the request-local attribute; it no longer has the historic **nine-presentation cap** in this reviewed code. Canonical and ActionSummary with multiple/summary Audit IDs each produce **one** `recordAndSurface()` invocation. An explicit stable source ID takes precedence for an ActionSummary; absent one, the last Activity ID supplies `activity:<last-id>`.

These policies are not a second transaction manager: an action which committed part of a selected batch may correctly report `status=warning`, `activity=ActionSummary` and the IDs of actual successful changes; the failed items do not fabricate successful Audits. An unrelated asynchronous processing failure may instead use `Independent`. The source currently contains explicit callers in [Storage](../../app/Filament/Resources/MediaAssets/Pages/ListMediaAssets.php), [Journal batch actions](../../app/Filament/Pages/JournalWorkspace.php), and [Gallery batch deletion](../../app/Filament/Pages/Concerns/GalleryWorkspaceBatchActions.php).

```mermaid
sequenceDiagram
    actor Artist
    participant UI as Filament Action
    participant Domain as Domain Service
    participant Audit as Audit + Request Context
    participant Notifier as AdminNotifier
    participant DB as AdminNotification
    participant Shell as Livewire or Session
    participant Header as Persistent Header

    Artist->>UI: Submit edit or selected action
    UI->>Domain: Validate and mutate
    alt Actual change
        Domain->>Audit: Append Audit and capture factual presentation
        UI->>Notifier: notification(activity=Canonical or ActionSummary)
        Notifier->>Audit: consumeRecorded and verify IDs
        Audit-->>Notifier: Recorded Change/details and Audit IDs
        Notifier->>DB: firstOrCreate(recipient, source)
        Notifier->>Shell: dispatch or store pending for actor
        Shell->>Header: One title/body payload
    else No change or failed validation
        UI-->>Artist: No false success Notification
    else Unrelated diagnostic feedback
        UI->>Notifier: notification(activity=Independent)
        Note over Notifier,Audit: Leave original Action's context intact
        Notifier->>DB: firstOrCreate(recipient, source)
        Notifier->>Shell: Actor-only delivery
    end
```

The diagram is conceptual. The actual calls can span **several distinct Domain SQL transactions** even when one user action sends one ActionSummary; grouping their Audit IDs does **not** create an atomic multi-item mutation.

## Dashboard read-time grouping is not Notification aggregation

[`DashboardFeed::projectNotification()`](../../app/Domain/Admin/DashboardFeed.php) derives an optional `notification_group_key`, then `groupConsecutiveNotifications()` uses `AdminActivityPresentation::adjacentGroups()`. It groups **only adjacent rendered items** with the same nonempty identity. An unrelated item interrupts the sequence regardless of time; no durable Notification rows are merged.

- Ordinary successful editorial `*.updated`/`*.slug_changed` with one linked Audit may group by **actor, entity type and entity ID**. An ActionSummary, including one-Audit partial warning, is not ordinary edit-group membership.
- Ordering messages may reuse their real `AdminActivityOrderingProjection` membership through `ordering:<projection-id>`. Similar wording or timestamp alone does not group different order changes.
- Repeated non-Audit **warning/danger/info** messages with a nonempty body may group only when their untranslated stored identity/context (user, severity, type, raw title/body, entity, publication, action and metadata) hashes identically. This is grouping of **messages**, not inferred changes.
- Each grouped member retains its own Notification ID, audit references and read/pin/delete state. [The Dashboard feed row](../../resources/views/filament/pages/partials/dashboard-feed.blade.php) has Open/Pin/Read/Unread/Delete and Selection actions targeting the actual grouped IDs.

A group is not a permanent Audit state or automatic time-bucket compaction. Test interrupts, actor changes, ordering projection boundaries, pagination and group-level Livewire actions independently before claiming a complete inbox acceptance.

## Source-controlled Announcements and Changelog are not mailbox messages

[`config/dashboard-feed.php`](../../config/dashboard-feed.php) and the existing [`DashboardFeed::staticItems()`](../../app/Domain/Admin/DashboardFeed.php) load stable `static:` IDs and Markdown bodies from `resources/release-notes`. Versioned `versions/vX.Y.Z.md` and `announcements/[a-z0-9-]+.md` content can appear in the same paginated Dashboard as Contact and Notification rows without becoming either database table. [`DashboardFeedReleaseState`](../../app/Domain/Admin/DashboardFeedReleaseState.php) separately records **per-admin read state and automatic pin claims**, not Notification delivery, while [`DashboardFeedPins`](../../app/Domain/Admin/DashboardFeedPins.php) owns actual user pin order and explicit unpin.

[Dashboard feed dialog](../../resources/views/filament/pages/partials/dashboard-feed-dialog.blade.php) renders the permitted static Markdown through the shared [`SafeRichTextRenderer`](../../app/Domain/Content/SafeRichTextRenderer.php) with embedded media disallowed. Contact/Notification bodies remain escaped plain text. A stored milestone date is **not automatically a Git tag, deployed version or approved public release**; [Release contract](../operations/release.md#release-notes-and-dashboard-announcements) owns the editorial communication gate.

Actual reading of missing/oversized release files, arbitrary external Markdown links, Feed pinned/unpinned navigation, Announcement→Changelog dialog replacement and focus requires independent runtime tests, not an assumption from these source paths.

## Retention, idempotency and negative delivery boundaries

- **Mailbox-only idempotency:** [`AdminNotification::firstOrCreate()`](../../app/Models/AdminNotification.php) deduplicates a stable recipient/source row. The subsequent `surfaceNotification()` still receives a **new UUID for each call**, even when the row existed. The Header's 48-entry Seen cache deduplicates the same UUID, **not** the repeated source ID; a retry may display the same logical message twice. This is source behavior, **not** an accepted exactly-once UI contract.
- **Recipient isolation:** an explicit other admin receives a mailbox record but no immediate event in the current actor's browser. Pre-auth messages may enter the current session/pending transport without inventing a mailbox owner. Without Livewire recipient match or session, no Header projection is guaranteed.
- **Retention at pin limit:** [`DashboardNotificationRetention::pruneFor()`](../../app/Domain/Admin/DashboardNotificationRetention.php) reserves pinned Notification IDs before computing `keepUnpinned=max(0,limit-pinnedCount)`. If pinned count already fills the configured limit, a newly saved unpinned row **can be immediately pruned** by its Created hook. The current request can still surface a payload whose `notification_id` no longer has a mailbox row. This is a source-derived edge case, not a confirmed observed failure.
- **Header rendering and disposal:** [`admin-header-notification.blade.php`](../../resources/views/filament/partials/admin-header-notification.blade.php) has one line of Title, optional colon and Body aligned to a fixed status icon, with ellipsis and full-text native tooltip. JS uses `textContent`, not HTML insertion. X dismiss only advances the bounded display FIFO; it neither marks the mailbox read nor deletes the row. `@persist` and pending-session transport have separate ownership. Use no periodic polling/interval as an alternative delivery store.
- **No SMTP connection to this API:** Contact form mailing and ContactMessage feed entries use their own pipeline. The presence of `AdminNotifier` in application code is not an implicit sender of email.

## Evidence still missing

On an explicitly authorized **isolated** database and real Filament/Livewire UI, verify: one Canonical success with one Audit, multiple Audits with an ActionSummary, a one-Audit warning partial success, Independent feedback followed by its original action outcome, no-op/validation/rollback, repeated stable `source_id` with header delivery, another admin, absent session, full pinned retention quota, release feed Markdown rendering and pin lifecycle, adjacent Dashboard grouping across boundary cases, grouped member commands, navigation-preserved header FIFO, and message/tooltip alignment on mobile.

The previous authored [Notification Feature test](../../tests/Feature/Admin/Notifications/AdminNotificationTest.php) and other test source are **not executions** here. No CI, DB mutation, mail delivery, browser interaction or deployment was performed for this Docs review.
