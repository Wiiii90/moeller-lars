# Editorial mutation paths: Home navigation visibility and Custom Page media selection

**Source review:** `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283` (1 December 2026), read-only. This is a focused architectural trace, not another UI specification. [Admin dialogs](../admin/dialogs.md), [Notifications](../admin/notifications.md), [Public Site](../public/site.md) and [Structured Components](structured-components.md) own the normative behavior. The [former source trace](https://github.com/Wiiii90/moeller-lars/blob/ac173f7c379a7357e23021aaa2a7914e426e9cfb/docs/architecture/editorial-mutation-paths.md) described retired Home settings and an older index-only component guard; it is not today's implementation. No feature or browser tests were executed.

## Responsibility boundaries

The shared Edit form invokes the real domain mutation; the service validates and persists within its transaction, records an Audit only for an actual change and returns its outcome. The caller owns its refreshed workspace and explicit Notification when appropriate. An Audit does not automatically deliver a Notification; the current [Notification transport](admin-notification-transport.md) distinguishes those boundaries. A true mutation need not request a Notification (notably the Home visibility field below).

## Home: Show in public navigation

**Write path:** [ManagesSitePageEditDialog::editPageAction()](../../app/Filament/Pages/Concerns/ManagesSitePageEditDialog.php) mounts the same native Page dialog for Home and other Pages. The Home-only live control invokes [SiteSectionEditorialService::updateHomeNavigationVisibility()](../../app/Domain/Content/SiteSectionEditorialService.php). The service locks the fresh SiteSection in a transaction, requires `isHome()`, changes only `show_in_navigation`, returns false on a no-op and saves with `site_section.updated` Audit on change. The callback records the updated field in the dialog baseline and refreshes the Sections projection with `navigationChanged: true`. It does **not** explicitly call the Notifier, unlike the retired Home dialog. The general Page edit action independently sends an authored `Page updated` success only for its own actual change. Do not infer a live-toggle success Notification from the Audit alone.

The independently stored `public_site_gate` control is visible for native Home Custom Page, uses `updateHomePublicSiteGate()`, refreshes the Pages projection and Preview, and is not the former Skip Home redirect. The Domain rejects enabling the gate outside native Custom Page Home. The fixed Home root remains protected and published; the public gate is a distinct routing/access policy.

**Read path:** [PublicNavigationService::items()](../../app/Domain/Content/PublicNavigationService.php) always filters published Sections in its current implementation, including its Working Preview query. It excludes embedded Page IDs derived from canonical component documents even when the owner is hidden, then excludes Home if `show_in_navigation` is false. Sort is by position and ID; a published ordinary child whose parent is absent becomes a root item in the read projection, without changing its stored parent. Preview generates preview URLs through its context. The public gate does not rewrite the navigation query or the Home slug. The [Public Site](../public/site.md) contract owns the actual route access rules.

| State | Home menu entry | Root route |
| --- | --- | --- |
| Home `show_in_navigation=false` | Excluded | Fixed `/` remains available |
| Home `show_in_navigation=true` | Included in published navigation | Fixed `/` remains available |
| Custom Page Home with `public_site_gate=true` | Still governed by the independent visibility switch | Home remains the target of gated content requests |
| Ordinary published Page | Governed by native navigation and embedded ownership rules | Independent of Home menu visibility |

The historical [Home routing test](https://github.com/Wiiii90/moeller-lars/blob/f69e0e7e3d857e717e9ed86102b0ee830ed9ebb0/tests/Feature/Public/Home/HomeRoutingSettingsTest.php) documented retired Skip Home behavior. Current acceptance must instead verify the native Home visibility and gate independently, a no-op without another Audit, wrong-Page rejection, immediate projection refresh, a later unchanged save and Working/Committed isolation.

## Custom Page: media selection in the mounted Edit dialog

[CustomPageWorkspaceComponentActions::editComponentAction()](../../app/Filament/Pages/Concerns/CustomPageWorkspaceComponentActions.php) retains the original component in `editingComponentOriginal` when mounting the editor. Its media-selection callback accepts Image and Video component types and a positive integer asset ID, reads the current block, and changes only `media_asset_id`. The [Custom Page forms](../../app/Filament/Pages/Concerns/CustomPageWorkspaceForms.php) use the existing selection callback for Edit; Create still uses the explicit Add action. Other fields and the full form use the shared Edit path rather than a second domain mutation.

[CustomPageEditorialService::updateBlock()](../../app/Domain/Content/CustomPageEditorialService.php) locks the current settings row, resolves the index or stable component ID, verifies expected type and the supplied expected-block fingerprint, retains the stored stable ID and persists only valid normalized changes. The model owns media type, reference, scale and readiness validation. The mounted media callback passes its captured original block, so a same-type replacement at the old index is no longer accepted merely on index/type equality: the original fingerprint also has to match. A stale component causes validation failure, not a silently redirected write. The full form passes the same expected block and the normalized placement.

The callback refreshes its original snapshot after a successful/no-op domain return. Only a genuine change clears selection, refreshes the projection, forces rendering and requests `Component saved`. The shared Notifier can replace an authored success headline with canonical single-Audit copy. The full Edit action reloads the workspace and follows the same actual-change guard. A no-op is not a second successful mutation.

```mermaid
sequenceDiagram
    actor Admin
    participant Form as Mounted component editor
    participant Workspace as CustomPageWorkspace
    participant Service as CustomPageEditorialService
    participant Model as CustomPageSetting
    participant Notify as AdminNotifier
    Admin->>Form: Select replacement Image or Video
    Form->>Workspace: Media selection callback
    Workspace->>Workspace: Validate positive ID and allowed component type
    Workspace->>Service: updateBlock(index, type, new block, original)
    Service->>Model: Begin transaction; lock current settings row
    Service->>Service: Check expected target and original block fingerprint
    alt Stale target or invalid payload
        Service-->>Workspace: ValidationException; no successful mutation
        Workspace-->>Form: Report unchanged; retain validation errors
    else Valid target
        Service->>Model: Preserve stable ID; normalize and validate
        alt No semantic change
            Service-->>Workspace: false
            Workspace->>Workspace: Refresh editor baseline
        else Changed
            Service->>Model: Persist and record Audit
            Service-->>Workspace: true
            Workspace->>Workspace: Refresh baseline and projection; force render
            Workspace->>Notify: Request one success Notification
        end
    end
```

**Concurrency boundary:** the row lock and captured expected block protect the current Edit path from the previous same-type reorder problem, but not every possible action using an optional expected block automatically receives that protection. Do not treat the optional guard as a universal row-revision protocol or claim a verified two-session regression result. [Structured Components](structured-components.md) owns stable identity, placement and component-operation boundaries. The [historical Custom Page test](https://github.com/Wiiii90/moeller-lars/blob/f69e0e7e3d857e717e9ed86102b0ee830ed9ebb0/tests/Feature/Admin/SitePages/CustomPageWorkspaceTest.php) records the earlier intended selection/no-op behavior, not a current executed test.

## Outcome and verification boundaries

| Operation | Domain persistence and Audit | Immediate UI feedback |
| --- | --- | --- |
| Changed Home menu toggle | Home row and one update Audit | Refresh navigation; no explicit Notification in that field callback |
| Same Home menu value | No new save or Audit | Refresh projection, no success call |
| Home-only toggle on another Page | Validation rejection | No successful mutation |
| Valid changed media selection | Replace selected asset while retaining other block state; one update Audit | Refresh mounted editor baseline/projection; request one success |
| Same media selection | No new save or Audit | Refresh baseline; no success call |
| Stale or invalid target | Validation failure | Unchanged warning/field errors; no success call |

Check current test definitions, no-op/rejected actions, stable identity under reorder, selected media type/readiness, notification cardinality and actual browser re-entry. This review only traces PHP; it establishes neither rendered behavior nor executed concurrency acceptance.
