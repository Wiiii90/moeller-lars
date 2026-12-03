# Exhibition Map: Edit autosave, geocoding and failure boundaries

**Source review:** `dev@ddb3f6911e9a5edd882bba2d0e44c2d95b5aa283` (1 December 2026), read-only, of [JournalEntryEditorSchema](../../app/Filament/Support/JournalEntryEditorSchema.php), [JournalWorkspace](../../app/Filament/Pages/JournalWorkspace.php), [ExhibitionMapAddress](../../app/Domain/Content/ExhibitionMapAddress.php) and [ExhibitionEditorialService](../../app/Domain/Content/ExhibitionEditorialService.php). The existing [Feature test](../../tests/Feature/Admin/Journal/ExhibitionMapAutosaveTest.php) is a test-source reference, not a passed result. The [earlier source trace](https://github.com/Wiiii90/moeller-lars/blob/298c2c43a7b9dbaff46ad8edf9804e635767b8ba/docs/architecture/exhibition-map.md) remains recoverable in Git.

[Exhibition editorial](../content/exhibitions.md) owns the domain rules and public presentation; [Admin dialogs](../admin/dialogs.md) owns shared Edit behavior. Geocoding and media do not introduce separate Journal persistence systems.

## Responsibility boundaries

| Responsibility | Existing owner |
| --- | --- |
| Toggle and map preview in the same form | `JournalEntryEditorSchema::mapFields()` |
| Structured address prerequisites | `ExhibitionMapAddress::isSufficient()`: Country and either City or Postal code |
| Shared change and Edit lifecycle | `AdminControl` / `AdminDialog::edit()` |
| Transaction, row lock, directory projection, location signature, geocoding and Audit | `ExhibitionEditorialService::update()` |
| External geocoding request and result | [ExhibitionGeocodingService::locate()](../../app/Domain/Content/ExhibitionGeocodingService.php) |
| Reconcile rejected map switch and refresh saved projection | `JournalWorkspace::editExhibitionAction()` |
| Explicit mutation feedback | `JournalWorkspace` through AdminNotifier |

The UI disables turning an off map on when the address is insufficient; an already enabled switch may be turned off even if the form's address has become incomplete. The shared Map panel toggle uses the existing Edit persistence path, not an extra eager `live()` mutation. The preview reads the saved Exhibition through the current presentation owner rather than treating client coordinates as authority.

The Domain checks the unchanged owner identity under the row lock, projects directory defaults, normalizes the structured street/postal code/city/country and compares the location signature. A changed location clears old coordinates and timestamp. Geocoding is called **only when the resulting map is enabled and either the location changed or saved coordinates are absent**. Re-enabling a map with still-valid saved coordinates does not automatically call the provider again. The geocoding branch checks address sufficiency; it uses the structured address, not Venue or Organizer as substitute addresses. Provider unavailable and no location found are distinct validation outcomes. If the Exhibition is already published, the full public-readiness guard also runs before the transaction succeeds.

## Edit sequence and failures

```mermaid
sequenceDiagram
    actor Artist
    participant Edit as Mounted Exhibition editor
    participant Domain as ExhibitionEditorialService
    participant Geo as ExhibitionGeocodingService
    participant DB as Working PostgreSQL
    participant Notify as AdminNotifier
    Artist->>Edit: Change map or address
    Edit->>Domain: Shared Edit save with normalized payload
    Domain->>DB: BEGIN; lock Exhibition row
    Domain->>Domain: Validate owner; project directory fields
    Domain->>Domain: Compare normalized location signature
    opt Location changed
        Domain->>Domain: Clear old coordinates and geocoding timestamp
    end
    opt Map enabled and location changed or coordinates missing
        Domain->>Domain: Require sufficient address
        Domain->>Geo: Locate structured address
        Geo-->>Domain: Coordinates, no match or service failure
    end
    alt Validation or geocoding rejection
        Domain->>DB: Roll back
        Domain-->>Edit: ValidationException
        Edit->>Edit: Reload saved map_enabled only; retain unrelated fields
        Edit->>Notify: Request Exhibition unchanged warning
    else Valid mutation
        Domain->>Domain: Reconcile media and published readiness
        alt Row or media changed
            Domain->>DB: Persist and record exhibition.updated
        else No actual change
            Note over Domain,DB: No new Audit
        end
        Domain->>DB: COMMIT
        Domain-->>Edit: Fresh saved Exhibition
        Edit->>Edit: Refresh directory projection and Exhibition list
        opt Mutation snapshot changed
            Edit->>Edit: Refresh Preview and force render
            Edit->>Notify: Request Exhibition saved success
        end
    end
```

The sequence is a source trace; validation may also fail in owner, media or published-readiness checks before successful completion. The current catch branch specifically reconciles the saved `map_enabled` field, emits validation feedback and rethrows mounted validation. It does not write arbitrary client latitude/longitude into the model, nor overwrite unrelated focused input. After success, preview and persisted projection reflect the normalized saved state.

## Independent state and visibility boundaries

- `map_enabled` is independent of `gallery_enabled`. Coordinates and `geocoded_at` are Domain-owned. An address change while the map is off invalidates coordinates without contacting the provider.
- Insufficient address, no provider match or temporary provider failure must not publish invented coordinates or an invalid new map. The transaction must leave previously saved state intact on rejection.
- Publication and map readiness remain independent. Working map enablement, Admin Preview or a rendered placeholder do not establish publicly committed coordinates. Public readiness rejects an enabled map without coordinates.
- Independent Organizer, Venue and address-display switches do not conceal coordinates on an enabled map. Disable the map separately when the location must remain hidden; see [Exhibition editorial](../content/exhibitions.md).

## Verification

The [Exhibition Map autosave test](../../tests/Feature/Admin/Journal/ExhibitionMapAutosaveTest.php) is the existing focused Feature test location. Verify the actual current cases and supplement missing coverage through Testing: enable/disable without closing, changed address with a single provider lookup, re-enable with cached valid coordinates, missing Country, insufficient address, provider unavailable versus no match, rejected switch reconciliation, preserved unrelated inputs, no-op/Audit/Notification and concurrent edit behavior. The older separate Architecture test suite is retired; use the [one curated test strategy](../operations/testing.md). No test, external geocoder or browser was executed by Docs.
