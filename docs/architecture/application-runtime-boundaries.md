# Application build, runtime boot and deployment boundaries

**Current source cross-check:** `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46` (2 December 2026), read-only: [`Dockerfile`](../../Dockerfile), [`docker/production-entrypoint.sh`](../../docker/production-entrypoint.sh), [`docker/apache-vhost.conf`](../../docker/apache-vhost.conf), [`compose.yaml`](../../compose.yaml), [`scripts/release-smoke.sh`](../../scripts/release-smoke.sh), [`config/analytics.php`](../../config/analytics.php), [`config/media.php`](../../config/media.php) and the rights/Publication source. The normative [Release contract](../operations/release.md) and [Server boundary](../operations/server-boundary.md) own deployment, rollout, recovery and host configuration. The actual Production/Validation ingress/topology resides outside this application repository and cannot be reconstructed from a Dockerfile.

**This workstream performed no image build, container launch, migration, HTTP request, native test, GitHub Action, disk cleanup or deployment.** Source presence and authored tests are not release approval.

## Build, image, persistent state and deliberate migration

| Boundary | Current repository source | What it does / what it does not prove |
| --- | --- | --- |
| **Frontend** | `Dockerfile`: Node 22 Bookworm frontend stage | `npm ci --ignore-scripts` and `npm run build` produce Vite assets and the generated Analytics map view for later PHP image stages; no build was executed here |
| **PHP base / tools** | `php:8.3-apache-bookworm`, PHP extensions and OS packages | Enables Apache on port **8080**, `pdo_pgsql`, GD, X-Sendfile, intl/zip/opcache, libvips/FFmpeg/FFprobe and ExifTool 13.55; the pinned CPAN SHA/Version/DataMining checks occur at **build** time, not per request |
| **Dependencies and application** | Composer 2 in `dependencies`/`application` stages | Installs without Dev packages and invokes optimized Composer autoload/scripts only after candidate source is copied; package install success is unproven here |
| **Release image** | `runtime`, default `release` stage | Copies app/vendor/patched Filament client assets/Vite output and creates `APP_RELEASE_SHA`, OCI revision label and **`/app-release.json` inside the container filesystem** |
| **Production entrypoint** | `docker/production-entrypoint.sh` | Validates required environment; separate CLI command bypasses web readiness. Apache boot checks writable/readable/traversable paths as www-data, clears config, checks effective integration configuration, rejects pending migrations, runs each cache command and measures Storage capacity before starting Apache; it never runs migrations automatically |
| **HTTP/private media** | `docker/apache-vhost.conf` and controller/Domain guards | Apache serves the Laravel `public/` document root and permits its configured private X-Sendfile path; only authorized Admin/Preview/Public controllers may nominate file responses. Existence of Apache X-Sendfile does not confer public access |
| **Health and smoke** | Docker HEALTHCHECK / `scripts/release-smoke.sh` | The container checks `GET /up`. Release smoke requires no pending migrations, valid enabled config and measured/configured quota as the web actor, exact marker SHA and HTTP 200 `/up` and `/`. The isolated production-image smoke additionally exercises negative boot and the separate forward migration command. None proves actual ingress, media/history parity, SMTP or browser acceptance |
| **Local browser Preview** | `Dockerfile` `local-preview`, `compose.yaml` | A distinct image/Compose profile exposing **127.0.0.1:8001**, with persistent PostgreSQL + private-media mounts; **its boot DOES run `artisan migrate --force`** and capacity measurement on the existing local database |

**Persistent local database warning:** The Compose database name `moeller_lars_testing` is a **historically retained name**, not a disposable PHPUnit or Docs target. The external `moeller-lars_postgres_data` volume and the local Preview media directory are persistent. Do not run `migrate:fresh`, `db:wipe`, destructive tests or schema recreation on that local Preview/artist-curated Validation data. For schema verification use a separately authorized **demonstrably isolated disposable PostgreSQL instance**.

The `.dockerignore` keeps sensitive local environment files, private originals and unrelated development material out of normal build context. Actual secrets, persistent original files, backup/restore roots, HTTPS ingress and cache retention belong to the separately operated platform. A built image alone does not establish a deployed SHA or final secure runtime.

## Deployment view: application contract versus platform placement

This deployment view uses the integrated application source `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46`. The [Dockerfile](../../Dockerfile), Apache configuration and production entrypoint include the integrated boot/marker fixes; the [Compose file](../../compose.yaml) still defines the separate local Preview profile. It separates the **declared local Preview topology** from the **required deployed Release interface**. It does not assert actual server names, container network placement, running worker count or enabled integrations.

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
        App["Exact immutable release image<br/>Apache/PHP HTTP 8080<br/>Boot checks schema; does not migrate"]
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

The earlier mismatch is corrected at `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46`. The [entrypoint](../../docker/production-entrypoint.sh) first requires nonempty APP_KEY/APP_URL/DB credentials, production mode, HTTPS URL, PostgreSQL, secure cookies and local media disk (exit 78 for invalid required configuration). A separate CLI command then executes without web-only cache/Storage checks. For Apache boot, the actual PHP actor must have read/write/traverse permissions for framework, log, private-media and bootstrap-cache paths (exit 73 on failure); root-only permission tests are insufficient.

```mermaid
flowchart TD
    Start["Required production environment"] --> Valid{"Valid?"}
    Valid -->|No| Fail78["Exit 78"]
    Valid -->|Yes| CLI{"Apache foreground?"}
    CLI -->|No| Command["Execute explicit CLI command<br/>e.g. authorized forward migration"]
    CLI -->|Yes| Perm{"Runtime paths usable as www-data?"}
    Perm -->|No| Fail73["Exit 73"]
    Perm -->|Yes| Config["Clear config; runtime:check-config"]
    Config -->|Invalid| Fail78
    Config -->|Valid| Schema["migrate:status --pending=1"]
    Schema -->|Failure or pending| Stop["Abort before Apache"]
    Schema -->|All applied| Cache["config, event, route and view caches"]
    Cache -->|Failure| Stop
    Cache -->|Success| Capacity["media:measure-capacity"]
    Capacity -->|Success| Apache["Start Apache on 8080"]
    Capacity -->|Error| Stop
```

All commands in the Apache path execute as the PHP actor. Individual cache commands propagate errors; the old aggregate optimize path is superseded. The normal Storage measurement permits unconfigured allowance so existing content can be browsed; new upload admission fails closed and the separate release smoke requires a valid quota and successful measurement. The boot path is not a migration or a real service connectivity test.

### Matomo boot validation versus current feature flags

[CheckRuntimeConfiguration](../../app/Console/Commands/CheckRuntimeConfiguration.php) uses the same [MatomoConfiguration](../../app/Domain/Analytics/MatomoConfiguration.php) as HTTP. Tracking is effective only when requested and `MATOMO_TRACKING_WITHOUT_CONSENT_APPROVED=true`; reporting is independent (legacy enable remains a fallback for request flags). Unapproved tracking is disabled, not an invalid enabled configuration. Effective enabled integrations require a validated endpoint and positive site ID; tracking uses HTTPS, Production endpoint requires HTTPS, and reporting additionally validates token, timeout and cache/stale durations. Errors identify the configuration key, not its value. No network request is made. Invalid enabled configuration prevents normal Apache startup (exit 78). HTTP additionally omits invalid optional tracking settings instead of throwing after a response-side effect; see the [security boundary](public-security-privacy-boundaries.md) and [analytics contract](../operations/analytics.md). The old legacy-flag-only check is historical, not an open source defect.

### Release marker location versus public URL

The release [Dockerfile](../../Dockerfile) requires a full lowercase 40-hex APP_GIT_SHA, labels the image, and writes immutable mode-0444 `/app-release.json`. [Apache](../../docker/apache-vhost.conf) now serves exactly that path via anchored AliasMatch, JSON content type and no-store header; it exposes neither the filesystem root nor private files. The [release smoke](../../scripts/release-smoke.sh) compares a bounded HTTP 200 JSON response containing exactly the approved git_sha, rather than trusting a self-reported candidate. The [runtime image smoke](../../scripts/smoke-release-image.sh) verifies the image label, internal isolated PostgreSQL 17 tmpfs and effective Laravel/PDO identity before migration, refusal to boot with pending migrations, the separate migration CLI, negative enabled Matomo cases and positive unapproved tracking-disabled Apache boot. It checks marker/cache header and readiness, then removes only its owned containers/network. It has no host binds, published ports or persistent volumes. The actual ingress, TLS, immutable digest, artist-data recovery and remote service readiness are still separate acceptance evidence. The earlier marker exposure discrepancy is corrected in source; no new image/HTTP run by Docs.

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

- **Build identity:** verify the actual immutable Git SHA, OCI digest/label, Vite/Filament assets and runtime response attribution; verify the exact marker through the real intended ingress separately.
- **Boot/config:** verify required environment validation, unapproved versus invalid enabled Matomo configuration, secure cookies, actual PHP-actor path permissions, pending-migration refusal and configured/measurable Storage readiness with the isolated runtime smoke.
- **Schema:** run forward migrations and `migrate:status` only in a freshly isolated disposable PostgreSQL, including current [16-table Publication parity](schema-evolution.md#current-16-table-workinglive-set), History View, rights selection, Artwork Description and time-only Vernissage.
- **HTTP/media:** test Admin/Preview/Public authorization, actual Apache X-Sendfile media bytes/Range, CSP/TDM headers, robots/sitemap, Home public gate and required canonical previews; do not assume public variant regeneration.
- **Offline rights:** test pinned ExifTool version/digest in both intended images, image metadata/ICC/decoded pixel equivalence, private staging cleanup, worker queue and optional public-rights revision identity only after explicit feature rollout approval.
- **Data/recovery:** verify protected artist-curated Working/LIVE snapshots, original hashes, rights/history cleanup, mail delivery, Matomo privacy/consent decisions, backups, restore and rollback in the actual separate platform context.

These are **future release gates**, not tasks executed by Docs. The current [Architecture evidence index](README.md) classifies static evidence versus operational acceptance; neither this document nor a source-only negative test substitutes for a real deployment decision.
