# Testing Worker 1 — controlled source-mount comparison

Active lease 13 on testing; assignment [#34 7359084340](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7359084340). Exact measured Dev 705ed0df779bef7e1e3a718090914d6f8aecbc78, native qualification-f41d6dd941ce4f4baa148c355ba47ced, canonical image sha256:311200d4146125366593a98766378bd1b33200a40585d57c5f3cc522d47e1165. Prior second-round 14-path corrections integrated at 705ed0df, no rework. T2/T3 not newly assigned. No CI, Codex, deployment, protected data, dependency reinstall, Dev/main edits, whole-campaign repetition, unapproved native runs or retirement.

## Native evidence and decision

Six successful HTTP 200 diagnostic GETs, phase_error false, exit0, owned cleanup, prior JS evidence 3/3; not browser qualification. TTFB ms first/repeat: Pages 8893/2547, General 9693/3944, anonymous Artwork 6304/474. PHP wall almost all elapsed; first request SQL 21–55ms (<1%), CPU ~6–8.4%. Login 26.821s. Strong evidence of non-CPU/non-SQL waiting, not proof of Windows bind causation. No speculative app or timeout change.

Choose native local Docker volume for read-only app/vendor/assets only, rather than a second client stack or WSL setup (no verified Linux client toolchain). Keep Windows client, original independent writable runtime bind (including compiled views, cache, sessions), vhost bind, seed, database isolation, requests, budgets and app image unchanged. This isolates a useful first dimension of the mount hypothesis; it does not test the independent runtime mount's effect. Source copying/hashing warms filesystem caches and changes metadata/permission semantics, first/repeat means first tagged GET after readiness/login, not cold OS/OPcache. A single sequential pair supports a bounded source-mount/environment inference, not general production speed or proof of a particular filesystem syscall.

## Source scope READY

Commits ac02173ac4ed6bedba465dbf3825e6e99362ae10, 43243985861a9e9bcfd8d679d3123ad4d8f4f7ac, 6bd76fbd3407fbee176eda87a1a110ee01790063; five permanent paths, no app code, docs, locks, generated assets, other worker files or ordinary Playwright config/assertion changes.

- Existing runner only: explicit standalone Browser -NavigationProbe <SHA> -SourceMount Bind|Volume -Image <sha256:id> on same Windows client. Original normal Browser discovery, zero retries, old two-argument probe, Pest flags, DB/PDO preflight, seed and runtime guards retained. Require actual existing canonical app image identity and pin by ID for staging, migration, seed and Apache; pin current prepared PostgreSQL image ID and record it in each arm. No build/pull/install required. Reject comparison flags outside probe, wrong SHA, non-Windows, inherited campaign path.
- Full host byte manifest opt-in on existing qualification-source.mjs: all tracked bytes, complete prepared vendor and public/build, generated analytics map, including empty vendor/build directories. Existing source/Filament and frontend checks before/after; reject unexpected ignored app inputs, env variants, public/hot, public/storage and maintenance file; exclude ignored runtime, root env, .git, node_modules, backup data, existing bootstrap cache (runner overrides Laravel cache paths). Hash includes locks and all vendor/asset bytes, not just versions; same prepared bytes as previous installation, not an independent upstream distribution audit. Manifest local only in owned temporary runtime, retain SHA/count.
- New offline PHP staging helper copies only validated ordinary manifest entries into positively unique empty token-labelled local volume, no network/DB/env/dependency execution, source/input binds read-only, no writable root filesystem or added capabilities. Hash each actual staged file against host manifest, preserve executable bits, verify exact files/directories, reject links, extra/missing/tampered entries and nonempty runtime mountpoint. Verify staged volume read-only before and after the probe. Same app path inside container; actual Apache inspect requires exactly app read-only bind/volume, independently writable runtime bind, readonly vhost bind; retain actual stat filesystem types, source/image/manifest identities, not raw mount paths. Remove only matching local volume after actors stop, confirm absent, retain original owned-runtime cleanup. Failure aborts, never reuses/deletes unrelated volume.
- Existing pure PowerShell AST regression covers source mount args and pinned comparison image (no Docker invocation); existing JS qualification-evidence test covers full hash manifest, extra ignored input/env/hot rejection. Actual local checks: exact PHP final blob 8ea3a34d and Node initial blob 4321891b hash-confirmed, syntax passed, 32/32 synthetic file/manifest/staging checks passed (byte/hash/empty dirs, runtime/cache exclusion, changes, symlink, traversal, prohibited path, tamper, extra file/dir, nonempty volume/runtime). Final Node blob d645bec1 hash-confirmed and syntax/baseline/ignored maintenance rejection/restored baseline checked. Owned synthetic fixture removed. Not executed actual Windows PowerShell, Docker volume, nested mounts or native browser; no Docker/pwsh here. Authored committed JS/PowerShell regression not claimed as executed.

## Exact source handoff at 6bd76fbd3407fbee176eda87a1a110ee01790063

- tests/Support/RunPublicationConcurrency.ps1 — fe9f18ac518d9489dadd70e7a1586ec927e677ac
- tests/Support/NavigationSourceStage.php — 8ea3a34d41c6aa79d2d296064610f34ae2b08504
- tests/Support/qualification-source.mjs — d645bec1e17ad4f235bf002dc193778745e261bc
- tests/Support/TestQualificationPhpArguments.ps1 — e1a6be62b02bd6ba39dda7302c5b809d706df671
- tests/js/qualification-evidence.test.mjs — fcf48f195bd974fdc3666908ce3ebf2877ff28ed

## Org-reviewed native procedure (not user execution authorization)

Org selectively transfers only five paths and freezes exact new candidate. Reuse existing dedicated isolated qualification clone; no main checkout or concurrent load, no dependency rebuild/install. Before measurement require prepared same locked source/frontend and image, pure TestQualificationPhpArguments.ps1 and node --test tests/js/qualification-evidence.test.mjs. Run one fresh A and one fresh B at identical approved SHA (the earlier six records are historical, not the exact new pair). Existing canonical image must still be the exact ID above; if unavailable or changed, stop for Org disposition instead of silently rebuilding. In approved clone, using Windows PowerShell:

```powershell
$approved = '<Org-approved full integrated candidate SHA>'
$image = 'sha256:311200d4146125366593a98766378bd1b33200a40585d57c5f3cc522d47e1165'
$runner = 'tests/Support/RunPublicationConcurrency.ps1'
pwsh -NoProfile -File $runner -QualificationSuite Browser -NavigationProbe $approved -SourceMount Bind -Image $image
# Stop on nonzero; retain partial evidence. A is the printed qualification directory.
# Read A/navigation-comparison.json, verify complete native result + cleanup.
# Before B check unchanged manifest and PostgreSQL image against A:
$a = Get-Content -LiteralPath (Join-Path $A 'navigation-comparison.json') -Raw | ConvertFrom-Json
$inputs = node tests/Support/qualification-source.mjs $approved --navigation-inputs
if ($LASTEXITCODE -ne 0) { throw 'Comparison input verification failed.' }
$hash = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes([string]$inputs))).ToLowerInvariant()
if ($hash -cne $a.inputs_sha256 -or (docker image inspect --format '{{.Id}}' postgres:17) -cne $a.database_image -or $LASTEXITCODE -ne 0) { throw 'Comparison inputs or PostgreSQL image changed.' }
pwsh -NoProfile -File $runner -QualificationSuite Browser -NavigationProbe $approved -SourceMount Volume -Image $image
```

Set $A to exact fresh A evidence directory printed by runner, not old report; B likewise exact printed path. Stop on nonzero, no retry/parallel tasks. For each retain navigation-comparison.json, navigation-client.json, navigation-apache.log, navigation-php.jsonl, source-evidence.json, frontend-evidence.json, qualification.log. Require exit0 and 6 exact matching tags/HTTP 200 complete/no phase error, verified_after true, same candidate/app_image/database_image/inputs_sha256/input_files, source/frontend evidence byte-equal, app_mount bind vs volume and read_only true, runtime_mount bind/writable true and same runtime filesystem type, client Windows, both owned cleanup and B owned volume removal. Use actual filesystem types; no asserted ext4 until evidence. Compare TTFB, PHP wall, CPU, SQL, middleware, first/repeat. If B materially improves consistent with source transport effect, still not product acceptance or independent runtime-mount causality; if unchanged, remaining Windows runtime path still plausible, no automatic new alternate harness. If either fails/identity mismatch, pair invalid; report exact limitation. Org owns next timing disposition and targeted browser gate; targeted PHP corrections can proceed independently in separate sequential invocation. Preserve source-specific successful evidence (previous round 835/840 PHP; Migration/concurrency/Analyse/Pint and selected Admin passed), earlier focused scope in worker history ba15de0b. Actual browser acceptance, artist-state recovery, main/image/ingress release remain separate.
