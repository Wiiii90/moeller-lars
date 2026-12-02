# Application build, runtime boot and deployment boundaries

**Current source cross-check:** `dev@d370bd4a34d3d98d17019ee8f37b0aac540f83f0` (1 December 2026), read-only: [`Dockerfile`](../../Dockerfile), [`docker/production-entrypoint.sh`](../../docker/production-entrypoint.sh), [`docker/apache-vhost.conf`](../../docker/apache-vhost.conf), [`compose.yaml`](../../compose.yaml), [`scripts/release-smoke.sh`](../../scripts/release-smoke.sh), [`config/analytics.php`](../../config/analytics.php), [`config/media.php`](../../config/media.php) and the rights/Publication source. The normative [Release contract](../operations/release.md) and [Server boundary](../operations/server-boundary.md) own deployment, rollout, recovery and host configuration. The actual Production/Validation ingress/topology resides outside this application repository and cannot be reconstructed from a Dockerfile.

**This workstream performed no image build, container launch, migration, HTTP request, native test, GitHub Action, disk cleanup or deployment.** Source presence and authored tests are not release approval.

## Build, image, persistent state and deliberate migration

| Boundary | Current repository source | What it does / what it does not prove |
| --- | --- | --- |
| **Frontend** | `Dockerfile`: Node 22 Bookworm frontend stage | `npm ci --ignore-scripts` and `npm run build` produce Vite assets and the generated Analytics map view for later PHP image stages; no build was executed here |
| **PHP base / tools** | `php:8.3-apache-bookworm`, PHP extensions and OS packages | Enables Apache on port **8080**, `pdo_pgsql`, GD, X-Sendfile, intl/zip/opcache, libvips/FFmpeg/FFprobe and ExifTool 13.55; the pinned CPAN SHA/Version/DataMining checks occur at **build** time, not per request |
| **Dependencies and application** | Composer 2 in `dependencies`/`application` stages | Installs without Dev packages and invokes optimized Composer autoload/scripts only after candidate source is copied; package install success is unproven here |
| **Release image** | `runtime`, default `release` stage | Copies app/vendor/patched Filament client assets/Vite output and creates `APP_RELEASE_SHA`, OCI revision label and **`/app-release.json` inside the container filesystem** |
| **Production entrypoint** | `docker/production-entrypoint.sh` | Validates runtime configuration, writable private paths, caches Laravel via `php artisan optimize`, refreshes the Storage capacity snapshot and finally executes `apache2-foreground`; it does **not** run migrations automatically |
| **HTTP/private media** | `docker/apache-vhost.conf` and controller/Domain guards | Apache serves the Laravel `public/` document root and permits its configured private X-Sendfile path; only authorized Admin/Preview/Public controllers may nominate file responses. Existence of Apache X-Sendfile does not confer public access |
| **Health and smoke** | Docker HEALTHCHECK / `scripts/release-smoke.sh` | The container checks `GET /up`. The optional smoke script additionally runs `php artisan migrate:status` and HTTP GET `/up` / `/`. None proves media integrity, LIVE/Working parity, SMTP, History, CSP/TDM, API/session or browser acceptance |
| **Local browser Preview** | `Dockerfile` `local-preview`, `compose.yaml` | A distinct image/Compose profile exposing **127.0.0.1:8001**, with persistent PostgreSQL + private-media mounts; **its boot DOES run `artisan migrate --force`** and capacity measurement on the existing local database |

**Persistent local database warning:** The Compose database name `moeller_lars_testing` is a **historically retained name**, not a disposable PHPUnit or Docs target. The external `moeller-lars_postgres_data` volume and the local Preview media directory are persistent. Do not run `migrate:fresh`, `db:wipe`, destructive tests or schema recreation on that local Preview/artist-curated Validation data. For schema verification use a separately authorized **demonstrably isolated disposable PostgreSQL instance**.

The `.dockerignore` keeps sensitive local environment files, private originals and unrelated development material out of normal build context. Actual secrets, persistent original files, backup/restore roots, HTTPS ingress and cache retention belong to the separately operated platform. A built image alone does not establish a deployed SHA or final secure runtime.

## Deployment view: application contract versus platform placement

This deployment view uses the integrated application source `dev@430bcd9746a253ce75b577a668c4508b81aed6f8`. The [Dockerfile](../../Dockerfile), [Compose file](../../compose.yaml), Apache configuration and production entrypoint are unchanged from the earlier inspected runtime source. It separates the **declared local Preview topology** from the **required deployed Release interface**. It does not assert actual server names, container network placement, running worker count or enabled integrations.

```mermaid
flowchart TB
    subgraph Local["Local workstation — declared Preview profile"]
        LB["Local browser"]
        LP["Preview container<br/>127.0.0.1:8001 to HTTP 8080<br/>Boot: forward migration and capacity measurement"]
        LW["Optional media-rights queue worker<br/>Same Preview image"]
        LD[("Persistent PostgreSQL 17 volume")]
        LF[("Persistent private-media mount")]
        LB -->|HTTP| LP
        LP -->|SQL| LD
        LP -->|Private files| LF
        LW -->|Database queue| LD
        LW -->|Rights preparation| LF
    end
    subgraph Release["Deployed Release — required platform contract"]
        User["Public or authenticated browser"]
        Edge["Platform-managed HTTPS ingress"]
        App["Exact immutable release image<br/>Apache/PHP HTTP 8080<br/>Boot does not migrate"]
        Worker["Optional separately operated rights worker"]
        DB[("Environment-specific PostgreSQL")]
        Media[("Environment-specific private media")]
        Operator["Authorized release / recovery operator"]
        User -->|HTTPS| Edge
        Edge -->|HTTP| App
        App -->|SQL| DB
        App -->|Authorized file access| Media
        Worker -. "When configured: database queue" .-> DB
        Worker -. "When configured: preparation" .-> Media
        Operator -->|"Explicit forward migration; verify SHA and digest"| App
        Operator -->|"Matching backup / isolated recovery verification"| DB
        Operator -->|"Matching backup / original-byte verification"| Media
    end
```

Validation and Production are distinct environment instances of the Release contract; they must not share writable authoritative application persistence. Their actual topology, secrets, monitoring, retention and backup orchestration belong to the [server boundary](../operations/server-boundary.md). Neither the Preview diagram nor the Release interface is a license to run a database command against artist data. See the [system container view](../ARCHITECTURE.md#container-view-c4-level-2) for the corresponding logical runtime boundaries.

## Production fail-closed boot and feature-flag mismatch

The [production entrypoint](../../docker/production-entrypoint.sh) requires nonempty `APP_KEY`/`APP_URL`/PostgreSQL connection credentials, `APP_ENV=production`, an **HTTPS** `APP_URL`, `DB_CONNECTION=pgsql`, `SESSION_SECURE_COOKIE=true` and `MEDIA_DISK=local`. Missing/wrong required configuration exits **78**, while unavailable/unwritable Laravel framework/log/private-media/cache paths exit **73**. Those exits precede launching Apache. A successful entrypoint only establishes these particular checks, not that migrations/SMTP/CSP/rights have been accepted.

### Matomo boot validation versus current feature flags

[`config/analytics.php`](../../config/analytics.php) and the [env example](../../.env.example) separate `MATOMO_TRACKING_ENABLED` (browser tracking) and `MATOMO_REPORTING_ENABLED` (server-side reports), with legacy `MATOMO_ENABLED` as a fallback. **The Production entrypoint still validates `MATOMO_BASE_URL` and `MATOMO_SITE_ID` only when the legacy `MATOMO_ENABLED=true` is set.** Enabling the current tracking flag alone therefore does **not** trigger that boot-time Matomo prerequisite check.

The [HTTP SecurityHeaders](../../app/Http/Middleware/SecurityHeaders.php) additionally checks `analytics.matomo.tracking_enabled` and refuses an invalid/non-HTTPS Matomo origin while constructing the Public CSP, but that is **later than boot**, and a missing Site ID may follow another separate path. A response-time configuration exception is especially important for POST requests that have already persisted a Contact message. The [Public Security architecture](public-security-privacy-boundaries.md#2-response-headers-strict-public-csp-and-protected-preview) owns that request failure boundary.

**Unexecuted negative config case:** build and boot a disposable candidate with `MATOMO_TRACKING_ENABLED=true`, `MATOMO_ENABLED` unset and invalid/missing Matomo Base URL/Site ID; observe boot exit, public HTTP/CSP behavior, logs and safe rollback. The two flags and the legacy fallback need a single Dev-owned configuration decision, not an extra hidden Docs default.

### Release marker location versus public URL

`Dockerfile` writes a JSON `{"git_sha":"..."}` to **`/app-release.json` in the container filesystem**, while the Apache DocumentRoot is **`/var/www/html/public`**. `routes/web.php` does **not** explicitly declare a public `GET /app-release.json`. The normative [Release checks](../operations/release.md#validation-checks) nevertheless call for fetching that URL during release qualification.

This is a **source-level visibility discrepancy**: the file exists in the candidate image if that build step runs, but the reviewed application routes/DocumentRoot do not themselves expose the requested URL. A separately managed reverse proxy or platform mapping may provide it; no installed ingress rule was inspected here. Test the public route with a candidate SHA/digest in an isolated deployment and compare the actual returned 40-character Git SHA. A 404 calls for a canonical operator/platform route decision, not an unreviewed duplicate app endpoint.

## Rights metadata writer: offline, not an HTTP media owner

[`MediaIptcXmpWriter`](../../app/Domain/Media/MediaIptcXmpWriter.php) is the **one** controlled offline image-copy writer. It stages a **new** JPG/PNG/WebP source or thumbnail rights-bearing copy, never rewrites archived originals, existing canonical thumbnails, or a public request's bytes in place. It validates candidate source MIME/length/SHA, ExifTool release **12.67 or newer**, required XMP/PLUS DataMining fields, staged metadata readback and ICC-profile preservation; separate real-image tests remain necessary for pixel equivalence, private metadata and supported file-type safety.

The [PHP base Dockerfile](../../Dockerfile) pins **ExifTool 13.55** from a CPAN tarball by SHA-256, verifies `exiftool -ver` and `DataMining` write availability as part of the build. Neither the declared ARG checksum nor an authored [MediaIptcXmpWriterRuntimeTest](../../tests/Integration/Media/MediaIptcXmpWriterRuntimeTest.php) is an executed successful image-build/runtime test. The external executable path is selected by `MEDIA_EXIFTOOL_BINARY`.

[`MediaRightsWorkingPreparation`](../../app/Domain/Media/MediaRightsWorkingPreparation.php) performs explicitly enabled offline preparation under the Publication advisory lock. [`MediaRightsArtifactService`](../../app/Domain/Media/MediaRightsArtifactService.php) uses immutable content-derived revision IDs, a private staging path and a verified registry entry; separate preparation may be queued on the dedicated database-backed **`media-rights`** worker after eligible edits/ingests. Compose declares a separate worker sharing the local persistent Preview DB and private media mount. Its source presence is **not** evidence that the worker is running on any server, or that a prepared artifact is selected for public delivery.

**Two separate opt-in gates default false:** `MEDIA_RIGHTS_PREPARATION_ENABLED` enables preparation; `MEDIA_RIGHTS_DELIVERY_ENABLED` authorizes delivery only after checkpoint selection and explicit migration/HTTP validation. [`PublicMediaController`](../../app/Http/Controllers/PublicMediaController.php) never invokes the offline writer. It can only read a previously prepared and appropriately selected immutable revision. The source copy preflight still has a possible concurrency interval between hash verification and copying; do not claim a filesystem-atomic lock from a successful readback alone.

The [Rights and Privacy contract](../public/rights-privacy.md#b-rights-metadata-across-storage-public-files-and-seo) owns the actual author/rights fields, disclosure, public artifact integrity and explicit rollout, not this container trace. A rendered TDM/rights tag is not a universal technical ban on copying publicly available images.

## Local Preview and deployed Release are different operational subjects

Local Preview reuses the `application` build stage and a profile-specific PostgreSQL connection. Its automatic `migrate --force`, `optimize:clear` and capacity measurement are intentional **only for that dedicated persistent local environment**. The media-rights worker uses the same Preview image but runs a separate `queue:work database --queue=media-rights` command with its own retry/timeout options and disabled healthcheck. No user request here authorized booting that persistent stack or consuming its database.

Production Release instead separates schema migration from boot: an authorized deployment must apply/verify its forward migration plan independently, then validate schema parity, application SHA/image digest and readiness. Neither a green `/up` nor the presence of original filenames in a container establishes a complete Publication/History or physical-media integrity check.

Only the operator's separately approved cutover/rollback procedure may promote artist-curated Validation content to Production. No Runtime Docs rewrite should implement infrastructure hosts, update secrets, alter live mounts, run GitHub Actions or treat an older database import as authority over later artist edits.

## Isolation and acceptance checklist

- **Build identity:** verify the actual immutable Git SHA, OCI digest/label, Vite/Filament assets and runtime response attribution; investigate public `/app-release.json` separately.
- **Boot/config:** dry-run required environment validations including invalid `MATOMO_TRACKING_ENABLED`, legacy fallback, secure cookies, media mount permissions, DB credentials and failed capacity refresh without conflating them with migration readiness.
- **Schema:** run forward migrations and `migrate:status` only in a freshly isolated disposable PostgreSQL, including current [16-table Publication parity](schema-evolution.md#current-16-table-workinglive-set), History View, rights selection, Artwork Description and time-only Vernissage.
- **HTTP/media:** test Admin/Preview/Public authorization, actual Apache X-Sendfile media bytes/Range, CSP/TDM headers, robots/sitemap, Home public gate and required canonical previews; do not assume public variant regeneration.
- **Offline rights:** test pinned ExifTool version/digest in both intended images, image metadata/ICC/decoded pixel equivalence, private staging cleanup, worker queue and optional public-rights revision identity only after explicit feature rollout approval.
- **Data/recovery:** verify protected artist-curated Working/LIVE snapshots, original hashes, rights/history cleanup, mail delivery, Matomo privacy/consent decisions, backups, restore and rollback in the actual separate platform context.

These are **future release gates**, not tasks executed by Docs. The current [Architecture evidence index](README.md) classifies static evidence versus operational acceptance; neither this document nor a source-only negative test substitutes for a real deployment decision.
