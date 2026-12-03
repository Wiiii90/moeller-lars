# Journal content lifecycle: Blog, Exhibition, media and public reads

**Current source-only review:** `dev@a76840e2c63bfe4142e6efde7dcd9ad74392c2ba` (1 December 2026), including [BlogEditorialService](../../app/Domain/Content/BlogEditorialService.php), [ExhibitionEditorialService](../../app/Domain/Content/ExhibitionEditorialService.php), [JournalEntryMediaService](../../app/Domain/Content/JournalEntryMediaService.php), [JournalMediaRenderer](../../app/Domain/Content/JournalMediaRenderer.php), [BlogPost](../../app/Models/BlogPost.php), [Exhibition](../../app/Models/Exhibition.php), [ExhibitionDate](../../app/Domain/Content/ExhibitionDate.php), [PublicSiteSectionController](../../app/Http/Controllers/PublicSiteSectionController.php) and [PublicMedia](../../app/Domain/Media/PublicMedia.php). This describes actual source boundaries, **not** tests, browser behavior or a deployed database. [Public Site](../public/site.md) owns rendering and navigation, [Exhibition Editorial](../content/exhibitions.md) owns artist-facing fields, [Rich Text](../content/rich-text.md) owns content validation and [Media](../media.md) owns physical file lifetime.

## Independent axes: Page template, entry state, calendar and LIVE

A Journal is one real `SiteSection` with active `JournalTemplate::Blog` or `JournalTemplate::Exhibitions`. Its template controls the presented family; switching does **not** migrate, delete or automatically publish inactive Blog/Exhibition rows. One `JournalEntryMedia` row belongs to either BlogPost or Exhibition, not to an invented generic polymorphic owner. Historical `custom_page_module_id` links can remain for compatibility, but active native Journal Pages use `site_section_id`.

| Axis | Blog Post | Exhibition |
| --- | --- | --- |
| Persisted states | `draft`, `scheduled`, `published`, `unpublished`, `archived` | `draft`, `published`, `archived`; the Admin **Unpublished** filter includes other nonpublished rows |
| Publicly eligible entry | `published` with `published_at <= now()` or `scheduled` with `scheduled_at <= now()` | `state=published`, regardless of event age |
| Page guard | Active Blog template, published Journal Site Section | Active Exhibitions template, published Journal Site Section |
| Time | Scheduled due status is a **read-time** predicate, not an automatic state transition | `Exhibition::temporalState(now)` derives `upcoming/current/past/unknown` independently of publication |
| Publication | Working editorial mutations require separate explicit Commit before ordinary LIVE requests | Same; editing dates does not itself publish LIVE |
| Protected Preview | Authorized Working and separately mounted Stage projections | Authorized Working and separately mounted Stage projections |

[BlogPost::scopePubliclyVisible()](../../app/Models/BlogPost.php) applies the two explicit public time predicates. A scheduled Post must first be committed into LIVE; reaching its deadline does not change stored `state` or create a new Publication checkpoint. A dashboard count of stored `scheduled` posts is not a background-job queue length.

[ExhibitionDate::temporalState()](../../app/Domain/Content/ExhibitionDate.php) expands `YYYY`/`YYYY-MM` to possible earliest/latest days: definitely future means `upcoming`, definitely elapsed `past`. Within the potential interval, `current` is reserved for **day-precision** starts and ends; an imprecise range encompassing today is `unknown`. An absent End represents one Start day/period, **not** an ongoing event. Vernissage is independent of exhibition chronology: `Exhibition::vernissageDisplay()` combines the optional date/time or time-only opening with historic `opening_text` fallback and does not expire its display after the event.

## BlogPost lifecycle and genuine empty-body semantics

[BlogEditorialService](../../app/Domain/Content/BlogEditorialService.php) owns Create/Edit/Publish/Schedule/Unpublish/Archive/Restore Draft/Delete. Its Edit transaction locks the current Post, preserves Journal ownership, separately syncs supplied Cover/Gallery changes, reconciles Carousel, and emits `blog_post.updated` only on a real persisted field **or structured-media** change.

- **Publish:** `draft`, `scheduled` or `unpublished` becomes `published`, clears `scheduled_at` and validates existing structured media and nonempty Rich Text. Already Published is a no-op without another Publish Audit.
- **Schedule:** accepts a future `scheduled_at` from `draft`/`scheduled`/`unpublished`, saves that state/timestamp and checks media readiness. This is not a worker which later changes the state to Published.
- **Other transitions:** Unpublish/Archive/Restore Draft have separate allowed origins and Audit paths. Published or Scheduled Posts cannot be deleted without an explicit state transition. Edit protects their Journal identity.
- **Body can be empty:** `prepareLifecycle()` explicitly permits a published or scheduled Blog with **no body text**. Supplied media must still pass readiness; nonempty Rich Text must validate. The [3 December forward migration](../../database/migrations/2026_12_03_000001_allow_optional_blog_body.php) aligns both physical schemas with this contract while retaining nonblank title and the appropriate timestamp. The [observed constraints](schema-evolution.md#blog-lifecycle-constraints-and-rollback) and targeted migration/integration results confirm the correction; rollback must refuse current or immutable historical published/scheduled rows with no body.

**Concrete no-op concern (source only):** `BlogEditorialService::schedule()` has no equality guard when a Post is *already scheduled for the exact same future instant*. It unconditionally records `blog_post.scheduled`, and [JournalWorkspace::schedulePostAction()](../../app/Filament/Pages/JournalWorkspace.php) reports **Publication scheduled** on success. A repeated Schedule can therefore report success/Audit without semantic change. Its expected user-visible/no-op policy and receipt behavior require an isolated frozen-clock test, not a Docs assumption.

**Corrected media-removal contract:** [JournalEntryMediaService::removeBlogRichTextReference()](../../app/Domain/Content/JournalEntryMediaService.php) removes a matching `media:<id>` token from saved body and records `blog_post.media_reference_removed` through the detach flow, **without** changing `published` or `scheduled` state or clearing the schedule. The old claim that deleting the final body medium silently unpublishes/deschedules a Post is **obsolete**. Because an empty body is valid, deleting the last embedded image is not implicitly a Publication transition.

## Exhibition lifecycle, precision and independent visibility

[ExhibitionEditorialService](../../app/Domain/Content/ExhibitionEditorialService.php) owns Draft/Create, Edit, Publish, Unpublish, Archive, Restore and Delete. Publish transitions eligible Draft/Archived rows to Published under a row lock; it requires a structured Start except for a strictly recognized legacy row, a displayable date range and real coordinates when Map is enabled. It also checks media/Rich Text readiness. Already Published is a no-op. Unpublish sends Published to **Draft**, not a stored `unpublished` enum. Archive retains `archived_from_state`; Restore returns to the previous status only when still valid and otherwise falls back to **Draft**.

The following are presentation dimensions, **not** additional Publication states:

- **Venue and Organizer** provide independent saved Exhibition snapshots, not live public directory foreign keys. Changing a selected name or disabling an override rehydrates inherited details. Saved `show_*` flags determine public display; source choices and Stage/Edit widgets are owned by [Exhibition Editorial](../content/exhibitions.md).
- **Starts and Ends** accept a canonical `YYYY`, `YYYY-MM` or exact day. `ExhibitionDate` owns strict range validation, chronology and region-specific display.
- **Vernissage** is one optional `vernissage_at` as a full date-time or civil time-only `HH:mm`; historical `opening_text` is display fallback, not an independent time picker or an active Show-Vernissage switch.
- **Description** remains saved even when `description_enabled=false` suppresses its public narrative. The public model additionally suppresses legacy description text which merely duplicates its street address.
- **Gallery** remains stored when `gallery_enabled=false` hides it; the structured Gallery usages are omitted from current public readiness and delivery until re-enabled.
- **Map** depends on actual coordinates when enabled. Hiding an address field does not disable a separately enabled map.

The current New/Edit/Stage surfaces use the shared `JournalEntryEditorSchema` for Organizer/Venue batches, details, Help and date controls; these are not separate publication/media data stores. No map-service, concurrent editor or browser save/reopen check was executed here.

## Shared media, Carousel fallback and video controls

[JournalEntryMediaService::syncStructuredMedia()](../../app/Domain/Content/JournalEntryMediaService.php) writes Blog/Exhibition Cover and Gallery rows only for *supplied* media inputs. Media-only updates count as genuine edits. It validates available image/video and ALT, and **images need a canonical thumbnail**. Its `assertMediaReady()` does **not** explicitly require a Video Poster, while [JournalMediaRenderer](../../app/Domain/Content/JournalMediaRenderer.php) uses one when available and can otherwise render without the poster attribute. Do not copy Artwork's stricter mandatory-Poster Publish rule into the Journal without source/test evidence.

Carousel requires at least **three stored Gallery usages**. `reconcileCarouselPresentation()` changes an underfilled Carousel to **Slideshow** after a relevant media edit/removal. Storage multi-delete previews share the `carouselFallbackAfterRemoving()` predicate over all selected IDs; the actual confirmation, mutation and Audit require separate testing.

**Video controls are a tri-state per saved media usage:** [JournalEntryMedia::videoControlsOverride()](../../app/Models/JournalEntryMedia.php) returns `true` (Show), `false` (Hide) or `null` (**Inherit**). New Cover/Gallery rows default to inheritance, not an unconditional stored true. [JournalMediaRenderer::journalVideoControlsDefault()](../../app/Domain/Content/JournalMediaRenderer.php) reads the matching Journal Setting, with `default_settings_enabled` gating; when defaults are not active it falls back to native controls-on. A saved per-usage override wins over the Journal default. The Exhibition's `override_defaults_enabled` and media payload need to preserve that inheritance. Blog Cover remains image-only; Exhibition Cover and both Gallery families allow video.

Public output separately controls accessible ALT, credit/copyright metadata, visible Figcaption and Viewer affordances. Hiding a caption does not erase ALT or rights. **Render-path reconciliation (`dev@47f1b084`):** `JournalMediaRenderer::render()` skips credit/copyright resolution entirely when `showCaption` is false. It resolves the original URL only for video or an enabled Viewer; a video with Viewer enabled reuses one original URL for both inline playback and Viewer attributes. Image-only rendering without Viewer continues to use the canonical thumbnail URL. Explicit per-usage video control overrides avoid the default lookup; otherwise the renderer instance memoizes the resolved setting by typed entry identity (Blog/Exhibition and ID), not globally or by asset. These are bounded render-path savings, not a change to public eligibility, canonical ALT, rights inheritance or storage integrity. The updated JournalMediaCaptionTest contains a mock expectation for a single original URL resolution; not executed here. Blog uses its own `image_viewer_enabled`; Exhibitions can inherit the Journal default or explicitly override it. The shared [PublicImageViewer](../../app/Domain/Content/PublicImageViewer.php) provides entry-scoped image triggers; videos can be nontrigger Viewer items while keeping native inline controls. Journal navigation must not jump to a different entry or Gallery Artwork detail.

## Public reads and independent media authorization

[PublicSiteSectionController::journal()](../../app/Http/Controllers/PublicSiteSectionController.php) dispatches solely by active Journal template. The Blog list uses `BlogEditorialService::publicQuery()` and Section ID; Exhibitions use Published rows ordered by `ExhibitionChronology`. The inactive template's records remain stored but are not rendered by the other template's public list. Protected Preview may inspect Working data through its separate authenticated routes; it does not automatically publish a Draft.

[PublicMedia::isPublicAsset()](../../app/Domain/Media/PublicMedia.php) separately authorizes public originals and variants. Public structured `JournalEntryMedia` eligibility needs the published Site Section, matching active template and permitted entry state; Exhibition Gallery usages additionally require `gallery_enabled`. A saved Working reference, disabled Gallery usage or inactive template alone must not grant an anonymous media URL.

**Integrated source correction (`dev@430bcd97`):** `PublicMedia::publishedJournalRichTextReferencesAsset()` now requires `description_enabled=true`, Published Exhibition state and an active published Exhibitions Journal. A sole disabled-description reference no longer qualifies through that reader; this does not remove stored content or deny independently authorized media. [OriginalAccessTest](../../tests/Feature/Public/Media/OriginalAccessTest.php) now contains the dataset `image in a disabled Exhibition description` in `serves an image only while its complete reference is visible on the committed public website`: original and variant remain available until Commit, then guest delivery is denied while stored bytes and Working reference survive. The same test includes hidden Layout, embedded Blog, Site icon and independent shared Hero reference scenarios. **Remaining distinct policy boundary:** `JournalEntryMediaService::assertPublicReady()` still obtains stored Description via `source()` without checking `description_enabled`, so hidden Rich Text remains readiness-validated even though it no longer authorizes delivery. Do not equate reader repair with readiness relaxation. No new HTTP/database execution here.

The former Custom Page reference bug (`grid` checked instead of `layout`) has **been corrected on current `dev@a76840e2`**: [MediaReferenceQuery::componentMediaIds()](../../app/Domain/Media/MediaReferenceQuery.php) builds its area-owner map from canonical Layout components and excludes references below unpublished ancestor Layouts in the `publishedOnly` path. Keep a negative Public regression, not a current-tense claim that the source still matches retired Grid.

## Focused acceptance checks — no executions

| Scenario | Source-derived acceptance question |
| --- | --- |
| Repeat Schedule at the exact same future timestamp | Should Audit/receipt/notification repeat if the domain state did not change? |
| Commit Scheduled then advance clock | Public Blog admits due entry without automatic state/Checkpoint mutation |
| Remove last Rich Text media from Published/Scheduled Blog | State and `scheduled_at` persist; reference removal is audited; no implicit Unpublish |
| A partial-date Exhibition interval includes today | Temporal state `unknown` rather than false `current`; exact-day checks remain correct |
| Archive then Restore Exhibition with missing Map/media | Fallback to Draft rather than bypassing Public readiness |
| Carousel reduced below three by Storage deletion | Canonical fallback to Slideshow and correct selected-delete Audit |
| Video Show/Hide/Inherit on Cover/Gallery | Correct saved per-usage preference, Journal default, re-open and optional Poster behavior |
| Hidden Exhibition Gallery versus hidden Description | Hidden structured usage is denied; test Rich Text media IDs and readiness independently |
| Blog ↔ Exhibitions template switch | Inactive family persists, public list/media/route respects active type |
| Working Stage Preview versus LIVE, Media and Viewer | No Working-only public asset and no cross-entry Viewer navigation |

Tests require isolated PostgreSQL, media fixtures and actual HTTP/Livewire/browser observations. No tests, migrations, CI, upload, cutover, deployment or server-side acceptance were performed by this Docs worker.
