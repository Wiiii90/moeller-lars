# Media reference eligibility, logical deletion and physical cleanup

**Current source cross-check:** `dev@50998968a1aeca3eeea8bdff64c4b33d91028960` (1 December 2026), read-only: [`MediaReferenceQuery`](../../app/Domain/Media/MediaReferenceQuery.php), [`PublicMedia`](../../app/Domain/Media/PublicMedia.php), [`MediaReferenceCatalog`](../../app/Filament/Support/MediaReferenceCatalog.php), [`MediaAssetEditorialService`](../../app/Domain/Media/MediaAssetEditorialService.php), [`PublicationMediaCleanupService`](../../app/Domain/Publication/PublicationMediaCleanupService.php), [`SiteStorageReclaimService`](../../app/Domain/Storage/SiteStorageReclaimService.php), [`MediaPreviewVariant`](../../app/Domain/Media/MediaPreviewVariant.php), [`MediaIngestService`](../../app/Domain/Media/MediaIngestService.php) and public controllers. This is a technical source trace, **not** a deletion, filesystem, HTTP, schema or browser test. The normative requirements are [Media](../media.md), [Publication](publication.md), [Structured Components](structured-components.md) and [Public Security](public-security-privacy-boundaries.md).

**Historical evidence:** The earlier Working/Public/Storage/Delete matrix was source-pinned to `dev@e8db4295de9af7201a8f212281b9276732407895` and the follow-on historical findings to `dev@11f7e101` / `testing@14af6804`. At that time the app had decorative `Image.children[]`, Home List/Under Construction, and old generated-media rebuild/cutover services. Those exact models are **removed from today's runtime**, and their negative reader matrix is no longer an active seven-row permission table. Unique historical findings remain in the section below and their original full source trace in Git history.

## Three independent ownership and state checks

| Boundary | Authoritative owner | What the check proves, and what it does not |
| --- | --- | --- |
| **Working content reference** | [`MediaReferenceQuery`](../../app/Domain/Media/MediaReferenceQuery.php) and [`MediaReferenceCatalog`](../../app/Filament/Support/MediaReferenceCatalog.php) | Eloquent editorial usage, canonical direct Image/Video references and saved Rich Text tokens contribute to Working usage and Storage detail. A Working reference is **not** a public permission or proof the original bytes still exist. |
| **Logical deletion** | [`MediaAssetEditorialService::delete()`](../../app/Domain/Media/MediaAssetEditorialService.php) | Under the Publication advisory lock and Working asset row lock, verifies reviewed primary Artwork relationships, detaches canonical recognized uses, checks that none remain, marks original/variants `deleted`, records one Audit event and queues physical cleanup. This transaction does **not** remove bytes atomically. |
| **Public file eligibility** | [`PublicMedia`](../../app/Domain/Media/PublicMedia.php) and [`PublicMediaController`](../../app/Http/Controllers/PublicMediaController.php) | Requires an actual eligible **published LIVE reference**, available media state and an allowed original/variant or rights revision. Independent other public references may authorize the same asset. |
| **Physical byte deletion** | [`PublicationMediaCleanupService`](../../app/Domain/Publication/PublicationMediaCleanupService.php) | Separately considers LIVE asset state, retained historical snapshot asset rows, Working state and Working references, plus a proved canonical storage-key owner before deleting a queued file. No successful SQL commit implies successful disk cleanup. |

One shared media-reference concept can feed these consumers but **not** one unfiltered Boolean for all of them. Working presence, publicly available references, dependency removal and retention roots have intentionally distinct state filters.

**Current source attribution detail (`dev@1a95bc30`):** `MediaReferenceQuery::componentMediaIdsByIndex()` traverses the **flat original `blocks` array**, preserving `index → list<media asset ID>` for each Image/Video direct reference and Text Rich Text source. `componentMediaIds()` flattens these into a unique set for retention or public authorization without leaking a made-up component identity. `MediaReferenceCatalog::contentReferenceRowsByMediaId()` associates each media ID with `node:<site-section>:component:<stable-component-id>` (index only if ID missing), so an asset reused by two named components yields **two genuine references**, not a Cartesian product of the union with all components. `MediaStorageBreakdown` can show all such rows while counting the authoritative original bytes **once** for the exclusive area distribution. `publishedOnly` filters the same reader by the component's published flag **and** its Layout-owner ancestry; the Working list deliberately does not inherit that public gate. A real selected Media Delete, published/unpublished nested Layout HTTP GET, and repeated asset in sibling Text components need isolated tests; these were not executed here.

## Current Layout ancestry check

**Source correction at `dev@a76840e2`:** `CustomPageSetting::COMPONENT_TYPES` uses current `layout` components with stable area IDs. [`MediaReferenceQuery::componentMediaIds($components, publishedOnly:true)`](../../app/Domain/Media/MediaReferenceQuery.php) **now checks `type === 'layout'`** and builds the area-owner graph from each Layout's canonical area IDs. The `visibleArea` closure walks ownership ancestors, rejects unpublished Layout owners and cycles, and the published-only loop also checks the media-bearing component's own publication state.

[`PublicMedia::publishedCustomPageReferencesAsset()`](../../app/Domain/Media/PublicMedia.php) consumes this reader for published Custom Page records. The earlier uncorrected `grid`/`layout` mismatch is **historical**; it is not an open present-tense code defect on this reviewed `dev`. Its fix does **not** prove actual authenticated/unauthenticated original or variant response status. Working usage with `publishedOnly=false` deliberately collects retained component references without applying ancestor publication checks; that is a different file-retention contract.

**Remaining verification:** isolate one media ID referenced only by an otherwise published Image/Video/Text child inside an **unpublished Layout**; assert denied original and variant `GET`, then positive eligibility after Layout publication. A second independent legitimate LIVE reference must remain eligible, while protected Preview stays separately authorized. Confirm nested historical Layout canonicalization, Cleanup's Working/LIVE/history roots and private file headers without conflating them.

**Other source-level concern:** [`PublicMedia::publishedJournalRichTextReferencesAsset()`](../../app/Domain/Media/PublicMedia.php) still reads published Exhibition `description` media tokens even if `description_enabled=false` suppresses the visible narrative. This possible public-media eligibility mismatch and hidden-description readiness validation need an isolated negative HTTP test and a Dev-owned rule decision. See [Public Security, section 5](public-security-privacy-boundaries.md#5-publicmedia-eligibility-for-layout-owned-and-hidden-journal-references) and [Journal Lifecycle](journal-content-lifecycle.md#public-reads-and-independent-media-authorization). Neither a successful HTTP leak nor a feature fix was established by Docs.

## Logical Delete and the durable outbox

`MediaAssetEditorialService::delete()` begins a database transaction, takes the canonical `PublicationSnapshot::LOCK_KEY` advisory lock, and determines whether the committed asset still requires the file. It then locks the current Working `MediaAsset` with its variants, saves the canonical storage keys and enforces the Artwork relation review options (including expected primary Artwork IDs) before modifying any related content.

For a **not-yet-deleted** asset, the service checks Working references and uses canonical domain detach paths inside `AdminUndoContext::withoutReceipts()`. It **rechecks** the reference query after detachment and rejects a still-referenced asset rather than intentionally ignoring an unknown owner. It then marks variants and the original as `deleted` and records `media.deleted`. **Crucially, it queues all original/variant storage keys in the durable `publication_media_cleanups` outbox inside that same transaction, irrespective of whether LIVE still needs the file.** A crash after SQL commit therefore does not lose the cleanup intent simply because the subsequent eager cleanup did not run.

A previously logically deleted asset now returns **`false`** without a second `media.deleted` Audit event; a request with stale explicit Artwork deletion choices is rejected rather than silently presenting a new successful deletion. The prior source-pinned claim that a second request returns `true` and generates a false success is **obsolete**.

After SQL commit, and **only when current LIVE does not require the asset**, the service may optimistically attempt `deleteNow(keys)`. On successful complete physical removal it acknowledges the queued keys. If immediate disk removal throws or fails, the **already committed outbox rows remain durable** for a later `drain()`. This closes the earlier old-source “direct delete failure has no retry queue” gap for canonical logical Delete. An unrelated direct invocation of `deleteNow()` with unproved/ambiguous key ownership must still fail closed; it is not itself a new outbox writer.

```mermaid
sequenceDiagram
    participant UI as Storage Delete
    participant Domain as MediaAssetEditorialService
    participant Ref as MediaReferenceQuery
    participant DB as Working, LIVE and History
    participant Queue as PublicationMediaCleanupService
    participant Disk as Private disk

    UI->>Domain: Confirm Delete with reviewed usage choices
    Domain->>DB: BEGIN; Publication advisory lock; lock Working asset
    Domain->>Ref: Working references and reviewed primary Artworks?
    Domain->>DB: Detach permitted references; recheck
    Domain->>DB: Mark original and variants deleted; append Audit
    Domain->>Queue: queue(assetId, keys) inside SQL transaction
    Domain->>DB: COMMIT
    alt LIVE still requires asset
        Note over Queue: Keep durable outbox for later drain
    else No current LIVE claim
        Domain->>Queue: deleteNow(keys)
        Queue->>DB: Check LIVE, history, Working and key ownership
        alt Protected or failure
            Note over Queue: Keep previously queued intent
        else File deletion complete
            Queue->>Disk: Delete canonical keys
            Queue->>DB: Acknowledge queued entries
        end
    end
```

**Consistency limits:** A transaction can roll back its logical status, Audit and outbox together; the filesystem is outside that transaction. Conversely, a filesystem failure *after* successful SQL commit does not undo the logical Delete and may produce a distinct error notification. A user-facing success must not promise all bytes have been removed. See the [single Media contract](../media.md#deletion-and-cleanup).

## Physical deletion: LIVE, History, Working and ownership checks

[`PublicationMediaCleanupService::canDeletePhysicalMedia()`](../../app/Domain/Publication/PublicationMediaCleanupService.php) returns false if any of the following is true:

1. `committed.media_assets` still holds that asset with state other than `deleted`;
2. a retained `publication_version_rows` record has that Asset ID and a nondeleted media-asset payload (the source checks existing **version rows**, not solely `snapshot_available`);
3. Working still contains the asset in an active state other than `deleted`;
4. Working contains a logically deleted asset which `MediaReferenceQuery::isReferenced()` still sees as referenced.

If the Working asset no longer exists, physical removal may be allowed **only after** the LIVE/history conditions clear. These are asset-record protection roots; they are not a proof that every embedded JSON reference is automatically parsed correctly. The former `grid`/`layout` ancestry mismatch has already been corrected in the canonical reader; future missing-reference defects must be demonstrated against current source and the actual eligible HTTP/read/retention paths, not presumed from the historical matrix.

`PublicationMediaCleanupService::drain()` iterates the outbox in **bounded ID batches of 100**, never loading an unbounded large protected backlog into the request worker. For each eligible row it also verifies that the **exact storage key resolves to the same sole canonical Asset owner** across Working/LIVE/history. A stale or conflicting key remains queued with a report; another asset's shared/ambiguous path is not erased because a row said so. A protected or failed Delete retains its outbox row. A successful completed Delete removes the queue entry and refreshes the capacity snapshot. If optional rights preparation is active, a **separate bounded** rights-artifact orphan registry pass may follow; it does not grant authorization to delete original files.

`deleteNow()` refuses unknown or multi-asset key identity. If the file owner is proven but still protected, it queues and returns false. If it is unprotected, it tries each canonical key, refreshes capacity on any file change, and throws when a key fails. This immediate method is intentionally **not** a substitute for the durable outbox written during logical deletion.

## Historical reference-reader matrix — retired component schema

The following rows summarize **old** source `dev@e8db4295`, including the former Storage/Working/Public/Delete divergence. They are **not** outcomes from current `layout` and protected Home editors.

| Historical source/consumer | Former source-only observation | Current interpretation |
| --- | --- | --- |
| Custom Page root Image and root Text with managed `media:<id>` | Known to the Working query, Storage usage, Public rendering when published and canonical Delete detach | Canonical direct Image/Video and Rich Text references remain the active surface; source reader semantics must be checked against the current Layout/public filters |
| Custom Page root List direct image and List item Rich Text | Old reader paths differed in Public direct List image eligibility | Standalone List component is retired; history conversion is handled by `HistoricalCustomPageBlockCanonicalizer` and one modern Layout/Text model |
| Decorative Image child with Text/List Rich Text media | Old scanner, Storage, Public and Remove paths lacked complete nested recursion | `image.children[]` is **not a live component model**; do not add a new Image-child scanner as a “fix” |
| Standalone Home Under Construction/Custom Image/Text | Earlier independent Home reference reader existed | Current Home is a protected root Site Section with native Gallery/Journal/Custom Page template; no separate HomePresentation media model |
| Standalone Home List direct image / historic item body | Old Home List reader missed embedded IDs | Old Home List is **not an active editor**; a fresh negative test must target Layout/public ancestry, not a removed Home-List action |

The original historic matrix and source-pinned authored tests (`MediaUsageTest`, `MediaDeletionCleanupTest`, `OriginalAccessTest`, `PublicationMediaRetentionTest` and `PublicationVersionMediaRetentionTest` at `testing@14af6804`) remain inspectable in Git history. They prove neither execution nor current compatibility; the previously reported three coverage gaps apply to **their dated schema**. Current source inspection cannot retroactively rewrite those old test assertions.

## Storage recovery, snapshots and physical cleanup

[`SiteStorageReclaimService::reclaim()`](../../app/Domain/Storage/SiteStorageReclaimService.php) takes the same Publication advisory lock. It preserves the **latest LIVE checkpoint** and the source checkpoint currently recorded in Working's Restore/Revert context. Other eligible historical snapshots can lose their stored version rows and become `snapshot_available=false`, while the history/Activity/Commit metadata remain. Existing individual Admin Undo receipts can be released under this explicit recovery-space action.

**Order matters:** Reclaim queues historical media/storage keys before retiring the protected snapshot **rows**. Only after committing this recovery-root change does it call the canonical outbox drain and separately guarded orphan-file sweep, private expired-upload staging cleanup and capacity refresh. These post-commit side effects are individually caught; a failure is reported as `cleanup_incomplete` instead of retroactively claiming a database rollback.

**Current generated-preview boundary:** New image thumbnails use the one libvips `public-v2` implementation, and video posters use immutable FFmpeg `video-poster-v1`; [`MediaPreviewVariant`](../../app/Domain/Media/MediaPreviewVariant.php) chooses exactly one eligible available thumbnail/poster by canonical media kind, MIME and stored file availability. A missing required preview is an integrity/readiness failure. The former `MediaVariantRegenerationService`, `EnsureMediaVariantFile` middleware and one-time `MediaThumbnailCutoverService` **do not exist on current `dev`**; reclaim does **not** advertise opportunistic on-demand WebP regeneration. Historical old GD `public-v1` regeneration, generated-variant reclaim and the temporary maintenance cutover belong to dated operator history, not live routing. Do not copy their cache-lock/“rebuild on next GET” lifecycle into an active feature contract.

The term “generated variants are rebuildable derivatives” describes **conceptual provenance from an immutable original**, not a present guarantee that `GET /media/variant/*` regenerates a missing file on demand. PublicMediaController checks the actual private file path and returns 404 if missing. The optional prepared rights image artifacts have their **own** immutable revision, publication selection and guarded cleanup owner; no request may silently substitute a different artifact for a missing original or required canonical thumbnail.

## Focused isolated negative tests — not executed

| Case | Expected outcome |
| --- | --- |
| Sole otherwise published Image/Video/Text media inside an unpublished Layout, no other public reference | Public original/variant denied; protected Preview remains its own authenticated Working path |
| Publicly published Layout plus identical direct child reference | Media becomes eligible only within current published Site Section, component and available media state |
| The same asset also used by a separate legitimate published Gallery/Journal/Artwork | Its independent public authorization must not be broken by an unpublished Layout |
| Asset deleted in Working while LIVE or retained historical version still owns it | Logical deletion may stage; queued original and variant bytes remain protected until all real roots release |
| Canonical logical Delete followed by immediate disk exception or worker crash | Outbox intent persisted atomically with Delete; later drain retains/retries failed key; no false claim of physical success |
| Stale or multi-asset storage-key outbox row | File preserved; ownership conflict reported; no wrong file removed |
| Second Delete of an already deleted Asset with stale reviewed Artwork IDs | No duplicate Audit or false success; explicit stale review is rejected |
| Reclaim releases old restore payloads but protects current LIVE/source checkpoint | Checkpoint history remains; only eligible snapshot rows/receipts released; durable cleanup runs after transaction |
| Missing/corrupt required image thumbnail or video poster | No arbitrary alternative public derivative or current request-time regeneration; verify 404/integrity response |
| Optional rights artifact selected with unmatched revision | Original/variant route denies wrong revision without falling back to unauthorized bytes |

All tests require a **disposable isolated PostgreSQL and media directory**, deterministic file failures, a separate authenticated Preview session, HTTP responses and Audit/Notification counts. Existing source assertions do not amount to these executions. Do not run any cleanup in Production, Validation or a persistent Preview store from Docs.
