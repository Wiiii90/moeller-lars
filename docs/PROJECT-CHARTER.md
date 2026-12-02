# Project charter

## Product goal

`moeller-lars` is the secure, maintainable replacement application for the Lars Möller artist website and its artist-facing administration.

The public site preserves the artist's established visual language/content while replacing the legacy application's security model, administration, persistence, analytics integration, migration tooling and release process.

## Public contract

Non-negotiable principles:

- preserve approved public content, artwork presentation and meaningful information architecture;
- preserve the site's recognisable artistic visual language rather than redesigning it into a generic portfolio/CMS theme;
- use clean path-based canonical URLs;
- keep HTTPS canonical and do not expose debug/admin/development surfaces publicly;
- preserve meaningful Artwork ordering and media/ALT semantics through explicit canonical data;
- keep the Artwork viewer reliable across desktop/mobile/touch/keyboard interaction;
- treat broken/unsafe legacy behavior as a defect, not compatibility requirement;
- require browser/editorial acceptance in addition to automated route/data checks before Production cutover.

## Site structure

The editable site uses four native node types:

- **Gallery** — Standard or Hero Artworks
- **Journal** — Blog or Exhibitions
- **Custom Page**
- **Group Node** — navigation only

Home is the protected published root Page (`is_home`) at `/`, using Gallery, Journal or Custom Page; it is not an independent node type. Embedded Gallery and Journal components reference actual owned Pages rather than creating duplicate content stores. See the [Data model](DATA-MODEL.md#site-structure).

CV/Vita is structured Custom Page/CV content. Contact is a reusable structured component, not a standalone Contact node/admin destination.

Journal template switching is non-destructive: inactive Blog/Exhibition rows remain retained and become available again when the template is switched back.

Historical persistence names may remain where renaming adds migration risk, but do not define artist-facing domain language.

## Artist administration

`/admin` is a purpose-built authenticated editorial application, not a general-purpose builder or generic SaaS dashboard.

Canonical responsibilities:

1. **Dashboard** — concise real overview, not Pages/Gallery duplication.
2. **Pages** — typed site structure, hierarchy, ordering, navigation and publication.
3. **Home** — protected root Page using its native Gallery, Journal or Custom Page editor; no separate Home store.
4. **Gallery / Artworks** — visual artwork workspace, metadata/media/publication/order/assignment.
5. **Journals** — Blog/Exhibitions workspaces and settings.
6. **Custom Pages** — safe structured composition including CV/Vita and reusable Contact.
7. **Storage** — canonical reusable MediaAsset library plus artist-facing whole-site allowance/usage across media, generated variants and logical persistent application data; not host-wide infrastructure or raw PostgreSQL physical footprint.
8. **General** — site identity, contact/social/global legal/public settings; no infrastructure secrets.
9. **Analytics** — privacy-conscious Matomo reporting plus clearly separate operational aggregates.
10. **Activity** — durable admin/editorial history.

Authenticated Preview and explicit Commit are separate from ordinary form persistence: edits change Working, Preview reads authorized editorial state, and Commit promotes eligible changes to LIVE. See [Publication](architecture/publication.md).

## Admin interaction principles

The detailed admin UI grammar is maintained in [Admin UI](admin/ui.md).

Durable principles:

- one visible page heading per normal workspace;
- no decorative kicker/eyebrow layer;
- factual shared metric strips where meaningful, without invented filler;
- compact control labels above actions/inputs;
- one visible Selection control per task surface;
- stable table/grid columns and action slots;
- task-specific layouts instead of one generic card template;
- native Livewire ordering and explicit persisted position;
- shared accessible dialogs/overlays;
- central Rich Text/media-selection technologies rather than page-local forks;
- text settings persist on normal change/blur only when changed;
- destructive/publication operations are explicit, authorized and audited;
- permanent Activity history is distinct from bounded/reclaimable recovery data such as Undo receipts and older Publication restore payloads.

Browser acceptance may reject a technically functioning implementation for poor/inconsistent UI. A healthy container or green CI is not product acceptance.

## Central Rich Text contract

Current Rich Text surfaces share one visual editor and rendering boundary:

```text
AdminRichText / Filament RichEditor (Tiptap)
  -> visual HTML with canonical MediaAsset IDs
  -> RichTextDocument / RichTextMediaReference
  -> SafeRichTextRenderer
  -> safe public HTML
```

Retained Markdown with `media:<id>` remains readable; the editor converts it to visual HTML with stable image `data-id` values for editing, without rewriting stored content on open. Do not introduce parallel editor or upload/reference technologies. The [Rich Text contract](content/rich-text.md) owns the exact representation and rendering behavior.

## Media

`MediaAsset` is the reusable canonical original. References are explicit and separate from public-delivery eligibility.

- `MediaReferenceQuery` protects/reports canonical references, including retained inactive Journal content;
- `PublicMedia` determines current ordinary public eligibility;
- protected preview does not create another asset type or publish draft content;
- structured Journal Cover/Gallery uses Storage media ALT at runtime;
- disabled Exhibition Gallery remains stored/referenced but is not publicly deliverable as Gallery media;
- canonical originals are authoritative; required available thumbnail/poster variants and retained immutable rights artifacts must satisfy their delivery and recovery contracts. Do not rely on request-time regeneration as a substitute for restoring required files.

An Artwork may temporarily be unassigned from a Gallery when lifecycle permits; detaching preserves Artwork/MediaAsset relationships.

## Journals and Exhibitions

Blog and Exhibitions remain separate content products under Journal placement.

Exhibition Gallery and Map are explicit optional presentation features. Street/City/Country are structured independently. Map geocoding is triggered by the enabled Map workflow rather than exposed as a standalone editorial “Find location” concept.

Archived Exhibition restore must preserve known prior state and safely reconcile historical rows that predate explicit prior-state storage.

## Security

- `/admin` requires authenticated/authorized access;
- authorization is server-side for mutations;
- CSRF/session/rate-limit protections use application security boundaries;
- uploads are untrusted until validated;
- unsafe rich text/links are rejected/sanitized through canonical policies;
- secrets/private dumps/authoritative Production media stay outside Git;
- legacy authentication/credentials/SQL/session/upload code are never reused.

## Analytics

Self-hosted Matomo Community/Core is canonical human analytics. Local aggregates cover operational/error/bot/performance signals only. Analytics availability does not become a dependency for public rendering or normal admin editing.

## Cost and operational boundary

Avoid mandatory commercial runtime/SaaS dependencies where practical. Hosting cost should remain minimized and justified against reliability, backup, security and maintenance.

This repository owns application/release contract. `server-platform` owns mutable Production/Validation infrastructure, secrets, ingress, backups, monitoring, deployment and rollback.

## Out of scope

- general-purpose free-form site builder;
- public customer accounts/marketplace/social-network functionality;
- migration of legacy credentials/users/sessions;
- mandatory commercial analytics/runtime services;
- infrastructure topology/control surfaces inside app admin;
- preserving legacy bugs/unsafe implementation details;
- maintaining multiple equivalent Rich Text/media/admin UI technologies.

## Release acceptance

A release is not accepted merely because CI is green, migrations run or a local container is healthy.

Before Production cutover, the approved exact SHA/image must pass applicable gates:

- durable automated application/security/data verification;
- migration/media reconciliation;
- isolated Validation/release identity;
- representative admin browser acceptance;
- representative public/browser/viewer comparison;
- artist/editorial approval;
- platform backup/restore/rollback/readiness.

Production deployment remains an explicit authorized platform action.

## Documentation ownership

Current authoritative feature and architecture documents are indexed by [Project documentation](README.md). Reusable Admin presentation rules are in [Admin UI](admin/ui.md). Repository-specific agent operation is separate from this product charter.

GitHub Issues/current browser review track unfinished work/acceptance. Legacy evidence is kept separate and retired only after explicit legacy retirement.
