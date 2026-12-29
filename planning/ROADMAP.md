# Roadmap

## Current release priority

Implement [TASK-00046](tasks/00046-TASK.md) in Spark using the fresh PostgreSQL setup verified in [TASK-00047](tasks/00047-TASK.md).

Use Common v2.1.0 and AccessControl v0.13.0 together in the [BootstrapSuperAdmin implementation](tasks/00046-TASK.md).
Symfony goes first. Each host tests its native command as it ships. A separate qualification TASK or a
cross-host evidence report is no longer required. Existing database and authorization boundaries still apply.

After bootstrap, [use the shared validation exporter](tasks/00052-TASK.md) for existing account forms.

Follow the [AccessControl feature sequence](https://github.com/johnnickell/fight-access-control/blob/develop/planning/epics/00022-EPIC.md)
one operation at a time through v1.0.0. Next come invitations and activation. Create work only for a real gap.

[Previous release plan and decisions](https://github.com/johnnickell/project-codeigniter/blob/c19d708db60b02d9c85912d07f9db341f65d3a04/planning/ROADMAP.md)

## Access Control cutover sequence

Use the [current release priority](#current-release-priority).

## Current decomposition handoffs

Follow the [active Board](tasks/BOARD.md) for implementation order.

## EPIC status

<!-- planning:epics -->
| EPIC ID | Title | Target | Status |
|---|---|---|---|
| [EPIC-00001](epics/00001-EPIC.md) | Maintain the governed CodeIgniter starter and package integration | starter-foundation | done |
| [EPIC-00002](epics/00002-EPIC.md) | Adopt current Fight packages and Agent OS engineering conventions | qualified-codeigniter-adoption | done |
| [EPIC-00003](epics/00003-EPIC.md) | Adopt the shared React frontend for human accounts and administration | production-ready-human-accounts | done |
<!-- /planning:epics -->

## Planning Frontier

<!-- planning:frontier -->
### EPICs without TICKETs

| EPIC ID | Title | Status |
|---|---|---|
| None | — | — |

### TICKETs without TASKs

| TICKET ID | Title | Parent EPIC | Status |
|---|---|---|---|
| None | — | — | — |
<!-- /planning:frontier -->

## Historical outcomes

[TASK-00001](tasks/00001-TASK.md) preserves local/hosted foundation and merged bootstrap evidence.
[TASK-00002](tasks/00002-TASK.md), [TASK-00004](tasks/00004-TASK.md), and [TASK-00006](tasks/00006-TASK.md) preserve
candidate integration and historical certification—not stable 1.2+/0.4+ adoption.

[TASK-00007](tasks/00007-TASK.md) retired recurring receipts, lowest/latest certification, and verifier-only tests
in commit `2699ceb`. Its local gate passed; independent review and hosted verification remain pending. Dependency
installation/updates are explicit preparation/maintenance, not pre-submit tests. No release or publication is claimed.

[TASK-00008](tasks/00008-TASK.md) migrated planning to EPIC → TICKET → TASK and generated views, with a green local
gate. [MIGRATION.md](MIGRATION.md) maps the old surface without archiving or losing history. Broader adoption remains
`needs-info`. TASK-00014 subsequently implements the qualified package baseline locally, not all engineering
practices or independent acceptance of that implementation.
