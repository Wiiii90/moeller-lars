# Testing Worker 1 — final focused native Browser source mode

Active lease 13, testing; assignment [#34 7360983609](https://github.com/Wiiii90/moeller-lars/issues/34#issuecomment-7360983609). Exact measured Dev 1c8bad1cbd052f87cc0e0fc099640e564bc214b8; canonical app image sha256:311200d4146125366593a98766378bd1b33200a40585d57c5f3cc522d47e1165, PostgreSQL image sha256:2d2b8998d31037bf721cfdf764d76ba74171b4fab3431b7f72c27c56ddbdf9e3. Prior second-round 14-path corrections integrated at 705ed0df, five-path diagnostic integrated at 1c8bad1c. No CI, Codex, deployment, dependency reinstall, Dev/main edits, protected data, new lease, whole campaign or unapproved execution. T2/T3 not newly assigned.

## Native diagnostic disposition — closed

Org verified A/B both six complete HTTP200, phase_error false, exit0, input hash 4e1104d4257b991a01bb81093dd98ae9f84438d2f3163608b93a7bb0fa35a400 (19758 files), same source/images and read-only app, Windows writable runtime v9fs in both, app v9fs versus Docker ext2/ext3, owned cleanup and B source volume removal. Source/frontend checks passed both arms; exact files not separately supplied. TTFB ms A->B: Pages first 9579->5667, repeat 2762->602; General first 9618->5224, repeat 3744->733; Artwork first 5897->3878, repeat 578->203. Sum 32178->16307 (-49.3%); repeated 7084->1538 (4.61x); login 25861->17814. PHP wall tracks Apache/client; SQL almost unchanged. Strong measured source-mount overhead in test environment, not every timeout, runtime-mount causality, cold OS or production-speed proof. No further A/B or runtime experiment; actual mobile/Public/Commit/profiling behavior not yet qualified.

## Final source slice — READY

Published 383490e5a15e36e2fcfc9ca55433c8091b057bdc and f11058927250f1e64895146877a16808e2ea10a0:
- tests/Support/RunPublicationConcurrency.ps1 — 6987398ee20a6b4d5a609cb400cb92ca5b7214ee
- tests/Support/TestQualificationPhpArguments.ps1 — 7ce4dd375f72fa704577789ee33a5a5366d0bcf5

Existing runner, explicit standalone Windows Browser -NativeSourceVolume <exact SHA> -Image sha256:<id> --project=<one configured project> [file/grep selectors]. Reject wrong suite/client/commit/image, campaign stage, combined probe/runner arguments, config/timeout/worker/retry overrides. Keep ordinary bind mode and prior diagnostic behavior available unchanged in substance; no automatic A/B. Original one-project/zero-retry/forbid-only guard, real locked Playwright discovery and execution, case-ID/expected status/single-attempt result validation, profiling evidence and actual tests preserved. Reuse verified staging helper, same existing source/frontend/full SHA256 input guards, offline owned local volume, readonly app/vendor/assets, independent writable runtime bind, pinned existing app/DB images, existing migrations/seed/effective PDO isolation. Inspect actual image and mounts/filesystem, retain browser-source.json (format browser-native-source-v1, project, candidate, images, input digest/count, actual FS types/read-only/writable markers, verified_after), distinct from navigation-comparison.json. Reverify host source/frontend/complete manifest and readonly volume before final test exit, even on ordinary nonzero case result where structured output exists; abort/provenance failure remains partial, no pass. Existing owned teardown/removal verification unchanged.

Deliberately retain one invocation-owned volume per project: current stage's exact empty runtime mountpoint, token label and teardown bind to each independent disposable seed. Reusing across independently invoked child processes would require new shared lifecycle/trust or large restructuring of the canonical runner, not justified by this bounded correction. Three copies still cost time; avoid empty/invalid selections before copy, remove duplicate complete pre-read in actual test mode (copy already validates every staged hash/file/directory, post-read retained). Diagnostic comparison retains original extra pre-read. No dependency rebuild or reinstall, external shared volume or new orchestrator. Progress labels for hashing/copy/recheck.

Actual checks on exact published final blobs: 18/18 static/source assertions (byte identity of existing project/retry/reporter guard, mount args, strict Pest args, actual discovery, CLI/result matching, readiness, positive DB/PDO verification, cleanup/redaction; exactly two changed files, active lease and Dev unchanged; SHA rejection before allocation, discovery before staging, staging before DB, post verification before final exit, distinct provenance, shared image branch and redundancy rule). Existing stage and JS helper untouched; earlier native A/B actually verified them. Added pure PS AST regression for valid/default/filtered selections, 13 rejection cases, pinned PHP image and existing mount/strict/exit checks. No pwsh/docker/complete native checkout here; new PS regression and actual browser mode not executed. No new runtime pass or qualification claim.

## Exact bounded native plan for Org review (not execution authorization)

Org selectively transfer only the two scripts, pin new candidate in the existing isolated clone, same prepared locks/vendor/Node/frontend and images above. No concurrent PHP/browser/other load, no whole campaign. Verify exact HEAD and existing prepared image IDs; run pure regression and JS evidence first, require success. Keep original strict switches. No user reupload requested. Commands below use Windows pwsh, not the persistent application checkout.

```powershell
$approved = '<Org-approved full integrated candidate SHA>'
$image = 'sha256:311200d4146125366593a98766378bd1b33200a40585d57c5f3cc522d47e1165'
$dbImage = 'sha256:2d2b8998d31037bf721cfdf764d76ba74171b4fab3431b7f72c27c56ddbdf9e3'
$runner = 'tests/Support/RunPublicationConcurrency.ps1'
if ((git rev-parse HEAD) -cne $approved -or $LASTEXITCODE -ne 0) { throw 'Wrong qualification candidate.' }
if ((docker image inspect --format '{{.Id}}' moeller-lars-local-preview:latest) -cne $image -or $LASTEXITCODE -ne 0) { throw 'Canonical image mismatch.' }
if ((docker image inspect --format '{{.Id}}' postgres:17) -cne $dbImage -or $LASTEXITCODE -ne 0) { throw 'PostgreSQL image mismatch.' }
pwsh -NoProfile -File tests/Support/TestQualificationPhpArguments.ps1
if ($LASTEXITCODE -ne 0) { throw 'Runner argument regression failed.' }
node --test tests/js/qualification-evidence.test.mjs
if ($LASTEXITCODE -ne 0) { throw 'Source/evidence regression failed.' }
$strict = @('--compact','--fail-on-warning','--fail-on-empty-test-suite','--fail-on-skipped','--fail-on-risky','--fail-on-incomplete')
```

PHP: three independent isolated invocations, exact files; preserve structured JUnit and verify selected case identity/count and owned cleanup. Locked PHPUnit 12.5.33 TestSuiteBuilder accepts multiple positional files; locked Pest 4.7.8 NameFilterIterator matches printable class::description, so Feature filter keeps all existing Journal ordering cases and the two directly affected Exhibition editor cases. No broader suite reruns.

```powershell
pwsh -NoProfile -File $runner -QualificationSuite Unit -Linux tests/Unit/Content/ExhibitionDateTest.php @strict
pwsh -NoProfile -File $runner -QualificationSuite Integration -Linux tests/Integration/Content/ExhibitionEditorialTest.php tests/Integration/Content/BlogGalleryPresentationTest.php tests/Integration/Publication/CutoverIntegrityTest.php --exclude-group=concurrency @strict
pwsh -NoProfile -File $runner -QualificationSuite Feature -Linux tests/Feature/Admin/Journal/JournalOrderingTest.php tests/Feature/Admin/Journal/ExhibitionEditingTest.php '--filter=JournalOrderingTest::|ExhibitionEditingTest::.*(?:round-trips formatted Exhibition descriptions|previews unsaved new Exhibition details)' @strict
```

Changed-file Pint only (native prepared PHP), not entire suite. If Org requires affected application static analysis, existing Analyse mode accepts only canonical configuration, so the one canonical Analyse invocation is the available gate, not a bespoke filtered config.

```powershell
$changedPhp = @(
  'app/Domain/Content/BlogEditorialService.php',
  'app/Domain/Content/ExhibitionEditorialService.php',
  'tests/Unit/Content/ExhibitionDateTest.php',
  'tests/Integration/Content/ExhibitionEditorialTest.php',
  'tests/Integration/Content/BlogGalleryPresentationTest.php',
  'tests/Integration/Publication/CutoverIntegrityTest.php',
  'tests/Feature/Admin/Journal/JournalOrderingTest.php',
  'tests/Support/NavigationTimingProbe.php',
  'tests/Support/NavigationSourceStage.php'
)
php vendor/bin/pint --test @changedPhp
# Canonical analysis if required by Org:
# pwsh -NoProfile -File $runner -QualificationSuite Analyse
```

Actual Browser: exactly three independent sequential invocations, no diagnostic probe. Mobile selects existing Artwork fit and two Gallery tests (3 discovered); publication all three real Commit cases; profiling one representative case. This also covers the modified Gallery helper via native mobile and publication, no whole desktop/WebKit repeat absent new evidence. Before each, same candidate/image inputs; verify each actual report. No timeout or retry override.

```powershell
pwsh -NoProfile -File $runner -QualificationSuite Browser -NativeSourceVolume $approved -Image $image --project=e2e-chromium-mobile artwork-fit.spec.mjs gallery-ordering.spec.mjs
pwsh -NoProfile -File $runner -QualificationSuite Browser -NativeSourceVolume $approved -Image $image --project=e2e-chromium-publication
pwsh -NoProfile -File $runner -QualificationSuite Browser -NativeSourceVolume $approved -Image $image --project=profiling-chromium
```

These are separate invocations, not a blind unattended script. Capture each exit and actual printed report directory; inspect any failure before proceeding. Any isolation, source/image/cleanup or guard failure blocks the affected run; independent genuine test failures can be retained while other safe approved cases proceed sequentially. For Browser require browser-source.json verified_after true, exact project/SHA/images, same full input digest/count across all three, local volume read-only app, runtime bind writable and same filesystem type, actual discovery/results IDs and expected passing single attempt, no skip/retry, profiling actual flows, qualification.log and both runtime and volume cleanup. Preserve partial records for nonzero/timeout. Do not equate faster probe with pass. Prior Migration/concurrency/Analyse/Pint and selected Admin passes remain source-specific; final integrated acceptance, artist-state backup/restore/upgrade/rollback, real devices and image/ingress release remain distinct. All independently actionable source work complete; Org reviewed transfer and real native focused verdict outstanding.