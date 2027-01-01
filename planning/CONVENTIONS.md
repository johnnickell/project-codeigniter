# Planning Conventions

## Lightweight work routing

For “what’s next?”, run `./bin/planning-check` once and read the [Board](tasks/BOARD.md).
Report human decisions and active work first. Otherwise recommend the first authorized, unblocked
ready TASK in Board order. If none qualifies, identify the first hold and what clears it.
Open only the records needed to explain the choice. A recommendation does not start work.

## Independent QA and evidence

The QA agent runs the applicable independent checks and collects evidence. TASKs name the setup,
interface, action, expected result, rejection cases and evidence to retain. Use authorized disposable
fixtures, browser or terminal automation, direct inspection for instructions, and qualified existing
evidence where it proves the same behavior. Review and QA remain independent of Work.

A person may preview a result voluntarily. Delivery must not depend on someone running or watching a
check, reproducing an issue for QA, returning logs or screenshots, confirming a result, or granting a
testing waiver. If a required capability is unavailable, QA records the check as incomplete, with the
unverified behavior, impact, missing prerequisite, owner and next team action. Continue checks that do
not depend on it; do not report a pass or assign the blocked check to a person.

Keep real dependencies and decisions about access, product behavior, rollout and merge separate. Request
only an actual decision or prerequisite from its owner; after it is available, QA runs the affected check.
This rule does not grant access or permission to change shared state.

## Publication closeout

Land closes independently accepted TASKs, eligible parents and applicable current Board/Roadmap/README/docs
during delivery under [the workflow binding](agents/shared-workflows.md#integrated-delivery-and-resource-retirement).
Validate exact live own PR/repository/default/base/head/remote candidate and required delivery proof; missing or
conflicting identity holds the affected effect. Human merge stays separate; preserve open-PR remote heads.

Keep live results in durable ignored receipts and the actual PR, not tracked delivery markers/tables, a persistent
pending-merge queue or recurring post-merge planning chore. Preserve historical acceptance/publication and
canonical independent reports. A TASK `pr` is publication history, not live merge proof. Planning checks and
`--write` stay offline; routing does not query historical PRs or dispatch delivery. Land also owns eligible local
Git/Docker/storage retirement through the installed `fight-project` on the original assignment. Verify selected
absence and preserve protected data and source. Resume only missing effects; do not add engine-wide inventories
or reader checks.

## Hierarchy and paths

| Level | Responsibility | Path and displayed ID |
|---|---|---|
| EPIC | Destination, business outcome, and boundaries | `planning/epics/00001-EPIC.md` · `EPIC-00001` |
| TICKET | Related use cases and requirements | `planning/tickets/00001-TICKET.md` · `TICKET-00001` |
| TASK | Bounded implementation, normally one PR | `planning/tasks/00001-TASK.md` · `TASK-00001` |
| SUBTASK | Dependency-ordered assignment owned by a TASK | Ignored `.runs/` material |

Each level has its own five-digit sequence. Preserve numbers and gaps; inspect live and archived records before
allocating an ID. TASK-00005 is reserved for the pre-existing, unmerged legacy T-00005 worktree and must not be
reused or imported without reconciliation. WF decision IDs have their own sequence. A number at one level does
not identify a record at another level.

Every artifact directory keeps a copy-ready `_…_TEMPLATE.md`. Templates are not records and receive no ID. ADRs
remain in `adr/` with `NNNN-description.md` names; focused instructions remain in `agents/`.

Grilling writes an EPIC only. Decompose accepted scope into requirement TICKETs, then implementation TASKs.
Record use cases, commands, queries, events, side effects, validation, permissions, and observable acceptance.
Explain N/A concerns rather than silently omitting them. A planning record is not automatic execution authority.

A TASK normally delivers a complete use case. SUBTASKs may coordinate layers according to dependencies; the parent
TASK retains complete acceptance. Record any deliberately separate SUBTASK PRs and their order. Small bugs/chores
may be standalone TASKs with `kind: bug` or `kind: chore` and an empty `ticket` field. Do not invent an EPIC or
reopen an archived parent for unrelated work.

## Automatic parent completion

When a TASK becomes `done` or `wontfix`, complete eligible parent TICKETs and then EPICs in the same operation.
Count live and archived children. A live, non-terminal parent with at least one child closes when every child
is terminal: use `wontfix` if every child is `wontfix`, otherwise `done`. Parents without children or with an
unfinished child remain open. Preserve already-terminal and archived parents.

Scope parents to their children's actual outcomes. An investigation-only TASK can complete a qualification or
proposal requirement, not an unimplemented adoption destination. When implementation cannot yet be decomposed,
retain it in an explicit unfinished requirement TICKET under the EPIC; parents without children stay open.
Do not fabricate ready TASKs, keep a finished investigation artificially active, or disable rollup to compensate
for missing scope. Current decomposition handoffs must name the evidence/acceptance still needed.

Child acceptance and intentional `wontfix` decisions remain with the child records. Parent completion requires
no separate assessment, independent review, QA, confirmation, or skill invocation. Record any remaining work as
an unfinished child rather than a separate parent-closeout gate. Parent status does not assert review, merge,
release, deployment or publication, and completion never archives records automatically.

Run `./bin/planning-check --write` during completion; it closes eligible parents and refreshes views.
Then run the read-only `./bin/planning-check`. Read-only validation never writes completion metadata.


## Metadata and lifecycle

```yaml
---
id: TASK-00008
ticket: TICKET-00005
kind: chore
title: Migrate planning to the EPIC TICKET TASK structure
status: in-progress
order: 1
blocked_by:
pr:
---
```

TICKETs require an `epic: EPIC-NNNNN` parent. TASKs require `ticket: TICKET-NNNNN`, except standalone bugs/chores.
`blocked_by` holds comma-separated TASK IDs. **Preserve edges after completion**; only unfinished blockers affect
eligibility. `order` is an optional positive priority number, lower first; unranked records follow, with IDs used
only for deterministic tie-breaking. `pr` is an optional full PR URL, not proof of live merge state. `legacy_id`
records migrated provenance and never acts as a second identity or parent key.

| Status | Meaning |
|---|---|
| `needs-triage` | Scope or ownership is unclassified |
| `needs-info` | A decision or required evidence is missing |
| `ready-for-agent` | Decision-complete and executable when dependencies permit |
| `ready-for-human` | Human judgment or external action is next |
| `in-progress` | Implementation or revision is underway |
| `done` | Acceptance and required verification are complete |
| `wontfix` | Intentionally closed without implementation |

Blocking is derived, not a status. Mark a TASK done after accepted-scope implementation and required local
verification; independent review, hosted verification, PR, merge, release, and deployment remain separately
recorded facts. A done planning migration or historical candidate integration does not complete package adoption.

## Generated views and work routing

Edit the owning record. Run `./bin/planning-check --write` to refresh parents, indexes and the
[Board](tasks/BOARD.md), then `./bin/planning-check` to verify. The Board lists open TASKs by
status and priority. Keep strategy in the [Roadmap](ROADMAP.md) and history in the archive.
Archive only on request with `./bin/archive-planning`.

## Wayfinder

Maps chart uncertain destinations. `WF-NNN-description.md` decision tickets under `wayfinder/tickets/` are distinct
from requirement TICKETs and implementation TASKs. Research belongs in `wayfinder/research/`.

Use `_MAP_TEMPLATE.md`: Active/Closed status, destination/done condition, notes, linked decision summaries,
generated decision table, blocking relationships, one Frontier, remaining fog, and exclusions. Decisions use
`_WAYFINDER_TICKET_TEMPLATE.md` with Map, Labels, Mode, Status, and Depends on. Dependency IDs must be visible links
to decision records; use `—` when there are none. The optional local Gate field preserves external evidence conditions.

Generated map tables include all owned decisions, even closed ones, with WF ID, title, type, mode, status,
dependencies, and Gate. Authored decisions/Frontier remain authoritative. A Closed map has no frontier and links
to its implementation handoff. Index state is generated from maps. Do not invent a frontier or close a decision
because the planning hierarchy changed.

## Archive operation — explicit request only

Never archive as a completion or migration side effect. On an explicit archive request, inspect the owning tool's
dry run before applying it; do not move records by hand:

| Operation | Command shape | Destination |
|---|---|---|
| TASKs | `./bin/archive-planning tasks TASK-00001 … [--apply]` | `tasks/archive/` |
| TICKETs | `./bin/archive-planning tickets TICKET-00001 … [--apply]` | `tickets/archive/` |
| EPICs | `./bin/archive-planning epics EPIC-00001 … [--apply]` | `epics/archive/` |
| Wayfinder map | `./bin/archive-planning wayfinder map-name [--apply]` | Existing Wayfinder archive directories |

A TASK must be terminal; TICKETs additionally require all child TASKs terminal, and EPICs all child TICKETs terminal.
A map must be Closed with all decisions Closed, no frontier, and a linked implementation handoff. Moves preserve
records, repair local Markdown links outside ignored dependencies/worktrees, and refresh generated views.
Run read-only planning validation and inspect the changed links afterward. There is no active `specs` command.

## Branches and completion

For new TASK branches, use `feature/task-NNNNN-<slug>` from `develop`; never commit directly to `develop` or `main`.
Preserve established branches rather than renaming or rewriting them retroactively. Choose current checkout or
isolated worktree with the user unless already selected. TASK PR titles use `TASK-NNNNN — <TASK title>`.
Keep scratch in its [owning canonical run or handoff](agents/shared-workflows.md#run-evidence-and-safe-updates).
Follow the [target layout rules](../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support) for isolated worktrees.

Before final commit/PR:

1. Record verified TASK acceptance, warnings/limits, and outstanding independent/hosted review honestly.
2. Update parent requirement/EPIC progress and strategic narrative if affected; apply automatic parent completion in the same operation.
3. Record the PR URL if known and preserve dependency edges.
4. Refresh views with `./bin/planning-check --write`; verify with `./bin/planning-check`.
5. Check the execution/planning frontiers and Wayfinder continuity; no silent scope or approval changes.
6. Run `git diff --check` and the full canonical `./bin/build` before committing or creating a PR.

Publication, release certification, deployment, runtime enrollment, and archive operations remain separate.

Retired TASK numbers stay reserved. Allocate above TASK-00051 and any higher number already issued.
