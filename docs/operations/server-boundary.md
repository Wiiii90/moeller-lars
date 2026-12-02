# Server and operations boundary

This repository does not own mutable host topology. [`Wiiii90/server-platform`](https://github.com/Wiiii90/server-platform) is the authoritative source for Production/Validation placement, ingress, secrets, backups, monitoring, resource limits, deployment and rollback.

This document records only the durable application/platform boundary that `moeller-lars` depends on.

## Environments

### Production

Production is the authoritative public application environment.

Requirements:

- exact immutable `moeller-lars` application image;
- PostgreSQL application database;
- persistent canonical media originals;
- HTTPS/canonical-host ingress;
- runtime secrets supplied outside Git;
- operational outbound mail transport for features such as admin password recovery;
- health monitoring and recoverable backups;
- controlled migration/deployment/rollback sequencing.

Production is not a Git checkout and application deployment is not `git pull`.

### Validation

Validation is a separate non-production release-review environment.

It may share physical infrastructure with Production only when platform isolation/resource controls preserve distinct trust boundaries. It must not share writable Production application database, authoritative media paths or application secrets.

Validation may use a deliberately restricted read-only Matomo reporting identity when required for dashboard review while browser tracking is disabled. That does not permit shared application persistence.

For a browser/product-accepted release candidate, Validation should run the exact verified `main` release image identified by Git SHA and immutable digest. Branch/SHA preview images remain useful for pre-release investigation but do not replace release-candidate qualification.

## Application-owned contract

`moeller-lars` owns:

- application source and migrations;
- Docker build/runtime interface;
- exact Git-SHA release identity embedded in the immutable image and exposed only through the anchored `/app-release.json` Apache alias with JSON/no-store response;
- `/up` application health endpoint;
- separate forward migration command and web boot refusal of pending migrations; effective configuration and PHP-actor path/cache checks;
- canonical media persistence declaration;
- `media:verify` and migration/reconciliation commands;
- application release smoke behavior (independently approved SHA through ingress, pending migrations, configuration and measured Storage quota);
- required environment-variable names, including the mail transport/sender interface;
- CI verification and GHCR image publication.

The application container listens on internal HTTP port 8080. At `dev@56b4afb8d62996478ed06f83b54951f7ce08ac46`, the production entrypoint executes explicit CLI commands after environment checks without the Apache-only schema/cache/Storage warmup; the web boot requires all migrations applied. The platform must arrange a deliberate migration step before activation and forward the exact marker through HTTPS ingress without replacing it with a platform-generated or stale value. PHP runtime paths must be readable, writable and traversable by the actual www-data actor. A missing quota may permit existing content browsing; release readiness requires the configured allowance and successful measurement. Concrete host ports, proxy/container network names and filesystem volume placement are platform details.

## Platform-owned contract

`server-platform` owns:

- VM/provider/OS lifecycle;
- firewall and SSH exposure;
- Caddy/public ingress and TLS;
- container/Compose placement;
- host paths and persistent-volume mounts;
- PostgreSQL runtime placement/credentials;
- Matomo runtime/database/networking;
- mail-server/runtime integration, SMTP endpoint/credentials/TLS and relay policy;
- secret placement;
- CPU/RAM/PID/resource limits;
- logs and retention;
- recurring offsite backups and restore orchestration;
- monitoring/alerting;
- Validation lifecycle;
- production deployment, activation, status and rollback;
- legacy runtime retirement.

Mutable operational facts should be maintained there instead of copied into this application repository and allowed to drift.

## Security expectations

The platform contract must provide, at minimum:

- HTTPS canonical ingress;
- no public database exposure;
- least-privilege runtime/deploy access;
- bounded service/resource exposure;
- secrets outside Git and image layers;
- authenticated/bounded outbound mail relay rather than an application-owned open relay;
- recoverable persistent state;
- monitoring for application/ingress/storage/backup health;
- a controlled patching/maintenance process.

Application security remains separately responsible for authentication, authorization, CSRF/session policy, MFA/account-recovery behavior, rate limiting, input/media validation and safe public/admin behavior. See [ADMIN-AUTHENTICATION.md](../admin/authentication.md).

## Persistence and recovery

Authoritative application state consists of:

- PostgreSQL editorial/domain data;
- canonical original media.

Canonical required image thumbnails/video posters and any selected or retained immutable rights artifacts are recovery-critical whenever referenced by the restored state. Preserve matching files and registry/checkpoint identity, or verify an explicitly reviewed recovery method before activation. Do not treat them as disposable caches merely because they were generated; the current application has no public-request regeneration fallback. The [release recovery contract](release.md#restore-verification) owns the application verification gate.

Recovery must attach database and media from a consistent recoverable state to an explicitly identified application release and then run the application-level verification described in [RELEASE.md](release.md).

A backup is not considered proven merely because files exist; the platform restore procedure and application integrity checks must be executable in an isolated recovery context.

## Deployment gate

A successful CI run or GHCR image publication does not authorize Production mutation.

Before Production deployment/cutover, the exact candidate must pass the project release gates, including isolated Validation/browser acceptance where required and current platform backup/rollback readiness. The source-side Contact delivery readiness checks recipient, sender and configured transport; SMTP host, port and smtp/smtps scheme/URL are checked without a network connection. A valid configuration is not real mail delivery; verify actual Contact and password-reset mail under separately approved target checks without exposing credentials, private recipient data or reset URLs. The [isolated release-image smoke](../architecture/application-runtime-boundaries.md#release-marker-location-versus-public-url) uses only owned disposable resources and cannot establish the real platform's ingress, quota, SMTP, Matomo or backup readiness.

See [RELEASE.md](release.md) and [MIGRATION-PLAN.md](../migration/plan.md).
