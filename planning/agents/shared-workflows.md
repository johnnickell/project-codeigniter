# Shared Pi workflow binding

Apply this binding when a shared skill operates on this repository. The skill's installation is the **provider**;
this checkout is the **target**. Local [AGENTS.md](../../AGENTS.md), [architecture](../../ARCHITECTURE.md) and
[planning conventions](../CONVENTIONS.md) prevail over provider application examples.

## Resolve capabilities, not installation guesses

Use the actual skill name/description/location supplied in the session. Read the selected `SKILL.md` and resolve
its links relative to that resource, including its project-context and engineering references; apply this binding
through nested references. `pi list` reports configured packages, not every loaded skill or working capability.
If necessary, inspect only resource declarations/filters in the effective Pi settings (agent directory, optionally
`PI_CODING_AGENT_DIR`, and trusted project settings); relative paths resolve from their settings directory.
Never inspect authentication files. No target `.pi/` directory, copied suite, symlink or private installation path
is required. Missing optional profiles are not blockers. Hidden automatic invocation of `next`/`build` is intentional;
confirm their explicit commands from installed metadata rather than declaring them absent from the model's catalog.

If a required skill, reference or runtime API is unavailable or ambiguous, stop that action and name the missing
resource and operator/provider owner. Do not guess a command, install/update resources, edit global settings,
enroll, access credentials or make a paid probe to resolve it. Discovery, matching versions and provider receipts
are not target runtime qualification.

## Target substitutions and boundaries

| Shared concern | CodeIgniter authority |
|---|---|
| Framework and packages | `App\\` stays in `app/`; CodeIgniter owns config/services, HTTP/routes/controllers/views, Spark and future adapters. Fight packages remain public Composer dependencies. Do not import provider `src/`, Slim, database, frontend or container examples. |
| Planning and selection | EPIC → TICKET → TASK; records own state. [Board](../tasks/BOARD.md) selects execution; [Roadmap](../ROADMAP.md#current-decomposition-handoffs) owns planning handoffs. `next` follows [lightweight routing](../CONVENTIONS.md#lightweight-work-routing): read-only validator, all active work or first executable ready TASK, recommend and stop. Stale validation is a planning-owner hold, never automatic `--write`. `done` is not independent acceptance. |
| Uncertain/planning work | Wayfinder owns unresolved decisions; grill writes an approved EPIC only, then accepted TICKET and TASK decomposition are separate. Research supplies cited evidence to its owner; design/prototype are disposable, design-review challenges that evidence. Inspection/adopt/audit/architecture/security-audit are not repair authority; fix diagnoses and prepares a bug TASK for human acceptance before work. Graph queries are read-only; refresh requires explicit scope. No scope expansion or production implementation follows from these artifacts. |
| Runtime and commands | Use target `./bin/up`, `./bin/down`, `./bin/composer`, `./bin/exec`, `./bin/phpunit`, `./bin/build`. Prepare explicitly; build does not install/update. Check Compose project, source mounts and port ownership before startup. Git isolation is not runtime isolation. [WF-002](../wayfinder/tickets/WF-002-codeigniter-local-development-runtime-contract.md) records the accepted local runtime policy and upstream Mailpit route support, not CodeIgniter runtime readiness or implementation authority. |
| Checkout and branch | Ask current checkout versus isolated worktree unless already chosen. New `feature/task-NNNNN-<slug>` branches start at `develop`; never commit to `develop`/`main`. Preserve established branches/unrelated work. Work, Build, Sync and Land retain an explicit or bound registered checkout. When fresh allocation is required, use the [target layout and output rules](../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support). Keep durable execution evidence out of disposable source and runtime. Use the owning run or handoff below. |
| Canonical evidence | Resolve the base worktree through Git common-directory/registered-worktree metadata. Provider report schemas apply at `<base>/.runs/reviews/<TASK-ID>/review.md` and `<base>/.runs/qa/<TASK-ID>/qa.md`; only the independent owners write them. Engineer evidence: `.runs/tasks/<TASK-ID>/runs/`; Build coordination and locks: `.runs/build/<TASK-ID>/`. Identify a run by project, TASK, run and revision; keep absolute host paths local. Unknown/stale report subjects need evidence-owner reconciliation, not inferred acceptance or repairs. Runtime/session state is not a report. |
| Completion and gates | Target `done` means accepted-scope implementation plus required local verification, not self-issued independent acceptance. Record warnings/limits and pending Review/QA/delivery separately. Apply [automatic parent completion](../CONVENTIONS.md#automatic-parent-completion) in the same operation; refresh views, validate read-only, inspect frontiers and diff. `./bin/build` is mandatory before every commit/PR. Hosted checks are optional unless explicitly required by accepted TASK/policy. Test product behavior, not these instructions/tools; validate them directly. |
| Delivery and authority | Work commits, then independent Review; accepted changed behavior needs applicable independent QA (including executable instructions), then Land within publication authority. A skill is not permission. Explicit `/skill:build` delegates its defined coordination through work, fresh Review, QA and Land to an open PR; stage roles remain narrower. `./bin/build` only runs local checks. Recommending either does not invoke it. No automatic push, PR, merge, release, deploy, enrollment or archive follows from `next`, a gate, or TASK closure. |

Apply the target's [independent QA and evidence rule](../CONVENTIONS.md#independent-qa-and-evidence) at
handoff and during QA. Do not use a provider operator-only checklist to make a CodeIgniter operator run a
check or return observations. Keep the affected scenario incomplete if QA cannot obtain admissible evidence;
route only the missing capability or genuine decision to its owner, then resume independent QA.

Investigation completion can close its narrowed parent, not unfinished adoption. Preserve TICKET-00008/00009's
maintainer decisions and EPIC-00002's `needs-info` state; TASK-00005 remains reserved. Review findings return to
work; missing QA prerequisites go to evidence recovery. Accepted work with QA satisfied routes to authorized Land;
missing publication authority goes to the human. Required-hosted-only evidence and administrative-closeout cases
follow the provider's handoff/landing definitions with target semantics, not invented implementation changes.

## Run evidence and safe updates

Under canonical main's `.runs/`, Build/Sync own `build/<TASK-ID>/<run>/` and its coordination locks.
Work and Land keep each attempt's logs and handoff under `tasks/<TASK-ID>/runs/<run>/`. Use the bound run
when dispatched and a unique run for standalone work. Link to the local gate's canonical log and result;
do not move verification or web runtime state into the handoff. Use `handoffs/<scope>/` for cross-task
handoffs, not another TASK or dated root. Review and QA keep their independent reports in `reviews/` and
`qa/`. Do not create loose logs, direct TASK folders or a separate Land tree.

To recover an interrupted workflow, start with its exact canonical Build run and linked TASK handoff. Check
project, TASK, run and candidate and inspect native workflow status before continuing. With source gone,
read the surviving evidence from main; do not infer that a different checkout or a historical verdict owns
new actions. Never reclaim a lock from its age or a missing process view. Keep old paths for reading.

CodeIgniter uses the provider's packaged skills as-is. For installation or update, inspect the actual loaded
provider and settings declarations. At an operator-approved idle boundary, follow `harness/pi/README.md`
(Install) and `harness/pi/WORKFLOW.md` (Safe-boundary adoption) in that reviewed provider. Its copied-package
flow uses `./bin/install-harness` and `./bin/install-harness --check` **from the provider**, not this target.
Update the matching Harness and skills together, then launch the intended new Pi process and check its
workflow selection. For a separately managed declaration, use its existing owner/update mechanism. Do not
replace active copies or rewrite old sessions or evidence. Missing support for canonical runs holds the
new workflow; it is not a reason to copy skills into this target or invent an alternate path.

## Integrated delivery and resource retirement

Land closes independently accepted TASKs, eligible parents and applicable current Board/Roadmap/README/docs
during delivery under [publication closeout](../CONVENTIONS.md#publication-closeout). Preserve historical
acceptance/publication and canonical independent reports. Keep current delivery/cleanup results in the durable
ignored receipt and actual PR, not tracked markers/tables, a persistent pending-merge queue or recurring
post-merge planning chore. Planning checks stay offline; uncertain identity holds the affected action.
Follow the [runtime retirement sequence](../../docs/engineering/LOCAL_TOOLING.md#retire-docker-before-source):
exact fixture proof is for technical assessment; live `runtime finish` with eligible publication proof is for delivery.

Before reconciliation, pre-publication and final handoff bind the live default against CodeIgniter's `develop`
policy and existing subject PR using the resolved provider's `.pi/skills/land/scripts/bind-target.py` with target
`--root`, `--policy develop` and existing `--pr`/`--head`. Retain the observation and use the bound base throughout;
stale `origin/HEAD` is not authority. Default/policy/PR conflicts need explicit disposition, not silent retargeting.

Consume the provider's `docs/engineering/LANDING.md` cleanup-only intake, inventory/preservation, live-consumer,
Git/Docker retirement and postcondition/resume contract (TASK-00534 plus qualified TASK-00537), alongside local
gates. Publication, document synchronization and eligible local retirement are separate required obligations;
held resources mean incomplete cleanup. Verified merged cleanup-only needs no metadata correction PR or repeated
acceptance gate. Discover orphan stacks independently of worktrees with source/path/topology/data corroboration.
After worker exit continue from the safe checkout with original model/ledger/authority; preserve active sessions.
Positively qualify Docker VM read-only sharing against all containers (including stopped), parent mounts, host
cwd/writers and stable preservation manifests. Unknown readers hold; never stop the shared VM. Preserve active,
dirty/shared resources, independent reports, credentials and durable data. Capture creating-container mounts
and named/image-anonymous volume creation provenance before creator removal. Inventory created versus merely
used/shared containers, networks, volumes, images and caches with size, discard authority, dependencies and
disposition. Reobserve exact identity and all consumers, including stopped containers, before each normal exact
effect; unknown/shared/durable/excluded or denied inspection holds without force/prune, shared shutdown or
suppressed cleanup errors. Resume only missing authorized effects and verify absence/preservation with finite
recovery actions. Human merge stays separate; preserve open-PR remote heads.

## Native Pi workflow selection

Select the installed `/skill:<name>` in native Pi with the intended TASK and checkout.
Check `fight_workflow_status` or `/fight-workflow` for the selected skill, effect, TASK, mode and bound checkout.
Build requires the same TASK in default mode. For a fresh unbound selection, use the procedure below.
Build and Sync both report phase `qa`. The skill and effect identify the coordinator.
For a selected Build TASK, use the installed provider’s `fight_build_stage` for each fresh role, including
repairs and cleanup-only Land. If it is unavailable, report the missing capability and hold that stage.
For an explicit Sync, follow the provider’s Sync skill for accepted-work integration.

On resume, verify the original selection and reconcile the existing attempt before launching another child.
Consult the installed provider’s `harness/pi/WORKSPACE.md` for optional observation and recovery.
Record configured model identity separately from observed execution. Native tools retain the operator’s OS permissions.

`/var/terminal/` and `/var/herdr-workspace/` are ignored operator/runtime state; unrelated application `var/` is
not blanket-ignored. Preserve existing files and inspect ignores/status/staged paths before committing.
Fight Agent OS qualifies native Pi intake, fresh-session recovery and trusted role routing. CodeIgniter verifies
its own layout, exact checkout selection, canonical run-evidence placement and runtime behavior. Label source
walkthroughs, actual discovery/status observations and live probes separately; inherited provider evidence does
not establish target acceptance.

### Fresh unbound checkout selection

For CodeIgniter, native Build intake reserves the run and delegates unbound Git selection to its coordinator.
Use the same target rule if standalone Work or QA requires a fresh isolated checkout. This is not a new route
for stage dispatch. A bound, saved or explicit registered checkout takes precedence; verify and keep it. An
unbound selection is not permission to use main, and a resume never allocates a second checkout.

1. Resolve the canonical main checkout from the Git registration and common directory. Verify origin, the fetched
   `origin/develop` revision, the committed runnable TASK and its blockers, existing TASK branches, clean Git
   state and current run ownership before allocating. Reuse an eligible, unambiguous registration.
2. For fresh unbound selection, call `selectTaskCheckout(base, taskId)` from
   `src/workflow/task-checkout.mjs` in the installed Fight Harness package resolved from actual Pi metadata.
   Use canonical main as `base` and omit the checkout argument, so the allocator reads main's
   [layout declaration](../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support). Do not substitute a
   provider source checkout, a global Worktrunk template or a path computed from the terminal directory.
3. Verify the returned full path, branch and revision against Git and `./bin/runtime inspect --worktree` with
   that exact absolute path. For Build, record the selection in the original reserved run's `context.md` and
   `Prepared start` in `ledger.md`, following the installed Build skill before any dispatch. Keep the original
   run and repair allowance on resume. QA in a Build inherits that Build's registered checkout.

If the installed allocator is unavailable, returns a conflict or leaves partial effects, hold selection for
its owner. Reconcile the exact Git registration and run before retrying; do not fall back to main or create
another checkout.
