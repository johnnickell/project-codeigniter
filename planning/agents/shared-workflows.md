# Shared workflow binding

Apply this binding when a shared skill operates on this repository. The skill's installation is the **provider**;
this checkout is the **target**. Local [AGENTS.md](../../AGENTS.md), [architecture](../../ARCHITECTURE.md) and
[planning conventions](../CONVENTIONS.md) prevail over provider application examples.

## Shared skills

Resolve shared skills and their references from the supplied Fight Agent OS skill directory.
Use this repository's instructions, TASK, checkout, base, commands and publication limits.
If a required tool is missing, report the affected action. Do not inspect credentials or change global settings.

## Target substitutions and boundaries

| Shared concern | CodeIgniter authority |
|---|---|
| Framework and packages | `App\\` stays in `app/`; CodeIgniter owns config/services, HTTP/routes/controllers/views, Spark and future adapters. Fight packages remain public Composer dependencies. Do not import provider `src/`, Slim, database, frontend or container examples. |
| Planning and selection | EPIC → TICKET → TASK; records own state. [Board](../tasks/BOARD.md) selects execution; [Roadmap](../ROADMAP.md#current-decomposition-handoffs) owns planning handoffs. `next` follows [lightweight routing](../CONVENTIONS.md#lightweight-work-routing): read-only validator, all active work or first executable ready TASK, recommend and stop. Stale validation is a planning-owner hold, never automatic `--write`. `done` is not independent acceptance. |
| Uncertain/planning work | Wayfinder owns unresolved decisions; grill writes an approved EPIC only, then accepted TICKET and TASK decomposition are separate. Research supplies cited evidence to its owner; design/prototype are disposable, design-review challenges that evidence. Inspection/adopt/audit/architecture/security-audit are not repair authority; fix diagnoses and prepares a bug TASK for human acceptance before work. Graph queries are read-only; refresh requires explicit scope. No scope expansion or production implementation follows from these artifacts. |
| Runtime and commands | Use `fight-project project-codeigniter <action> TASK-NNNNN` for managed lifecycle, and target `./bin/composer`, `./bin/exec`, `./bin/phpunit` and `./bin/build` for the selected app. Prepare explicitly; the gate never installs dependencies or starts services. Planning-only checks run offline. |
| Checkout and branch | Ask current checkout versus isolated worktree unless already chosen. New `feature/task-NNNNN-<slug>` branches start at `develop`; never commit to `develop`/`main`. Preserve established branches/unrelated work. Work, Build, Sync and Land retain an explicit or bound registered checkout. When fresh allocation is required, use the [target layout and output rules](../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support). Keep durable execution evidence out of disposable source and runtime. Use the owning run or handoff below. |
| Canonical evidence | Resolve the base worktree through Git common-directory/registered-worktree metadata. Provider report schemas apply at `<base>/.runs/reviews/<TASK-ID>/review.md` and `<base>/.runs/qa/<TASK-ID>/qa.md`; only the independent owners write them. Engineer evidence: `.runs/tasks/<TASK-ID>/runs/`; historical Build evidence when available: `.runs/build/<TASK-ID>/`. Identify a run by project, TASK, run and revision; keep absolute host paths local. Unknown/stale report subjects need evidence-owner reconciliation, not inferred acceptance or repairs. Runtime/session state is not a report. |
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

Under canonical main's `.runs/`, keep Work and Land handoffs in `tasks/<TASK-ID>/runs/<run>/`.
Link the local gate's canonical log and result and preserve earlier attempts. In particular,
do not move verification or web runtime state into the handoff. Use `handoffs/<scope>/` for cross-task
handoffs, not another TASK or dated root. Review and QA keep their independent reports in `reviews/` and
`qa/`. Do not create loose logs, direct TASK folders or a separate Land tree.

Check the registered checkout, exact revision, active writers and matching evidence before resuming.
Use fresh agents or direct handoffs for independent Standards and Spec reviews, then independent QA.
A failed launch supplies no verdict. Start the missing assessment directly without a dispatcher or session receipt.

## Integrated delivery and resource retirement

Land closes independently accepted TASKs, eligible parents and applicable current Board/Roadmap/README/docs
during delivery under [publication closeout](../CONVENTIONS.md#publication-closeout). Preserve historical
acceptance/publication and canonical independent reports. Keep current delivery/cleanup results in the durable
ignored receipt and actual PR, not tracked markers/tables, a persistent pending-merge queue or recurring
post-merge planning chore. Planning checks stay offline; uncertain identity holds the affected action.
Follow the [runtime retirement sequence](../../docs/engineering/LOCAL_TOOLING.md#retire-docker-before-source):
fixture proof is for technical assessment; `fight-project project-codeigniter down TASK-NNNNN` after exact publication proof is for delivery.

Before reconciliation, immediately before publication and at final handoff, run the resolved Agent OS provider's
`bin/bind-land-target --root <selected-CodeIgniter-checkout> --policy develop` as described in
`docs/engineering/LANDING.md#bind-the-publication-target`. When the subject PR exists, also supply its exact
`--pr <PR-URL>` and `--head <branch>`. Retain the observation and use the bound base throughout. Separately verify
the live PR subject and exact remote head; binding does not prove either. Stale `origin/HEAD` is not authority.
Default/policy/PR conflicts need explicit disposition, not silent retargeting.

Use the installed provider's `docs/engineering/PROJECT_ENVIRONMENTS.md` for scoped retirement. Do not add
whole-engine inventories, peer mount or reader checks, recursive scans, a dependency purge or a quiet interval.
Keep the original assignment and installation on resume. Preserve main, external data, unpublished source, the
open PR head and canonical evidence. Human merge stays separate.

## Continuation

For Sync verify the exact accepted candidate and live PR before integrating changes.

`/var/terminal/` and `/var/herdr-workspace/` are ignored operator/runtime state; unrelated application `var/` is
not blanket-ignored. Preserve existing files and inspect ignores/status/staged paths before committing.

### Fresh unbound checkout selection

Reuse the verified registered checkout. A resume never allocates a second checkout or defaults to main.

1. Resolve the canonical main checkout from the Git registration and common directory. Verify origin, the fetched
   `origin/develop` revision, the committed runnable TASK and its blockers, existing TASK branches, clean Git
   state and current run ownership before allocating. Reuse an eligible, unambiguous registration.
2. Use the shared Build skill and managed `fight-project … worktree TASK-NNNNN` selection. Verify the
   result against the exact Git registration, branch and revision, and record it in the original Build evidence.
   Independent QA owns setup and retirement of any required disposable fixture.

If the installed allocator is unavailable, returns a conflict or leaves partial effects, hold selection for
its owner. Reconcile the exact Git registration and run before retrying; do not fall back to main or create
another checkout.
