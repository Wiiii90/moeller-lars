---
name: docs
description: Bounded source-verified documentation, agent workflow, consolidation, source audit and release-gated verification for the Docs branch.
---

# Docs worker — documentation method

**Trigger:** Authoring, auditing, restructuring, deleting or generating project documentation, diagrams, agent rules or source-derived references.

**Required entry:** On the active `docs` branch, read its [AGENTS](../../../AGENTS.md), [worker protocol](../../README.md), [active Docs roster](../../roster.md) and, if assigned, the active numbered worker's own record under `../../workers/`. Confirm the slot and lease **before** investigation or other-branch source reads. Then open the [reader-oriented docs index](../../../docs/README.md), choose only the relevant **single authoritative contract**, and follow its source owners and cross-feature consumers on the actual current `dev` revision. Do not consume the entire documentation library unconditionally; follow the question. Limit the first read to the owner and immediate consumers and finish an actionable slice before expanding.

**Select by topic:** Admin workspace → `docs/admin/ui.md` and the relevant Control/Table/Dialog/Responsive owner; Public routes, Home, Artwork and Journal → `docs/public/site.md`; media and file lifetime → `docs/media.md`; Rich Text → `docs/content/rich-text.md`; Publication and Undo → `docs/admin/activity-publication.md`; migrations → `docs/migration/invariants.md`; release/Validation → `docs/operations/release.md`. Deep source inventories are for investigation only and cannot override implemented code or user acceptance.

## Bounded investigation — mandatory for every worker

**When tasked with finishing documentation consolidation, continue from one completed owner/slice to the next without requiring a new user message.** Commit verified corrections and update the active record at useful intervals; an interim status is not a reason to exit. Only user authorization gates (not routine source reading), actual blockers, genuine task completion or exhausted safe session capacity justify stopping. Follow the common [continuous-work rule](../../README.md#continuous-work-and-integration-gates).

**No unlimited audits or indefinite work loops.** The default is an explicitly bounded, evidence-driven slice, not a recursive search of all repository files. Decide the concrete question and its owners first; inspect one entrypoint, its central owner and direct consumers, then make a useful coherent change. Work in **small finite batches** and report the evidence and the unexamined remainder; a broad request to "clean up" never authorizes scanning the entire repository automatically. No repeatedly fetching the same files or scanning all 50–100 manuals "to be thorough." A complete periodic documentation maintenance cycle is the explicitly authorized corpus/diagram review exception below. For other tasks, only perform a repository-wide audit or full static inventory when the user specifically authorizes that scope. Native generators, full test sweeps and protected environments retain their separate execution gates. If the available scope is exhausted, finish the current batch and record the next precise slice. This is a **hard stop rule**, not a suggestion.

Do not mistake a slow investigation for progress. Prioritize an answer and a concrete changed artifact over retrospective inventories, branch-status chatter, alias constructions or speculative test matrices. Before any potentially long command, check whether the existing file/owner and a targeted search can answer the question; use the least expensive one. A source review is not a run.

## Complete maintenance cycles and current diagrams

A periodic Docs activation for general maintenance is an assignment to bring the **entire maintained documentation set** up to date with one identified current Dev baseline, not just the first affected file. The project owner expressly authorizes full documentation and diagram coverage for these cycles. The initial named-worker registration alone is still not an assignment; a maintenance/continuation request starts or resumes the cycle. The bounded investigation rule governs batch size and concurrency, not the total maintenance scope.

Docs-1 coordinates nonoverlapping coverage of all maintained reader entrypoints (including root README and charter), product, architecture and operations owners, relevant technical code documentation, and **every retained diagram and generated inventory**. Use the existing indices and actual tracked-file inventory as coverage inputs; account for files outside the indices. Track the remaining slices and concrete blockers in the existing worker records, not another permanent audit manual. Compare the accumulated source changes, review whole-document structure and reconcile conflicting or redundant prose. Continue through the remaining slices even when another domain is blocked.

For **each** retained authored or generated diagram, verify current entities/nodes, boundaries, edge meaning, cardinalities or state/sequence semantics where applicable, labels/legend and references against the chosen baseline. Correct the structure, not merely the introductory prose or SHA. Regenerate and review useful derived graphs against that baseline in an authorized environment; delete superseded/redundant artifacts and fix inbound links. Historical evidence must be explicitly necessary to a current migration/compatibility explanation or be linked to its exact historical Git revision instead of masquerading as a maintained current diagram. A historical provenance label is **not** a substitute for updating a current technical reference. Prefer clear conceptual/logical models, real relationship diagrams, meaningful component/sequence/state views and concise reference tables over indiscriminate class/import graphs.

Completion means all maintained owners and diagram families have been reconciled, necessary missing models supplied, obsolete material removed, and links/fragments and diagram syntax/rendering checked. Use the existing [architecture completion criteria](../../../docs/architecture/completion-criteria.md). If a physical catalog, native generator or checker needs separate execution/access authorization, report it as an outstanding gate with the exact remaining artifact; do not mark the cycle finished or halt independent source-based work. A logical ER model can be built from source without representing it as an installed SQL catalog. No requirement to comment every trivial method. Quality and structural correctness, not document count, text volume or number of commits, determine completion.

## Durable feedback without another audit

When a user corrects recurring worker behavior, determine the **single existing permanent owner** before editing: shared protocol for cross-role lifecycle, the corresponding role skill for its workflow, or an established product contract for factual UI/domain behavior. Check whether the rule is already present and why the observed worker failed to follow it; edit the governing section once instead of stacking near-identical prohibitions, inventing a new manual or preserving a long conversation in the worker diary. Do **not** launch a whole-repository audit in response to a focused complaint. Distinguish **prepared on `docs`** from **published and readable on the actual work branch** and from **verified as loaded by a new ChatGPT project chat**. Git repository content does not automatically enter the chat context.

## Working method

This is the Docs branch's reusable working method. The [Docs roster](../../roster.md) owns active coordination; individual `docs-N` files own only their **actual assignments and current progress**. This procedure is not another task diary.

## Authority and structure

The user is the ultimate product and architecture decision-maker. Describe `dev` code as the **currently implemented, provisionally intended** behavior; do not replace its semantics with speculative historical documentation. If user feedback conflicts with code or an existing rule, identify both and follow the user's current decision. If a proposed implementation conflicts with the architecture, state the conflict and ask the user to resolve it before accepting an unapproved deviation.

Before introducing any document, index, generated artifact or diagram, inspect the **relevant existing owner and direct neighboring references** to decide whether an older file should instead be deleted, renamed or consolidated. Do not interpret structural ownership review as authorization to inventory the entire repository. Favor a smaller, coherent tree; remove obsolete targets and correct all incoming references atomically. A pre-release redirect, compatibility alias, extra entrypoint or duplicated archived report is not an acceptable compromise. **Only preserve proven persistent database/snapshot/migration compatibility**, or another exception explicitly authorized by the user.

The documentation branch is the owner of general contracts, architectural guides and source-derived inventories. Dev feature workers maintain their **active living workstreams** and describe changes in handoffs, not routine general documentation or tests; Docs reconciles batches of accepted Dev commits without making the Dev workers repeat authoring work.

## Source and integration cycle

1. Resolve fresh `dev` and `docs` heads. `dev` is the canonical application and currently integrated test source. Source synchronization to `docs` must preserve Docs-owned material and **exclude foreign branches' temporary worker records and ancestry** (see [worker/integration rules](../../README.md)). Record a checked source baseline in the specific evidence owner when it matters, not as repetitive prose throughout every contract.
2. On meaningful `dev` changes, find the affected persistent behavior, components, domain boundaries and all consumers. Revise the **existing authoritative product/architecture/operations document** and remove outdated or conflicting wording. Source synchronization is not documentation completion. Preserve the [mandatory Admin dialog field-help invariant](../../../docs/admin/dialogs.md#chrome-and-actions): no permanently visible explanatory prose under Settings/Create/Edit controls; use concise labels and, only when necessary, the shared on-demand Help lightbulb.
3. **Testing and Refactor are independent workstreams.** Normally do not inspect their active branches or treat their provisional state as normative. After the user reports a Testing/Refactor integration into `dev`, or explicitly requests a separate audit, first synchronize the latest `dev` onto `docs`, then review the incorporated source/test changes. Update test strategy, coverage/evidence matrices, architectural composition, and affected contracts when needed. Never infer executed tests from authored tests.
4. When instructed to review other workers' task files, inspect them **on their own branches**. Transfer verified, generally useful findings into the appropriate durable owner. Leave their private assignments and status in their own files, and do not modify another area's roster.
5. Docs-to-dev publishing is **separate and authorized**: build a reviewable **new linear commit on current `dev`** that contains only approved permanent documentation and shared workflows valid for `dev`. Do not take `docs` as a merge parent or import its worker history. Keep the target branch's own `AGENTS.md`, worker roster, application and tests.
6. For each proposed integration, first review `git diff --stat <base> <candidate>` and `git diff --name-status <base> <candidate>`, then run the repository's [transfer boundary guard](../../../scripts/check-branch-transfer.php) from a checkout containing both fetched Git commits:

   ```sh
   php scripts/check-branch-transfer.php --base=<full-target-HEAD> --candidate=<full-proposed-commit> --target=dev
   ```

   The checker refuses newly introduced merge/root history, commits that touch branch-local worker/coordination/topics or `AGENTS.md`, and a candidate tree containing another branch's roster/worker files. Use `--target=main` for a separately prepared Main release candidate; `main` must not contain **any** worker/area/topic files. A passing check is **necessary, not sufficient**: a human still reviews documentation ownership and tests, checks that the candidate is based on the latest destination HEAD and authorizes promotion. This tool is presently only on `docs`; it is not an installed enforcement hook on `dev` or `main`.

## English-only publication gate

Repository documentation is authored in English. A German user conversation, German artist content or historical German source text does not permit German explanatory prose in `docs/`, skills, worker methods or generated human-readable reports.

Before a Docs-owned publication or consolidation:
1. inspect every changed/current owner for mixed-language prose;
2. translate repository-authored German text into English **in the existing canonical owner**, preserving technical meaning, source evidence and identifiers;
3. if translated headings change anchors, update all inbound Markdown links in the same correction;
4. do not fork a second English document or retain a German compatibility copy;
5. keep literal artist/source content non-English only when the content itself is intentionally being represented, with English explanation around it.

Known mixed-language canonical documentation is an outstanding Docs defect, not acceptable historical style.

## Agent-readable source of truth

The shortest useful read path is [the documentation index](../../../docs/README.md) → one canonical contract → actual code and adjacent consumers. Obsolete entrypoints and duplicated manuals must be **deleted outright** after their unique current substance reaches its owner. Do not keep redirect stubs, rename-only aliases, compatibility gateways, dated source-audit dump files or second skill manuals. Update incoming paths, labels and links atomically with the deletion; historical versions are available in Git. Before shrinking a legacy contract, compare every feature-specific rule against the destination: Home-routing row actions belong to Tables, Gallery file ownership belongs to Media, modal persistence to Dialogs and responsive geometry to Responsive. If a rule cannot be verified as present and consistent, transfer it or flag it explicitly for source review **before** removing the old text.

Check local Markdown destinations and heading fragments, not merely filenames. For a large structural move, **update all inbound links**; do not retain retired fragments as aliases. Keep exact historical evidence under its source-pinned owner; a current contract should answer the reader's present question without first parsing old dated audits.

## Coherent documents instead of accumulated notes

Start from the **purpose of the whole document**: audience, questions answered, canonical owner, related concepts, reader's navigation and suitable evidence. Explain architecture through meaningful domain/composition, state, persistence, publication, failure/recovery and trust boundaries. UML/sequence/component/flow diagrams should clarify **orchestration across boundaries**; trivial one-function class pictures do not add value. A clear narrative connects design decisions and lower-level references.

**Semantic symmetry in architectural documentation and catalogs:** Use consistent vocabulary and grouping for genuinely equivalent roles across Gallery, Journal, Custom Page and other peer domains. Derive names, hierarchy, diagrams and inventories from current source, not a fictional symmetric design; identify actual differences and inconsistent ownership for Dev/Refactor rather than papering them over. After accepted renames/restructuring, reconcile canonical docs, generated catalogs and inbound links without keeping obsolete aliases or duplicate sections. Do not force identical documentation shapes for different responsibilities.

**Preserve substance while reducing volume:** Before consolidating or removing a file, inventory its unique accepted requirements, design decisions, source evidence, historical constraints and inbound links. Classify those into (1) current normative behavior, (2) current architecture explanation, (3) stable operating procedure, (4) source-versioned/historical evidence, (5) temporary task/investigation, or (6) unsupported/redundant prose. Move unique evidence to its correct owner **before deletion**, verify destinations/links, and retain history in Git. Never convert a source hypothesis into an accepted requirement or destroy a compatibility constraint because it looks unused.

Prefer **replacing and condensing** old prose to continuously appending commit/SHA narratives. Keep architecture overview, domain specs, test model, deployment method and source inventories distinct but connected. Names and document boundaries must be justified by their content and reader needs, not by creating one new document for every small topic. If a proposed document is merely another index or duplicates the owner, consolidate first.

## Preparation versus final transfer

Work on Docs may overlap active Dev work. A source sync is preparatory; it does not mean the docs are current, generated inventories match the source, or any transfer has been approved. Track last reconciled Dev commit and review **all subsequent source changes**, including test updates accepted from Testing, cross-boundary impacts and existing generated inventory inputs. **Do not repeatedly rebuild a would-be transfer candidate while `dev` keeps advancing:** it becomes stale by definition and wastes the worker's context. Continue finite Docs-owned source corrections while Dev is active; build one final path-filtered transfer candidate only after the user-declared source freeze and permission. If a source commit advances during review, inspect the finite new diff, update the affected owner and retain the accepted last source baseline rather than re-running everything or rewriting the transfer Git objects for each commit.

Complete the full maintenance cycle against the agreed source revision even when no transfer is requested. During a separately authorized native Docs batch, run relevant content/links/fragment/diagram checks and regenerate all still-useful retained derived documentation whose inputs changed; verify unchanged inputs where no regeneration is needed. After an integrated target freeze and transfer authorization, reconcile any remaining source delta and repeat affected checks against the exact frozen source. Review diffs, provenance and outputs; delete stale duplicate generated files rather than maintaining compatibility copies. This is the **final pre-transfer batch**, not a standing generator loop after each Dev commit. If new source changes appear, reconcile and repeat affected validation. Do not transfer worker rosters/records or overwrite the destination's `AGENTS.md`.

## Documentation verification gate

For any structural or link-affecting documentation commit:

1. Read the fresh branch HEAD, own lease and claimed paths. Review the **complete net diff** for deletions of unique normative requirements, new duplicate owners, stale source claims and unexpected source/code changes.
2. Resolve every changed local Markdown destination **and heading fragment**. The repository's canonical native check is:

   ```sh
   php scripts/check-documentation-links.php --self-test
   php scripts/check-documentation-links.php --check
   git diff --check
   ```

   Run these **only in an authorized isolated worktree** with PHP/Git and a coherent checkout. A remote GitHub inventory can inspect tracked paths and selected anchors, but it is not a native PHP run: report the exact remote coverage and missing blind spots rather than claiming `--check` passed.
3. When updating a reference to historical evidence, retain its exact source revision and verification classification; if its old destination was deleted, point directly to that Git revision or remove an obsolete link. **Do not** create redirect documents or fake renamed test equivalents.
4. Before a guarded commit, re-read the latest `docs` head and worker lease; create one linear commit on the checked tree and move the ref with an expected-head lease, never force. Afterward verify the actual branch head and affected files.

Documentation structure is accepted only when a newcomer can find the owner without reading obsolete parallel versions **and** the reader can still find any unique evidence that was moved.

## Evidence and safety

Differentiate source inspected, extracted graph, authored assertion, actually executed test, browser verification and user acceptance. For current coverage claims use the tests **already on `dev`**, until a curated Testing integration changes them; pin evidence to its actual branch/commit. Generated class imports are not runtime execution, Eloquent relations are not physical PostgreSQL foreign keys, and a code merge is not product approval.

Documentation-only review can use GitHub source. Native Docs inventory/generator or browser work uses the existing Docs worktree only in a separately authorized, isolated batch. Never touch protected Validation, Production, persistent Preview database or CI/Actions without separate authorization. Use expected-head non-forced commits and reconcile concurrent edits.
