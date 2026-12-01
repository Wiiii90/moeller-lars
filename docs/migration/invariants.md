# Migration invariants

These invariants define the lossless, reviewable boundary between the frozen legacy source and the current Laravel/PostgreSQL application. They are migration/reconciliation rules, not a requirement to preserve legacy schema, routes or runtime behavior.

## Artwork source accounting

For every in-scope source Artwork:

- source identity/factual editorial fields are accounted for;
- target Gallery assignment/order is explicit;
- no unexplained source/target count difference is accepted;
- provenance remains evidence, never runtime fallback;
- public ordering is persisted rather than inferred from IDs/insertion order.

The current application also supports a later editorial unassigned Artwork state; that does not change imported-source reconciliation. Artist-approved Validation reassignment/addition/removal/reordering may intentionally differ from Legacy; preserve source provenance and the reviewed final outcome.

## Media and original-file integrity

Canonical originals are retained. Generated derivatives never replace authority.

Migration/reconciliation records enough evidence for source path/name provenance, target MediaAsset identity, byte size, content MIME, SHA-256 and required references.

Missing/corrupt/unsupported/ambiguous files are explicit findings. Deduplication may share one canonical original only when every intended usage remains represented.

## ALT semantics

Meaningful legacy ALT semantics are preserved where valid, but current runtime authority follows the consumer contract.

- `MediaAsset.alt_text` is canonical asset-level ALT;
- Artwork may use an explicitly supported usage override;
- structured Journal Cover/Gallery runtime uses MediaAsset ALT exclusively;
- historical Journal override columns/values may remain as compatibility evidence but do not control rendering/readiness;
- required public ALT is never manufactured from filenames/IDs.

## Rich Text media canonicalization

Canonical embedded-image identity is the `MediaAsset` ID, not a second upload or a URL. `RichTextMediaReference` recognizes both retained Markdown `media:<id>` images and current visual HTML image nodes with numeric `data-id`. `RichTextDocument::forEditor()` converts historical Markdown to visual editor content without rewriting stored content merely on open. The [Rich Text contract](../content/rich-text.md) owns current rendering and editorial behavior.

Legacy Journal inline-media runtime tokens/roles are migration evidence only.

The historical forward Journal inline-role/token canonicalization must:

- recognize only the exact reviewed legacy token form;
- resolve each token unambiguously to its canonical MediaAsset;
- abort on missing/duplicate/unresolved/orphan evidence;
- replace occurrences with the source-era central Markdown references (still readable by the current application);
- remove legacy inline Journal media rows after successful resolution;
- verify no runtime inline role/token remains;
- preserve structured Cover/Gallery usages independently.

Do not reintroduce legacy token parsing as a normal runtime fallback after migration.

## Date and ordering semantics

Legacy Gallery display order is reconciled into explicit target positions. Equal-date rows are not silently ordered by source/target ID or incidental DB order.

When authoritative ordering cannot be established, migration records an explicit reviewed/editorial exception. After import, **artist-approved persisted Validation order** is the final target even when intentionally different from historical Legacy order.

The legacy Home winner is source-era accounting (`featured_on_home`), not a runtime selector. Current protected Home can render any allowed Page type; Hero Artworks uses the configured source/ranking/display strategy independently of that marker.

## Vita/CV and Exhibition source accounting

Reviewed legacy Vita textual inventory contains exactly **31 source rows**:

- **2 Biography/CV source rows**;
- **29 Exhibition rows**.

Each source row is accounted once. Exhibition rows are not duplicated as CV content. Portrait provenance reconciles by source identity/bytes/SHA-256/MediaAsset attachment. The 2/29 counts describe the **original source**, not a required final count after approved artist additions, removals or changes.

Public CV/Vita placement is a Custom Page composition, not a dedicated runtime Site Node type.

## Exhibition address invariant

Canonical Exhibition address fields are structured:

- `location_text` = street address only;
- `postal_code` = independently editable postcode (optional);
- `city` = city;
- `country` = country (never inferred solely from a five-digit postcode).

Forward cleanup may remove only conservative obvious duplicates where `location_text` equals city, country or the already-structured city/country combination. It must not invent a street address when none is known.

Public/admin composition deduplicates Street, Postal code, City and Country rather than storing combined location prose in the street field. Postcode schema is mirrored in `public` and `committed` to maintain working/LIVE parity. Historic publication snapshots retain their original schema hashes; this forward schema change does not forge compatibility with older retained payloads.

The Blog's per-post `gallery_presentation` is likewise a forward-only,
publication-tracked field mirrored into `public.blog_posts` and
`committed.blog_posts` with default `sequence`. Older Article entries retain
an uncropped sequential gallery until the artist explicitly chooses another
presentation. No retained snapshot fingerprint is silently rewritten.

The local-only `exhibitions:normalize-addresses` command provides a read-only preview by default and an explicit `--apply` conversion for confidently parsed legacy entries. It does not invent countries, geocode automatically, change coordinates, overwrite already structured entries or silently guess ambiguous compound locations. The original legacy importer record remains the provenance source; read-only legacy validation allows either its original raw address or the explicit canonical normalized form.

## Exhibition archived-state invariant

Historical archived Exhibitions may predate `archived_from_state`.

Forward reconciliation for `state=archived` with missing previous state uses deterministic evidence:

- `published_at` present → previous state `published`;
- otherwise → `draft`.

Restoring a historical candidate toward Published still passes current public-readiness validation. If readiness fails, the record restores safely to Draft rather than becoming un-restorable or incorrectly public.

New archive operations record the exact previous Draft/Published state.

## Exhibition optional presentation features

Gallery and Map are explicit per-Exhibition presentation features.

- `gallery_enabled=false` does not delete/detach stored Journal Gallery media;
- disabled Gallery rows remain canonical reference evidence;
- ordinary public media delivery excludes disabled Gallery media;
- Cover publication remains independent of Gallery enabled state;
- `map_enabled` controls public map presentation;
- enabled Map requires valid geodata under the canonical geocoding workflow;
- legacy `map_shape` values remain in the physical schema for Publication snapshot compatibility only; map aspect ratio is no longer editable or used in active presentation;
- Map presentation is not inferred merely from Exhibition timing.

## Journal template retention invariant

A Journal may switch active template Blog ↔ Exhibitions without destructive conversion.

- BlogPost rows remain owned by the Journal while Exhibitions is active;
- Exhibition rows remain owned while Blog is active;
- switching back restores access to retained rows;
- no template change deletes or converts entries;
- media reference/deletion accounting includes both retained worlds regardless of active template;
- public rendering follows only the current supported active Journal template/lifecycle.

## Contact migration/content invariant

Contact is not a dedicated runtime Site Node/page type.

Migration preserves reviewed contact/profile data while normalizing it into:

- reusable structured Contact component in Custom Page composition;
- General-owned public email/social/global identity;
- General/runtime private delivery recipient;
- no SMTP/server secrets as migration content.

## Canonical Site Node projection

Runtime types are Gallery, Journal, Custom Page and Navigation Node. Home is a protected `SiteSection` identity (`is_home`), not a fifth type; it must render a public page, remain published and top-level, have no slug, and cannot be deleted. A Standard Gallery requires its Artwork collection; Hero Artworks Galleries do not imply an additional imported Artwork collection.

Reconciliation requires exactly one Home; one matching Standard Gallery Site Node per migrated Gallery persistence row; valid Gallery hierarchy; Custom Page placement for migrated CV/Vita; Journal Blog/Exhibitions placement/settings/ownership; structural-only Navigation Nodes where required; no standalone Contact node requirement. A component-owned editor Page is identified by its owning Custom Page's persisted component reference, not a second ownership flag. Ordinary child Pages and component-owned editor children must not be conflated when verifying hierarchy. See the [data model](../DATA-MODEL.md) for the current model.

## Custom Page and Journal integrity

Every Custom Page requires exactly one `CustomPageSetting` and valid ordered components.

Every Journal requires a supported active `JournalTemplate` and one `JournalSetting`. Retained inactive Blog/Exhibition rows remain owned and non-orphaned; current active projection/public behavior must not require destructive data conversion.

Missing required settings are not repaired at read time through silent fallback records.

## Fresh import versus protected canonical data

A clean, isolated Legacy import is a useful historical source/provenance rehearsal only with compatible source-era schema/tooling or an explicitly corrected current importer. It is **not** the required Production-content source once the artist has curated Validation. The current legacy command compatibility blockers are listed under [Validation output](#validation-output).

Once reviewed data exists in protected Validation/Production:

- it is canonical application data; protected Validation is the evolving editorial cutover candidate;
- target evolution uses forward Laravel migrations while preserving original media and editorial state;
- source importer is not rerun destructively into non-empty canonical tables;
- Legacy reconciliation is read-only except for reviewed forward migrations or explicit artist/editorial corrections;
- intentional approved Legacy-to-Validation differences remain traceable rather than classified as unexplained data loss.

At final cutover, freeze the **approved, internally consistent Validation PostgreSQL and original-media corpus**; derive an independent Production target using an explicit content/runtime sanitation matrix for sessions, secrets, users, mail/analytics configuration and test-only artifacts. Check Publication Working/LIVE, original checksums, recovery roots and exact application release compatibility, with isolated restore and rollback verification. A failed forward migration or rehearsal is a blocker, not permission to erase protected data. See [#209](https://github.com/Wiiii90/moeller-lars/issues/209).

## Historical migration self-containment

Historical migrations must preserve the schema/domain contract that existed when they were introduced.

- do not import mutable runtime constants such as current publication tracked-table/entity lists into a historical migration;
- freeze the migration's own table/entity set when that set determines `migrate:fresh` behavior;
- evolve the current schema/domain contract through a later forward migration instead of changing history indirectly through runtime code;
- comments may document deliberately asymmetric rollback behavior where restoring a superseded constraint would recreate an invalid dependency.

This rule keeps clean-database reconstruction deterministic without treating old migrations as runtime authority.

**Known current violation (not an exception to the rule):** the historical
[`2026_09_15_000001_add_restorable_publication_versions.php`](../../database/migrations/2026_09_15_000001_add_restorable_publication_versions.php)
imports `App\Domain\Publication\PublicationSnapshot` and uses the
mutable current `PublicationSnapshot::TABLES` in `up()`-time snapshot
backfill, `schemaHash()` and `snapshotHash()`. The original Publication migration froze **16** tracked tables, including `cv_entries` and `home_presentation_settings`. The current runtime constant also has **16**, but includes `custom_page_modules` and `gallery_hero_settings` instead of those retired tables. Equal counts do not establish equal schema membership. Thus this historical step still does **not** satisfy the self-containment invariant. The PostgreSQL backfill returns early only for an empty checkpoint set (or a non-PostgreSQL connection); the original bootstrap creates an initial checkpoint.
The frozen candidate's clean-chain failure has since been reported by Testing Worker 1 at the missing `committed.custom_page_modules` relation. The [schema evolution trace](../architecture/schema-evolution.md#historical-publication-migrations-and-the-mutable-backfill-dependency) owns the exact candidate and evidence boundary. Do not patch historical tables on the `docs` workstream or change snapshot/hash values by guessing. The corrected application must replay the full chain in isolation while preserving source-era checkpoint semantics before a final catalog or release is accepted.


## Legacy evidence and internal schema retirement

True legacy evidence comes from the frozen pre-Laravel source and remains subject to the cutover/legacy-retirement boundary where that evidence still protects reconciliation or recovery.

`blog_settings` is explicitly **not** legacy-source evidence. It was created by this Laravel application for the original dedicated Blog settings model. Its canonical values were later normalized into `site_sections` / `journal_settings`; runtime and Publication stopped using it as authority or fallback. A later forward migration therefore retires the obsolete table independently of legacy-site retirement.

Historical migrations continue to mention `blog_settings` because they must reconstruct the application's actual schema evolution. Do not rewrite those historical steps merely to hide a superseded internal design. The old `blog_settings -> site_sections` RESTRICT foreign key remains intentionally non-restored because recreating that obsolete coupling would invalidate canonical replacement behavior.

## Redirect and public-route reconciliation

Legacy PHP/query URLs are evidence, not blanket compatibility surface.

Current typed routes include Home `/`, Gallery/Journal/Custom `/{section-slug}`, Blog entry `/{section-slug}/{entry-id}`, Home Blog entry `/journal-entries/{entry-id}` and Artwork `/artworks/{slug}`; Group Nodes have no public Page URL. `PublicSiteSectionController` resolves numeric Blog IDs first, falls back to retained historical slugs within the selected Blog Journal, and redirects successful noncanonical requests to the numeric identity. Exhibitions use their Journal Page rather than this Blog detail route. Current routing and public eligibility remain owned by the [Public website contract](../public/site.md), not by the legacy route inventory.

No standalone Contact route is required merely because legacy content had Contact semantics.

## Validation output

The existing `php artisan legacy:validate <manifest>` command aggregates the historical manifest comparison, portrait comparison and SiteSection projection checks. Its intended scope includes source/target counts, field/order equality, same-date groups, original checksum/provenance and the legacy Home marker. Its JSON result contains source/target counts and errors, not an HTTP/browser crawl or a complete reconciliation of reviewed artist exceptions.

**Current tooling compatibility blockers (source checked at `dev@a4c3d7742177f2aa24fd35300f864eda392b7855`; not executed):**

- [CV retirement migration](../../database/migrations/2026_09_16_235901_finalize_legacy_cv_retirement.php) drops `public.cv_entries` and `committed.cv_entries` after converting applicable historical CV lists. Yet [LegacyMigrationValidator](../../app/Domain/Migration/LegacyMigrationValidator.php) queries `cv_entries` directly; [LegacyProfileTargetResolver](../../app/Domain/Migration/LegacyProfileTargetResolver.php) resolves portrait ownership via the retained `CvEntry` model/table. [LegacyPublicCvImporter](../../app/Domain/Migration/LegacyPublicCvImporter.php) also requires that retired table and updates obsolete `vita`/`exhibitions` SiteSection types. On a schema with retirement applied, these paths cannot be treated as compatible current-schema import/validation.
- [SiteSectionMigrationValidator](../../app/Domain/Migration/SiteSectionMigrationValidator.php) still reads the removed `SiteSection::UNIQUE_TYPES` constant twice. It also requires an ArtworkCategory for every Gallery and a Gallery-only parent with at most one hierarchy level, conflicting with Hero Artworks and the current typed hierarchy. The current [SiteSection model](../../app/Models/SiteSection.php) and [SiteSectionType](../../app/Domain/Content/SiteSectionType.php) own the actual structure.
- The manifest validator compares each migrated Gallery's original `show_on_home` to **every** Hero configuration and enforces exact source-era fields, positions and batch counts. That is historical replay comparison, not approval of independent Hero choices or subsequent artist-curated changes. Its `home` output compares the historical marker, not the rendered root.

Before depending on a current-schema Legacy replay/validator result for a cutover gate, the Dev/Testing owners must reconcile the obsolete commands against the actual schema and verify in an isolated compatible database. Do not revive removed tables, constants or parallel runtime stores simply to make the old command pass. No observed SQL/PHP error or repaired implementation is claimed here.

For the approved Validation-derived target, retain source accounting and explicitly reviewed source-to-final deltas; no unexplained discrepancy is silently normalized. The source-era exact equality check is neither sufficient nor an appropriate automatic rejection of approved edits. The [migration plan](plan.md) and [#209](https://github.com/Wiiii90/moeller-lars/issues/209) own the independent target reconciliation gate.

## Acceptance boundary

Migration provenance **and** approved Validation-to-Production reconciliation are necessary but not sufficient. Independent gates remain exact application identity, v0.4/v0.5-specific browser/product acceptance, editorial approval and platform backup/restore/rollback readiness.

## Explicit exclusions

Never migrated as runtime authorities:

- legacy authentication/users/sessions/passwords;
- DB/mail/API credentials or server secrets;
- legacy SQL/table/admin/upload/parser/debug implementation;
- workshop/development tooling outside approved artist-site target.

Secrets/private dumps/authoritative private media must not appear in Git, migration reports or screenshots.

## Artist-curated Validation protection (current source boundary)

The earlier forward migration source review for rights artifacts, Gallery settings and Global Public Appearance was pinned to `dev@434975e1bd09`. The site identity, route, Rich Text reference and historical Publication-backfill corrections above were source-checked at `dev@280b3e4bee1a42f1f2075f4106b8b71293e38070`; **no migration was run** in either documentation review. Local synthetic data are not a substitute for the artist's curated Validation content. Validation may hold cutover-relevant originals, editorial fields and Publication history: no reset, recreation, test seed, destructive backfill or migration execution without a separately approved deployment/cutover plan and verified backups. A physical `pg_catalog` audit is to run only against a distinct freshly migrated disposable PostgreSQL database. This clarifies the existing cutover invariant; it is not a new permission to operate on Validation.

