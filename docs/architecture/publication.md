# Publication: Working, LIVE und öffentlicher Lesezugriff

**Quellbelege:** `PublicationSnapshot.php`, `PublicationService.php`, `PublicationVersionService.php`, `PublicationReadContext.php`, `CommittedRead.php`, `PublicationPostgresGrammar.php`, `UseCommittedPublicState.php`, `bootstrap/app.php` (historische Inventarbelege siehe [Inventar](inventory.md)). **Neuabgleich von Commit, Revert und Admin-Status auf `dev@869f5340` (30.11.2026), nur Quellcode, keine Datenbank-/Browserausführung.** Der normative Produktvertrag steht in [Admin Activity und Publication](../admin/activity-publication.md).

## Physische und logische Zustände

- **Working:** `public.<tracked_table>` — editorielle Änderungen.
- **LIVE:** `committed.<tracked_table>` — nur ausdrücklich committed Änderungen.
- **Commit-History:** `publication_checkpoints`, logische Version-Row-Schnittstelle, Manifeste und Shared Payloads.
- **Activity/Audit:** `audit_events` plus Zuordnung `publication_checkpoint_events`; keine zweite Content-Quelle.
- **Recovery:** Undo-Receipts und restorable Versionen mit eigenen Aufbewahrungsbedingungen.

Die Konstante `PublicationSnapshot::TABLES` enthält aktuell **16** getrackte fachliche Tabellen. Gleiche Tabellennamen in Working und LIVE bedeuten **nicht**, dass ein öffentlicher Request einfach die PostgreSQL-`search_path`-Variable umschaltet.

## Öffentlicher GET-/HEAD-Ablauf

```mermaid
sequenceDiagram
    participant Browser
    participant Middleware as UseCommittedPublicState
    participant Scope as CommittedRead
    participant Context as PublicationReadContext
    participant Grammar as PublicationPostgresGrammar
    participant DB as PostgreSQL

    Browser->>Middleware: GET/HEAD public URL
    alt admin, preview, livewire oder up
        Middleware-->>Browser: Normaler Requestpfad
    else öffentlicher Lesezugriff
        Middleware->>Scope: run(callback)
        Scope->>Context: runCommitted(callback)
        Scope->>DB: transaction; REPEATABLE READ bei Level 1
        Note over Context,Grammar: Scoped committedDepth > 0
        Middleware->>Grammar: Eloquent-Query erzeugen
        Grammar->>Grammar: Trackbare unqualifizierte Tabelle?
        alt Ja
            Grammar->>DB: SELECT FROM committed.<table>
        else Nein
            Grammar->>DB: Unveränderte Tabellenreferenz
        end
        DB-->>Browser: Read-only HTML/Response
        Scope->>Context: committedDepth im finally zurücksetzen
    end
```

**Genauigkeit:** Das Diagramm vereinfacht die tatsächliche Aufrufverschachtelung und stellt die Grammatik als eigenständige Phase dar; sie wird bei Query-Compilation über die PostgreSQL-Connection verwendet. Die Read-Kontext-Depth läuft über ein `try/finally` wieder zurück. `wrapTable` qualifiziert nur unqualifizierte Namen aus `PublicationSnapshot::TABLES` und respektiert explizite Schemanamen und Aliasnamen. `CommittedRead` setzt bei der ersten Transaktionsebene `REPEATABLE READ`. Das ist eine wesentliche Architekturgrenze gegenüber einer pauschalen `search_path`-Erklärung.

## Explicit Commit

```mermaid
sequenceDiagram
    participant Admin
    participant Service as PublicationService
    participant DB as PostgreSQL
    participant Versions as PublicationVersionService
    participant Cleanup as PublicationMediaCleanupService

    Admin->>Service: commit(actor, message)
    Service->>DB: BEGIN
    Service->>DB: pg_advisory_xact_lock
    Service->>DB: assert schema parity; lock Working tables
    Service->>DB: Working-vs-LIVE row diff
    alt Keine fachlichen Änderungen
        Service->>Versions: clearWorkingContext()
        DB-->>Service: COMMIT (kein neuer Checkpoint)
        Service-->>Admin: null
    else Fachliche Änderungen vorhanden
        Service->>DB: uncommitted Audit-IDs und Parent bestimmen
        Service->>DB: geänderte/nicht identische committed-Zeilen gezielt DELETE (FK-Rückwärtsreihenfolge)
        Service->>DB: fehlende Working-Zeilen INSERT (FK-Vorwärtsreihenfolge)
        Service->>DB: neuen publication_checkpoint anlegen
        Service->>Versions: capture(checkpoint, parent, operation, source)
        Versions->>DB: Snapshot und History manifestieren
        Service->>DB: Audit-Events an Checkpoint binden
        Service->>DB: betroffene Undo-Receipts löschen
        Service->>Versions: clearWorkingContext()
        DB-->>Service: COMMIT
        Service->>Cleanup: drain()
        Service-->>Admin: PublicationCheckpoint
    end
```

**Sicherheitsgrenzen und Negativpfade:**

1. Commit/Restore/Reset/Revert besitzen eine **gemeinsame** transaktionale Advisory-Lock-Grenze für ihre geschützten Operationsteile; Commit sperrt zusätzlich die Working-Tabellen in `SHARE MODE` und liest den Pending-Diff **unter** Lock erneut. Das beweist keine vollständige Serialisierung vorangegangener UI-/Preflight-Reads. **Revert liest aktuell LIVE und Parent unter diesem Lock und validiert die vom UI bestätigte LIVE-Checkpoint-ID**, bevor es Working ersetzt. Der ältere [Revert-Race-Beleg](publication-working-operations.md#statische-race-sequenz-revert-ziel-vor-dem-lock) beschreibt ausdrücklich den bereits ersetzten Quellstand und ist kein aktueller offener Implementierungsfehler. Schema-Paritätsfehler verhindern weiterhin die jeweilige geschützte Operation.
2. Kein fachlicher Diff bedeutet **keinen neuen Commit**. Ein bloßer `updated_at`-Unterschied ist nicht publikationsrelevant.
3. Der Commit schließt noch nicht zugeordnete Audit-Ereignisse zur aktuellen Generation; einzelne Undo-Receipts für diese Events werden entfernt.
4. **Restore** lädt einen kompatiblen historischen Zustand in **Working**, nicht unmittelbar nach LIVE. **Revert** ist auf den Parent des aktuellen LIVE-Commits beschränkt und wird ebenfalls zunächst nur staged.
5. History-Metadaten können vorhanden sein, obwohl kein kompatibler Restore-Payload mehr verfügbar ist (`snapshot_available`, `schema_hash`).
6. `PublicationMediaCleanupService::drain` läuft nach erfolgreichem Commit; Medienreferenzen aus einem geschützten historischen Snapshot dürfen nicht durch vorzeitiges Löschen physischer Originale entwertet werden.

## Admin-Commit: Navigation, Livewire und Notification

Der App-Commit läuft über den bestehenden Filament-Panel-Eintrag, den [Panel-Render-Hook](../../resources/views/filament/partials/publication-state-control-hook.blade.php), [`PublicationStateControl`](../../app/Livewire/Admin/PublicationStateControl.php), [`PublicationService`](../../app/Domain/Publication/PublicationService.php), [`AttachPublicationState`](../../app/Http/Middleware/AttachPublicationState.php) und den einmalig registrierten [Livewire-Antwortinterceptor](../../resources/views/livewire/admin/publication-state-control.blade.php). Die hier beschriebene Statusführung wurde bei `dev@869f5340` quellengeprüft.

```mermaid
sequenceDiagram
    participant Nav as Commit-Navigation
    participant LW as Livewire PublicationStateControl
    participant Pub as PublicationService
    participant Buffer as AdminMutationSnapshotBuffer
    participant DB as PostgreSQL
    participant Middleware as AttachPublicationState
    participant UI as Livewire-Clients (Sidebar, Activity)

    Nav->>LW: publication-commit
    LW->>Pub: commit(actor)
    Pub->>Buffer: markPublicationStateMayHaveChanged()
    Pub->>DB: advisory lock, Schema-Guard, Working-vs-LIVE, Checkpoint
    alt fachlicher Diff erzeugt Checkpoint
        Pub-->>LW: Checkpoint
        LW-->>Nav: AdminNotifier: Website committed
    else kein fachlicher Diff
        Pub-->>LW: null (kein Success-Commit)
    else erwarteter Fehler
        Pub--xLW: Exception
        LW-->>Nav: Publication failed (danger), ohne falschen Erfolg
    end
    Middleware->>Buffer: publicationStateMayHaveChanged?
    opt Livewire-Request mit geänderter möglicher Publication State
        Middleware->>Pub: hasPendingChanges()
        Middleware-->>UI: Response-Header X-Publication-Pending = 0/1
        UI->>UI: Livewire.dispatch(publication-state-changed)
    end
```

Der Ablauf hat folgende verbindliche Grenzen:

1. **Einstieg und Mutationsquelle:** Die Commit-Navigation löst das bestehende `publication-commit`-Window-Event aus; der einmalig gemountete Hook führt `PublicationStateControl::commitPublication()` aus. **Der Commit-Service** markiert vor dem Datenbankvorgang die requestgebundene Publication-State-Synchronisierung im `AdminMutationSnapshotBuffer`, da die SQL-Kopieroperationen keine normalen Eloquent-Modellevents erzeugen. Das gilt auch für No-op bzw. abgelehnte Commit-Versuche.
2. **Kein zweiter Statuskanal:** Die Livewire-Komponente dispatcht **kein eigenes** `publication-state-changed` und rechnet den Pending-Status nicht nach erfolgreichem Commit ein zweites Mal aus. Nur `AttachPublicationState` setzt für markierte Livewire-Responses den Header `X-Publication-Pending` auf `1` oder `0` nach einer aktuellen `hasPendingChanges()`-Abfrage. Der gemeinsame Interceptor liest den Header und verwendet `Livewire.dispatch('publication-state-changed', { pending })`, damit Navigation, Activity und andere bestehende Livewire-Empfänger synchron reagieren, **ohne Seitenreload**.
3. **No-op, Fehler und Notification:** Ein Commit ohne fachlichen Diff erzeugt keinen neuen Checkpoint und keine Erfolgsmeldung. Bei Fehlern gibt das Control eine **Danger-Notification** mit sicherem Beschreibungstext aus und kehrt zurück; die Notification darf keine internen SQL-Details offenlegen. Ein erfolgreich persistierter Checkpoint darf nicht nachträglich als gescheitert gelten, nur weil die Notification oder das Post-Commit-Cleanup versagt. Die Success-Notification wird ausschließlich für einen echten Checkpoint versucht.
4. **Status-Lesefehler:** Falls die Header-seitige Pending-Abfrage ausfällt, wird das gemeldet, **kein erfundener Pending-Wert gesetzt** und die bereits abgeschlossene Mutation nicht rückwirkend als HTTP-Fehler deklariert. Der Header kann in diesem Fall fehlen; die UI darf fehlende Werte nicht als `0` interpretieren.
5. **Akzeptanzgrenze:** Für das tatsächliche Verhalten sind getrennte Browser-/Livewire-Requests für Editor-Änderung und Commit zu prüfen, einschließlich synchronem Sidebar- und Activity-Wechsel, deaktiviertem Commit-Button ohne Reload, No-op, anschließendem neuen Edit und Fehlerversuchen. Ein geteilter Mutation-Buffer in einem einzigen Testrequest oder Quellinspektion allein beweist diese UI-Kette nicht.

### Quelle, Qualität und offene End-to-End-Checks

Die aktuelle Statuskette wurde **quellseitig** bis zum Response-Interceptor geprüft, nicht in dieser Docs-Sitzung im Browser oder mit parallelen PostgreSQL-Transaktionen ausgeführt. Der PHP-Commit ist im [Explicit-Commit](#explicit-commit)-Abschnitt modelliert. Zu testen bleiben unter anderem Doppel-Klicks während laufender Requests, konkurrierende Änderungen des Working-Diffs, korrektes Activity-/Sidebar-Feedback ohne Refresh, fehlende Pending-Header und späteres SPA-Verhalten. Keine neue Polling-, Timer- oder zweite Statusquelle einführen.


### Noch ausdrücklich nicht untersucht

- vollständiges SQL-Schema der History-/Undo-Tabellen und sämtliche FK-/Indexgrenzen;
- Transaktions- und Konkurrenzszenarien durch ausgeführte Tests;
- ein durchgeführter Browser-/DB-Test der inzwischen beschriebenen Activity-Restore-, Revert- und Reset-Einstiege (siehe [Working-Operationen](publication-working-operations.md));
- externe Binary-Storage-Fehler und Recovery bei fehlgeschlagenem Cleanup.

Diese Punkte werden nicht durch das obige Diagramm als bereits verifiziert ausgegeben.

## Rights-Revisionen und physisches Cleanup (dev@434975e1bd09)

`MediaRightsPublicationSelections` bildet optional die Verbindung zwischen vorbereiteten unveränderlichen Rechte-Artefakten und Working/Checkpoint/LIVE: Auswahl und Checkpoint-Capture/Restore erfolgen unter der bestehenden Publication-Lock-/Transaktionsgrenze, nicht in öffentlichen HTTP-Reads. `rights_preparation_enabled` und `rights_delivery_enabled` sind getrennte opt-in Voraussetzungen. Ein geänderter Rechte-Text ersetzt weder Originalbytes noch setzt er eine vorbereitete Revision automatisch öffentlich live.

Bei referenzabhängiger physischer Medienlöschung bleibt `PublicationMediaCleanupService` der einzige durable Queue-/Drain-Owner. Ein erfolgreicher logischer Commit/Artwork-Delete darf nicht als synchroner File-Delete ausgegeben werden; Historical-Checkpoints können physisches Entfernen verhindern, ohne den Outbox-Auftrag zu verlieren. Quellenstand verifiziert, Concurrency-/DB-/Validation-Status nicht.

