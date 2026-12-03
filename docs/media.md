# Media contract

`MediaAsset` is the reusable canonical original. Content surfaces reference it; detaching a usage never implies deleting the canonical file. Generated variants are rebuildable derivatives.

## Supported ingest

`MediaTypePolicy` owns the canonical allowlist and byte limits.

Current accepted media:

### Images
- JPEG (`image/jpeg`)
- PNG (`image/png`)
- WebP (`image/webp`)

### Video
- MP4 (`video/mp4`) with accepted H.264 video content
- WebM (`video/webm`) with accepted VP8, VP9 or AV1 video content

### Audio
- MP3 (`audio/mpeg`)
- M4A/AAC (`audio/mp4`)
- Ogg (`audio/ogg`)
- WAV (`audio/wav`)

Upload aliases are normalized through the ingest policy; persisted canonical MIME is content-derived. FFprobe verifies authoritative video streams and codecs for MP4/WebM instead of accepting a suspicious file from partial signature bytes alone. Content/container validation rejects incompatible payloads. Healthy uploaded originals may be reused by SHA-256/identity checks instead of duplicating Storage assets; an Artwork draft must still be created and canonically linked, never silently skipped.

## Upload limits and capacity

**Source checked at `dev@f93688ced0ee8145f29c3e4a7819151883c875dd`.** The former per-type `MEDIA_IMAGE_MAX_BYTES`, `MEDIA_VIDEO_MAX_BYTES` and `MEDIA_AUDIO_MAX_BYTES` settings are not current admission controls. Distinguish the following limits and transport paths:

- The shared [resumable upload service](../app/Domain/Media/ResumableMediaUploadService.php) uses at most **16 MiB per chunk** on private authenticated Admin upload routes. Starting a new upload requires a valid configured and measurable site allowance, enough remaining quota for the declared original size, and enough physical staging space for outstanding reservations, the file and a 256 MiB reserve. There is no separate fixed per-type original byte ceiling in this path.
- The separate [Livewire temporary-file configuration](../config/livewire.php) allows 512 MiB per temporary file and a 20-minute upload window. This is not the whole-file limit of the resumable transport and does not guarantee successful ingestion.
- Canonical [MediaIngestService](../app/Domain/Media/MediaIngestService.php) validates content/type, enforces quota and the 500-million-pixel image safety bound, and requires the appropriate derivative before an asset becomes available. Runtime resource, request and processing limits still apply.

`MEDIA_STORAGE_QUOTA_BYTES` is the operator/platform-injected **whole-site** admission ceiling. Quota usage includes canonical media originals, generated variants, unfinished uploads, other private files and logical persistent application/database data. Logical database usage includes live editorial data, append-only Activity, bounded Undo receipts, retained Publication restore data/shared history payloads and other persistent application rows. PostgreSQL's physical database-file footprint is operational overhead and is not the quota value. Cached display values are not authoritative for upload admission.

The artist-facing Storage workspace deliberately separates normal navigation from authoritative filesystem measurement. Production and the dedicated local-preview container warm a durable display snapshot at container startup through `php artisan media:measure-capacity`. Normal navigation consumes that already-measured snapshot only and never turns a cache miss into a recursive filesystem walk. Successful ingest and physical cleanup refresh the snapshot at their existing file-mutation boundaries; the explicit Storage `Refresh` action remains a manual rescan/recovery boundary. Upload admission remains independently authoritative.

The dedicated local-preview image supplies a 5,000,000,000-byte allowance so capacity behavior can be evaluated locally without creating a production/application default. Production remains operator-controlled.

## One-time local thumbnail consolidation (pre-release only)

**Historical completed migration, not a current executable command (source `dev@e1218132`):** The old `MediaThumbnailCutoverService` and `media:thumbnails:consolidate` command are **not present** in the application today. Earlier local and guarded offline Validation cutover handled historical GD derivatives while protecting immutable originals, shared History payloads and recoverable Publication checkpoints. Its temporary Validation maintenance flag is no longer a `config/media.php` setting. Do not retry an obsolete operator command, bring back a compatibility renderer, or infer Production/Validation deployment approval from the historical operator record. Versioned details remain in [Media cleanup evidence](architecture/media-reference-and-cleanup.md); this is not a repeatable current maintenance procedure.

## Canonical original and variants

For every `MediaAsset`, authoritative technical identity includes generated storage key, content-derived MIME, byte size and SHA-256.

- originals are never replaced by derivatives;
- technical identity/provenance is not freely editable through normal editorial UI;
- uploads are untrusted until validation succeeds;
- storage keys are application-generated;
- `MediaVariant` is rebuildable and has independent storage/checksum/state;
- missing required variants are integrity/readiness failures, not permission to expose the original as an arbitrary fallback.

Video ingest creates a separate immutable WebP poster via FFmpeg without transcoding the original. Audio produces no poster or waveform. Historical video records may lack a poster; new video uploads create one.

## Immutable preview, rights artifact and retention policy (source reconciled through `dev@e1218132`)

The current [Media ingest owner](../app/Domain/Media/MediaIngestService.php) permits artist-supplied high-resolution camera images and large multi-shot composites within a **finite 500-million-pixel decompression bound**, while retaining type/MIME validation, transport/resource limits, configured quota and bounded libvips thumbnail transformation. Acceptance of high-resolution originals is **not** an unbounded decompression exemption. It uses **libvips for every new image thumbnail** (bounded to 960px, with the **single `public-v2` transform profile** for all new images). FFmpeg produces the immutable `video-poster-v1` WebP preview of a supported video. `MediaPreviewVariant` is the common selector for the one current image-thumbnail profile and the optional video poster, shared across Admin, Gallery, Publication and Public. Historical GD regeneration and its cutover service are retired after the one-time transition. The **single current preview reader** `MediaPreviewVariant` selects exactly one available image-thumbnail WebP (or video-poster WebP) by canonical kind/MIME and checks its recorded file length against actual storage. Historical `transform_profile` metadata does **not** create an independent reader or second accepted file; conflicting or absent variants fail closed rather than triggering HTTP regeneration. New image thumbnails use one libvips owner, without a second GD pipeline. The ingest lock spans derivative preparation, and authoritative capacity admission reserves original plus new preview bytes once, without double-counting existing variants. Unsupported, missing or corrupt required previews are failures, not permission to serve a different asset.

Media rights-bearing image bytes are a **separate immutable artifact**: `MediaRightsArtifactService` prepares SHA-256/revision-addressed copies without rewriting originals or existing variants; `MediaRightsPublicationSelections` selects Working/checkpoint/LIVE versions under the Publication lock. Preparation and delivery are independently **opt-in** via `rights_preparation_enabled` and `rights_delivery_enabled`. The source contains optional preparation, revisioned serving and bounded orphan reclamation; presence of these services is not proof that Validation or Production enables them. See [Public rights and privacy](public/rights-privacy.md) and the [Publication architecture](architecture/publication.md).

Artwork draft deletion and optional **delete original** are not the same operation. The Artwork/relationship change and eligible MediaAsset logical deletion are transactional and audited; physical bytes must be queued through the durable `PublicationMediaCleanupService` outbox, rechecked against Working/Committed/history references, and drained/retried separately. A successful logical transaction does **not** assert that physical files were synchronously removed. No persistent Validation data may be used as a cleanup test fixture.

## Canonical reference architecture

Consumers reference existing `MediaAsset` IDs rather than copying files.

Structured consumers include:

- Artwork primary/additional media;
- Blog/Exhibition Cover and Gallery through `JournalEntryMedia` (Exhibition Cover/Gallery accept canonical image **or video**, Blog Cover stays image-only; Exhibition media can display authored File credits/copyright overrides);
- historical CV direct-image references were retired with the `cv_entries` table; current CV/Vita is Custom Page List/Text content;
- Custom Page Image components;
- Home Image components;
- site identity/favicon.

Rich Text uses the **same canonical `MediaAsset` identifier** in both historical Markdown (`![](media:<id>)`) and current visual HTML. `RichTextDocument` converts legacy Markdown only when entering the visual editor; no compulsory database rewrite occurs. `RichTextMediaReference` discovers managed image references and `SafeRichTextRenderer` validates and safely renders both formats under the current media-eligibility and link policy. HTML rendering is not a separate image library or a general license to insert external assets. The visual editor selects available Storage assets through `MediaAssetSelect`, never uploads a second file through RichEditor; its defensive attachment provider rejects such uploads. Deleting an image node leaves the reusable Storage asset intact.

Public image ALT uses canonical Storage metadata and a validated occurrence-specific override when allowed; captions are visible descriptions **not** substitutes for ALT. Existing external HTTP(S) content links and legacy media compatibility require `SafeLinkPolicy` and the Content Security Policy (CSP); editor URL acceptance does not prove a browser may load a remote image. See [Editorial Rich Text](content/rich-text.md) and [Public Security](architecture/public-security-privacy-boundaries.md).

Current Rich Text consumers include Blog body, Exhibition description and the native Custom Page **Text** component (including Home when its chosen type is Custom Page). The old standalone List-child and CV-specific editor/table paths are retired. Structured Journal Cover/Gallery usage and embedded Rich Text images are separate references to the **same canonical Storage ownership**.

## Reference versus publication

Two questions are deliberately separate:

### `MediaReferenceQuery`

**Contract:** detect managed-asset references in current canonical editorial data, including direct Image/Video components and managed Rich Text in the **flat Custom Page/Layout document**, native Journals and Gallery Hero sources. Earlier `Image.children[]` and Home List sources were retired from the live component model; they remain migration/History concerns, not current omitted reader branches. The [source-verified coverage matrix](architecture/media-reference-and-cleanup.md#historical-reference-reader-matrix--retired-component-schema) is **historical evidence**, not the current exhaustive reader inventory. A current publication visibility issue is called out under deletion below.

**Current two projections (source `dev@1a95bc30`):** [`MediaReferenceQuery::componentMediaIds()`](../app/Domain/Media/MediaReferenceQuery.php) returns the **unique asset-ID set** for one saved Custom Page document, needed for retention/eligibility. Its shared [`componentMediaIdsByIndex()`](../app/Domain/Media/MediaReferenceQuery.php) instead returns `{flat component index → referenced media IDs}`. This preserves the source Component ID/index for each direct Image/Video or Text Rich Text reference **even when the same asset appears in multiple components**. The [`MediaReferenceCatalog`](../app/Filament/Support/MediaReferenceCatalog.php) builds Storage rows from that indexed reader, not by attributing one union to every component. Nested Layout projections are **rendering structure**, not duplicate persisted child sources or separate media usage rows. `publishedOnly=true` additionally requires the component and every owning Layout ancestor to be published; ordinary Working retention deliberately includes still-saved hidden or inactive component references.

This powers Storage reference/destination inspection and informs **canonical reference-aware deletion**. It does **not** uniformly block deletion: `MediaAssetEditorialService::delete()` checks whether references exist and, when they do, invokes the domain-owned removal path before marking the asset and variants deleted. A reference may belong to draft, inactive or presentation-disabled content.

For a Journal SiteSection, reference discovery includes **both retained Blog and Exhibition entry worlds** even when only one Journal template is currently active. Template switching does not make inactive retained content “unreferenced”.

### `PublicMedia`

Answers whether an asset is actually eligible for ordinary public delivery now.

Publication considers current consumer/lifecycle/presentation state. A referenced asset is not automatically public.

Examples:

- a published Exhibition Cover remains public under the normal Exhibition publication contract;
- Exhibition Gallery assets are public only when the Exhibition is published on the active public Exhibitions Journal **and** `gallery_enabled=true`;
- disabling Gallery leaves its `JournalEntryMedia` rows referenced/stored but removes ordinary public delivery eligibility;
- draft/private assets may be visible through protected preview without becoming public.

## Protected preview media

Protected preview uses the same MediaAsset/MediaVariant identities under authenticated preview routes:

```text
/preview/media/original/{mediaAsset}
/preview/media/variant/{mediaVariant}
```

`PublicMedia` chooses preview URLs while `SitePreviewContext` is active. Preview context does not make `PublicMedia::isPublicAsset()` return true and does not create a second media type.

## ALT and editorial metadata

`MediaAsset.alt_text` is the canonical asset-level ALT value.

Usage-specific overrides exist only where an explicit consumer contract supports them.

- Artwork may retain its supported usage-specific ALT semantics.
- structured Journal Cover/Gallery runtime uses **MediaAsset ALT exclusively**;
- legacy Journal `alt_text_override` values may remain stored as historical compatibility data, but runtime rendering/readiness ignores them and newly synchronized Journal usages write null;
- canonical embedded Rich Text images fall back to MediaAsset ALT when Markdown does not provide an occurrence-specific value.

Required public ALT is never manufactured from filenames/IDs at render time.

Credit/copyright and the optional `file_creator`, `file_rights_holder`, `rights_usage_terms`, `license_inquiry_url` fields are editorial metadata; they do not alter immutable technical identity or determine authorship automatically. `MediaRightsProjection` feeds an opt-in immutable rights-artifact preparation system, which can select separate Working/Committed revisions under the Publication lock. With preparation explicitly enabled, **genuine changes to stored rights fields or General's inherited default now dispatch background preparation after commit**, and newly ingested images do likewise; no work is dispatched for unchanged values or while preparation is disabled. These jobs share the existing database queue and single rights-artifact writer, not a second ingestion pipeline. Prepared bytes are **not automatically publicly delivered**: delivery requires independently enabled configuration, migration, current Working/checkpoint selections and publication readiness across all publicly eligible images. The [rights and privacy owner](public/rights-privacy.md#b-rights-metadata-across-storage-public-files-and-seo) defines the exact event sources and acceptance gates.

## Editor selection

Storage is the authoritative reusable media library. Editor media selection should use the central lazy `MediaAssetSelect` pattern rather than eager full-library preloading/plucking.

Consumer-specific type restrictions remain explicit. Storage supporting audio does not make audio valid in every image/video consumer. Custom Page Video components retain their **own** canonical `video_controls_enabled` semantics (missing values default true); a decorative media component does not thereby acquire native playback controls. **Journal Cover/Gallery has a different tri-state per-usage rule**: `JournalEntryMedia.video_controls_enabled` stores **Show** (`true`), **Hide** (`false`) or **Inherit** (`null`). New and formerly unset usages inherit the existing Journal's `default_video_controls_enabled` when its `default_settings_enabled` is active; otherwise the native control bar defaults **on**. A saved Show/Hide choice overrides that Journal default. `JournalMediaRenderer::journalVideoControlsDefault()` resolves the corresponding Journal or retained legacy module owner, and `JournalEntryMediaService` owns the usage's persisted selection. Exhibition Cover and Blog/Exhibition Gallery accept video; Blog Cover remains image-only. Journal `image_viewer_enabled` is independent of playback controls. Gallery/Artwork sound policy is another distinct owner. Do not flatten these into a universal video switch or add a second media playback implementation.

## Deletion and cleanup

Normal media deletion is conservative and reference-aware.

- references must be discovered and removed or updated by the **single canonical editorial deletion transaction** before the asset is logically deleted; their presence is not an unconditional refusal to delete;
- removing one usage does not delete a shared asset;
- canonical Rich Text, direct Image/Video components, **Gallery Hero selections**, Journal, Artwork and site identity belong in deletion accounting; retired CV/Home content tables do not reappear as independent current sources;
- deleting a MediaAsset through an explicitly authorized cleanup path removes/updates all supported canonical references symmetrically before physical cleanup where the current domain contract allows it;
- physical cleanup failure may leave repairable private orphan bytes but must not reactivate a logically deleted record;
- variants follow their original lifecycle as controlled derivatives of the immutable original; current public requests do **not** regenerate missing thumbnails/posters, and required previews remain protected from the ordinary Free storage reclaim action.

Presentation toggles such as Exhibition Gallery/Map do not silently detach unrelated media.

**Current source review (updated through `dev@a76840e2`, 1 December 2026):** The old `MediaReferenceQuery::componentMediaIds($components, publishedOnly:true)` parent-visibility bug was **corrected**: the reader now recognizes current `layout` components (not retired `grid`), builds an area-to-Layout-owner map and walks the saved ancestor chain, rejecting unpublished Layouts. `PublicMedia::publishedCustomPageReferencesAsset()` continues to consume that canonical published-only reader. This is a **source-level correction**, not proof of actual denied/allowed HTTP responses. Dev/Testing still need an isolated original/variant negative regression for a visible child under an unpublished Layout, positive checks for a visible ancestor and an independent public reference, and private Preview separation. Do not retain the old Layout mismatch as an open source defect.

**Exhibition Description eligibility:** the integrated `PublicMedia::publishedJournalRichTextReferencesAsset()` query requires `description_enabled=true` for a published Exhibition before reading its Rich Text references. The earlier hidden-description sole-reference access defect is corrected in source at `dev@430bcd9746a253ce75b577a668c4508b81aed6f8`. [Testing's targeted OriginalAccess result](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7313191357) reported 8/8 at `01eb191c1c02e24ac6f5d41ce2620518da9082ce`; other legitimate public references remain independent. No new integrated-Dev HTTP execution is claimed. A hidden description is **retained authored content**, not permission to delete or silently detach its media. At the integrated closure, `JournalEntryMediaService::assertPublicReady()` validates its stored Rich Text references without demanding public ALT/thumbnail readiness; rendered descriptions still require public readiness. `MediaReferenceQuery::unavailableStoredReferenceIds()` detects missing or non-available canonical stored references, including hidden/inactive content, in each read context. These offline integrity checks are distinct from public delivery eligibility. [Public Security](architecture/public-security-privacy-boundaries.md#5-publicmedia-eligibility-for-layout-owned-and-hidden-journal-references) owns the broader authorization review; [Journal architecture](architecture/journal-content-lifecycle.md#public-reads-and-independent-media-authorization) traces the source calls.

### Gallery, Artwork usage and Storage deletion

A `MediaAsset` is a reusable Storage file; an `Artwork` is a separate editorial record. **When explicit Storage deletion is authorized**, [`MediaAssetEditorialService`](../app/Domain/Media/MediaAssetEditorialService.php) must remove all related usages within its single canonical transaction, unpublish any Artwork losing its primary usage and remove that Artwork from its Gallery without deleting unrelated assets. An unassigned Artwork remains as historical/editorial metadata; a Gallery card must never be left orphaned. Do **not** add a second Gallery-local cleanup mechanism. Reference discovery is an input to this removal transaction, **not** a general hard block; subsequent physical-media removal is subject to Working, LIVE and retained-history protection.

The Gallery editor may retain incomplete Draft artworks. Public and artist-preview artwork-card queries are limited to media-renderable Artworks with exactly one available image/video primary, effective ALT and (for images) a valid thumbnail. `PublicMedia` must not hide a violated invariant as a successful render. Newly created Artworks remain Draft until explicitly published.

Add Artwork ingests an upload into reusable Storage first and then atomically persists the Artwork, its primary link and ALT override. Edit follows the same boundary: ingestion occurs **outside** any enclosing Artwork database transaction, while metadata, primary linkage and Artwork-specific ALT update together **inside** it. Failure of an Artwork mutation must not claim to roll back a Storage `MediaAsset` after its files were written; failed linkage must not leave an orphan Gallery Draft. Existing incomplete Drafts can be repaired in Edit by selecting/uploading new primary media and entering an ALT.

Usage-specific ALT is authored per Artwork through `ArtworkMedia.alt_text_override` and the canonical `MediaAssetEditorialService`, rather than mutating the shared Storage asset's ALT. The intended public readiness and publishing guards must use the **same effective ALT** (override or asset), and Preview must not fail with HTTP 500 for incomplete drafts. **Current implementation discrepancy:** [Gallery and Undo use different publish-guards](architecture/import-boundaries.md), so this final invariant is a requirement and **not yet fully verified for Undo**.

Required regression coverage includes Storage/Gallery primary deletion, shared usage, Add/Edit ALT, incomplete Draft repair and Draft→Published.

## Storage workspace

The artist-facing reusable media and capacity workspace is **Storage** at `/admin/storage`. It combines the reusable media library with storage-capacity context rather than maintaining separate Files and Storage workspaces.

Canonical behavior:

- the Storage status reflects authoritative **whole-site** capacity state, not merely library readiness;
- six top metrics combine library counts with capacity state;
- the shared Visual Stage remains exactly three metric-aligned thirds in the artist workflow order **Upload Media Files → Total Capacity → Media Distribution**; Stage content must not extend the shared Stage height;
- each Visual Stage third uses one concise heading rather than stacked decorative headings;
- **Current source through `dev@a76840e2`**: Total Capacity uses the configured allowance as its common denominator and all quota-relevant site usage as its used portion. Its nonzero component segments, in measured order, are **Original media**, **Generated variants**, **Unfinished uploads**, **Other private files** and **Application data**. Zero-byte categories are omitted rather than represented as fictional usage. This is a whole-site breakdown, not a second media-library filter;
- Application Data is logical persistent database usage. Internal Activity/Undo/Publication/shared-history components contribute to Total Capacity but are not promoted into separate media filters or Media table rows;
- Media Distribution remains a media-only projection because its rows can map to the media library below. It lists all matching distribution rows inside the fixed third and scrolls internally rather than truncating rows or growing the Stage;
- when an area/destination has an exact canonical Media Library Usage filter, the distribution click and library filter stay synchronized through `StorageWorkspaceOverview::usageFilterForArea()` and `MediaReferenceCatalog::applyDestinationFilter()`. Gallery, Journal, Custom Pages, Home, Site Identity and Unassigned have grounded area filters; **Shared**, **Uncatalogued** and the fallback Reference classification do not invent an inaccurate filter or an extra storage query;
- **Exclusive area versus overlapping destinations:** `MediaStorageBreakdown::analyze()` starts from measured original storage keys, counting each file's authoritative bytes **exactly once** in the top-level area distribution. One area uses that area bucket; references across multiple distinct areas use **Shared across areas**. Cataloged but unused originals use **Unassigned library media**, physical originals absent from the MediaAsset catalog use **Uncatalogued originals**, and referenced assets without a recognized area remain a separately labeled fallback. The per-file detail still shows **all concrete reference labels**. Each concrete destination counts a file only once within that destination but totals across destinations may legitimately overlap; do not sum overlapping target totals as quota bytes;
- **Gallery Usage filtering (source reviewed through `dev@f7f7f978`):** the broad `kind:gallery` filter is the **set union** of all actual individual `node:<id>` Gallery destinations, including applicable Gallery Hero media selections. `MediaReferenceCatalog::applyGalleryDestination()` is the single query owner used for both one Gallery and the all-Gallery kind; a shared MediaAsset appears **once** in the broad result, while it may legitimately appear under multiple specific Gallery destinations. The authored `MediaUsageTest` now asserts the union of two specific Galleries, but those assertions were **not run by Docs**. Do not fork broad Gallery logic into a second independent filter or count a shared original twice;
- attention retains integrity/context signals such as unused originals, uncatalogued originals, largest gallery and largest original when available;
- authoritative storage analysis starts from measured originals, not only `MediaAsset` rows, so uncatalogued originals remain detectable;
- the media library remains the operational surface for search, type/usage/status filtering, list/grid/dense views, selection, details, download, metadata editing and deletion;
- the persistent `Add Media File` row and the Stage dropzone both invoke the same native file input and canonical direct-ingest path;
- the shared data-table surface contains wide list tables inside their own horizontal overflow boundary rather than allowing table min-content to widen the admin shell;
- a newly accepted upload reloads the library on page one under newest-first ordering; active filters may intentionally keep a new file out of view;
- The Storage dropzone and Gallery use the same [browser uploader](../resources/js/admin-media-upload.js), shared with resumable Artwork fields. Each selected file is processed **serially**; additional selections can extend the active queue. The client remembers the resume identifier locally and checks server-confirmed chunk hashes against the reselected file before resuming; mismatching bytes require a fresh session. The private server manifest binds the session to its administrator and file identity, records confirmed offsets and processing phases, and expires after 48 hours. Finalization verifies complete length and SHA-256, then calls `MediaIngestService::ingestUnique()` with the private staged file. Persisting the checksum before moving the original allows an interrupted completion to recover an intact canonical asset without duplicate ingestion. Gallery links the returned asset through its existing draft/Stage workflow, while Storage refreshes the library after newly added files. File-level failure, duplicate and consumer-linkage outcomes remain distinct; a saved Storage asset is not reported as lost merely because the Gallery link or library refresh fails. Ingest is synchronous finalization, not a second background ingest system. Optional rights preparation is a separate after-commit queue job; see [release worker and scheduling requirements](operations/release.md#workers-and-scheduling). No large-file, resumed-transfer or failure-path browser test was executed in this review;
- authenticated image/video/audio preview/player behavior remains available;
- thumbnails/variants remain bounded and expensive original access stays on demand;
- technical hashes/storage paths are not primary artist-facing UI;
- reference filters include structured and Rich Text consumers through central reference rules;
- Dashboard reuses the same shared capacity component in compact form, fed only by the cached capacity snapshot so the dashboard does not add Storage reference-analysis work to normal navigation;
- `Refresh` and `Free storage` share the action rail beneath Total Capacity. **Free storage** is the explicit destructive recovery-space action, behind the shared danger confirmation: it clears current Undo receipts and older **unprotected** Publication restore snapshot payloads while retaining historical Commit/Activity metadata, then drains eligible previously deleted files and separately sweeps genuinely **uncatalogued/orphaned** private media keys and expired resumable-upload staging files. **Existing registered canonical originals and required thumbnails remain intact.** The current dialog explicitly communicates this retention, rather than promising to delete rebuildable thumbnails;
- Activity itself is permanent and is never reclaimed by this action. The current LIVE Publication snapshot and the Publication snapshot currently serving as Working's restore/revert source remain protected. Commit metadata also remains factual history even when an older snapshot payload is no longer restorable;
- current canonical image thumbnails and video posters are required preview artifacts, **not** optional disk space to clear and lazily rebuild on the next public GET. The former variant-regeneration/rebuild-middleware path has been removed. Reclaim refreshes the cached logical capacity snapshot after post-transaction cleanup; an independent cleanup/capacity error is reported as incomplete, not as rollback of already released recovery rows. PostgreSQL's physical database file may shrink only later through database maintenance.

The current visualization renderer is an implementation detail beneath the existing admin theme/Visual Stage contract; browser acceptance may change its composition without changing the Storage domain contract above.

Do not resurrect the removed `StorageCapacity` Filament page, its duplicate table/filter model, stale Journal role constants, consumer-specific ad-hoc parsers, or a second storage/media table beside the canonical Storage library.

## Performance

Storage list/reference rendering must remain bounded.

`MediaReferenceCatalog` may aggregate references across structured/Rich Text consumers, but expensive global content scans should be treated as a real performance concern if browser measurements show they slow normal Storage navigation. Request-local caching can reduce repetition but is not evidence that a broad scan is cheap.

Normal Storage navigation, library filtering, visualization selection and destination drilldown must not trigger an authoritative recursive filesystem walk. Production/local-preview startup warms the durable display snapshot; successful file ingest and physical cleanup refresh it at their mutation boundaries; the explicit `Refresh` action is the manual authoritative rescan/recovery path. A display-refresh failure must not roll back an otherwise successful file mutation; the stale display snapshot is discarded instead.

Do not dismiss source-side media-reference/preload latency merely because local Docker amplifies it. See [ADMIN-PERFORMANCE.md](admin/performance.md).

## Public delivery

Public routes expose media only through an allowed public content context. Raw storage paths are never public route parameters.

A MediaAsset being accepted into Storage does not mean every public consumer supports it. Each public surface explicitly defines supported media kinds and publication conditions.

## Verification

Durable verification covers:

- allowlisted MIME/content classification;
- byte/pixel/container limits;
- checksum/storage-key integrity;
- quota admission;
- derivative integrity where required;
- canonical reference detection;
- public/preview policy separation;
- reference-aware deletion;
- cleanup failure semantics;
- uncatalogued authoritative-original detection;
- exclusive area accounting and non-exclusive concrete destination drilldown;
- bounded Storage reference projection.

`php artisan media:verify` checks the Working registry and required preview variants. The new optional `--retained` checks deduplicated expectations across Working, Committed, retained checkpoint asset/variant rows and all selected rights artifacts independently of delivery flags. The expectation digest is not a digest of the recovered filesystem: each expected file is separately streamed for SHA-256, size and MIME. Required presence, optional missing deleted/stale files, malformed keys/metadata and owner failures are distinct; conflicting expectations are not silently discarded. The report does not scan arbitrary uncatalogued files or certify complete rights scope/source semantics. Use [cutover integrity](migration/cutover-integrity.md) for frozen-copy evidence and actual backup/restore gates; never delete retained bytes to make a report green.
