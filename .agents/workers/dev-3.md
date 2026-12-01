# Dev Worker 3 — Notifications and Activity

- **Working branch:** `dev`
- **Lease token:** 54
- **State:** Active — registered and source-oriented; awaiting a specific feature/fix request
- **Activated:** 2026-12-01
- **User assignment:** New Dev worker for Notifications/Activity.
- **Claimed scope:** Admin Notifications mailbox/header and Activity surfaces; shared audit presentation and notification dispatch boundaries. Changes to another feature's mutation owner require coordination with its active Dev worker, particularly Publication with Dev Worker 7.
- **Source orientation:** Inspected on the active `dev` branch after registration (initial registration commit `b66655598fb7829a9161cb026abaf759b0cecbb3`).
  - `app/Domain/Admin/AdminNotifier.php`: canonical `notification()` API, mailbox `firstOrCreate` per user/source, immediate Livewire header event or bounded pending session delivery. Multiple eligible Activity entries are aggregated into one Notification.
  - `app/Domain/Admin/AdminAuditService.php` and `AdminActivityNotificationContext.php`: append-only audit and request-scoped presentation, separately consumed by an explicit Notification call.
  - `app/Models/AdminNotification.php`, `app/Domain/Admin/DashboardFeed.php`, `app/Filament/Pages/Dashboard.php`, `resources/views/filament/pages/partials/dashboard-feed.blade.php`: durable per-user mailbox/read models and editor grouping, filters, selection, read/unread, pin/delete actions.
  - `app/Providers/Filament/AdminPanelProvider.php`, `resources/views/filament/partials/admin-header-notification.blade.php`, `resources/js/admin-notifications.js`: panel BODY_END header hook, persisted shell and event-driven bounded display queue.
  - `app/Filament/Pages/Activity.php`, `app/Filament/Support/AdminActivityFeed.php`, `resources/views/filament/pages/activity.blade.php`: Activity/Commits read-model, filtered paginated Activity view and publication/Undo integrations.
  - Governing contracts: `docs/admin/notifications.md` and `docs/admin/activity-publication.md`; `AGENTS.md`, `.agents/skills/dev/SKILL.md`, `.agents/README.md`, `.agents/roster.md`.
- **Source-observed open boundary:** Stable `source_id` deduplicates persisted mailbox rows but does not itself prevent repeat header presentations because `recordAndSurface()` calls `surfaceNotification()` after `firstOrCreate()`. The notification contract explicitly marks this as a runtime-unverified behavior, not an accepted defect diagnosis.
- **Implementation and verification:** No product code, tests, deploy, migration or Continuous Integration actions executed. Source paths and flow inspected only. Runtime, cardinality under actual Livewire actions, browser interaction and user acceptance remain **unverified**.
- **Next:** Receive a bounded Notifications/Activity feature/fix requirement, inspect its exact current owner and direct consumers again at fresh `dev` HEAD, coordinate overlapping mutation/publication work, implement a complete scoped change and hand tests to Testing.
