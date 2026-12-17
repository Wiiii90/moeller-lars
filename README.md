# Lars Möller — artist website

[![Verify and build release image](https://github.com/Wiiii90/moeller-lars/actions/workflows/release.yml/badge.svg)](https://github.com/Wiiii90/moeller-lars/actions/workflows/release.yml)

Laravel application for the rebuilt Lars Möller artist website and its artist-facing administration.

The public site keeps the artist's established visual language and content presentation while replacing the legacy PHP/MySQL application, administration, security model, analytics integration, migration tooling, and release process.

## Stack

- PHP 8.3+ and Laravel 13
- Filament 5 for `/admin`
- Blade, Vite, custom CSS and targeted JavaScript for the public site
- PostgreSQL
- Pest, Playwright, PHPStan, Pint and Node's test runner
- self-hosted Matomo Community/Core for human analytics
- OCI/Docker release images published to GHCR

## Repository scope

This repository owns the application: source code, database migrations, tests, public/admin UI, media rules, migration/reconciliation tooling, Docker image contract and CI.

Production and Validation infrastructure are intentionally separate. Host configuration, ingress, runtime placement, secrets, backups, monitoring, deployment and rollback are owned by [`Wiiii90/server-platform`](https://github.com/Wiiii90/server-platform).

No production credentials, database dumps or authoritative production media belong in this repository.

## Local development

The normal local Compose stack provides the CLI/development application container and the one persistent PostgreSQL database reused by local browser preview work.

```sh
docker compose up -d --build
docker compose exec app composer install --no-interaction
docker compose exec app npm ci --ignore-scripts
```

Run only relevant non-destructive local checks:

```sh
docker compose exec app composer analyse
docker compose exec app vendor/bin/pint --test
docker compose exec app npm run test:js
docker compose exec app npm run build
```

Local Feature/Pest runs and destructive database reset/rollback commands are intentionally fail-closed before database destruction. The full Pest suite may run only in a positively verified disposable database and filesystem environment (including the configured GitHub Actions environment when separately authorized). Dedicated PostgreSQL concurrency scenarios use isolated local runners; see [tests/README.md](tests/README.md).

Stop the local stack without discarding its database container:

```sh
docker compose stop
```

Browser-polish/reconciliation uses the `local-preview` target in the root [`Dockerfile`](Dockerfile) through the opt-in Compose `preview` service. On Windows, the canonical local rebuild command from any PowerShell location is `& 'P:\moeller-lars\scripts\local-preview.ps1'`. The preview and production image share one build graph, so frontend/runtime stages are not rebuilt through a second Dockerfile. Branch/review rules are owned by [AGENTS.md](AGENTS.md); the browser-reconciliation loop is summarized in [Admin: browser-review.md](docs/admin/browser-review.md); CI, release-image and Validation contracts are owned by [release contract](docs/operations/release.md).

For the maintenance branch, run `& 'P:\moeller-lars\scripts\local-preview-hotfix.ps1'`. It synchronizes `hotfix/v0.4.2` and serves [Hotfix Preview](http://127.0.0.1:8002) with its own PostgreSQL and media volumes. Dev remains on [port 8001](http://127.0.0.1:8001) with its existing data. The first Hotfix startup is empty; if you need an Admin account there, use `docker exec -it moeller-lars-local-hotfix-web php artisan admin:provision` after the launcher reports healthy. Do not reset the Dev database or copy it into Hotfix to switch previews.

## Site structure

The editable public site is modeled as typed site nodes:

- **Gallery** — Standard artwork collection or Hero Artworks template
- **Journal** — Blog or Exhibitions; switching the active template retains the inactive entries
- **Custom Page** — structured components, including CV/Vita and Contact composition
- **Group Node** — navigation-only grouping

Home is the protected root Page at `/` (`is_home`), using one of the three native content types, not a separate type or presentation store. Embedded Gallery and Journal components reference real owned Pages. See the [data model](docs/DATA-MODEL.md#site-structure) for the canonical type/template relationships.

The domain types, public routing, admin destinations and navigation projection have separate owners; persistence details do not define application behavior.

## Admin development and review

The artist admin is browser-reviewed as an editorial product, not accepted merely because a page boots or CI is green.

Start with:

- [AGENTS.md](AGENTS.md) — direct-`dev` workflow and central technology rules
- [Admin: ui.md](docs/admin/ui.md) — canonical admin workspace, interaction and shared visual grammar
- [Admin: responsive.md](docs/admin/responsive.md) — responsive composition
- [Admin: authentication.md](docs/admin/authentication.md) — `/admin` access, optional TOTP MFA/recovery codes, password reset and mail boundary
- [Admin: browser-review.md](docs/admin/browser-review.md) — direct-`dev` browser workflow, shared Visual Stage ownership and local preview loop

Application implementation happens on `dev`; dedicated Testing, Docs and Refactor workstreams use their own branches and reviewed selective transfers. CI/Actions, native final qualification and release require separate authorization.

## Releases

See the [Changelog](CHANGELOG.md) for versioned release notes and artist-facing announcements.

Daily integration happens on `dev`. Once a coherent browser/product milestone is accepted, the exact accepted `dev` head is promoted to protected `main` through the normal integration/release gates. `main` is the canonical source for release-image publication and release-candidate Validation; branch/SHA preview images remain pre-release evidence only. See [release contract](docs/operations/release.md) for the canonical CI, image publication and Validation contract.

A green CI run, a local browser candidate, a published preview image or a successful Validation deployment does not itself authorize a Production deployment.

## Documentation

Start with [docs/README.md](docs/README.md). It separates current application contracts from migration and technical evidence.

## Security

Never commit secrets or private production data. Use environment/platform secret storage for credentials and tokens. The admin authentication, MFA and password-recovery contract is documented in [Admin: authentication.md](docs/admin/authentication.md). Report security-sensitive findings according to [SECURITY.md](SECURITY.md), not through public issues containing exploit details or secret material.

## License and contributions

The repository is publicly readable but is currently **proprietary / source-visible**, not open source. No open-source license is granted at this time.

External code contributions and pull requests are not currently accepted. See [CONTRIBUTING.md](CONTRIBUTING.md). This policy can be changed later before external contributions are accepted.
