# Roadmap

## Current release priority

Finish [TASK-00043](tasks/00043-TASK.md). Set up fresh PostgreSQL installs in [TASK-00047](tasks/00047-TASK.md), then implement [TASK-00046](tasks/00046-TASK.md) in Spark.

Use Common v2.0.0 and AccessControl v0.13.0 together in the [BootstrapSuperAdmin implementation](tasks/00046-TASK.md).
Symfony goes first. Each host tests its native command as it ships. A separate qualification TASK or a
cross-host evidence report is no longer required. Existing database and authorization boundaries still apply.

Follow the [AccessControl feature sequence](https://github.com/johnnickell/fight-access-control/blob/develop/planning/epics/00022-EPIC.md)
one operation at a time through v1.0.0. Next come invitations and activation. Create work only for a real gap.
The Board reflects this reset. Earlier queues and release sequencing below are historical.

## Current priorities

[Land closeout](CONVENTIONS.md#publication-closeout) owns exact live subject validation and eligible local retirement.
The [Board observation](tasks/BOARD.md#current-human-decision) preserves historical integration facts. Earlier PR #12/#16/#17/#19 publication checkpoints below are preserved history; all four are verified
merged/integrated and create no merge request or historical requery. Planning/decomposition priorities remain unchanged.

Planning migration [TASK-00008](tasks/00008-TASK.md) is locally complete; independent review and hosted verification
remain pending. Use the new hierarchy to keep remaining adoption explicit:

1. [TASK-00011](tasks/00011-TASK.md)'s 2026-10-24 adoption-by-default amendment has independent review acceptance
   and QA PASS; [PR #12](https://github.com/johnnickell/project-codeigniter/pull/12) awaits human review/merge,
   with final delivery verification retained in its landing evidence. The maintainer subsequently authorized
   [TASK-00009](tasks/00009-TASK.md) in the main checkout; its locally verified
   [qualification report](wayfinder/research/2026-10-24-latest-stable-fight-baseline.md) recommends Common v1.4.0 /
   AccessControl v0.8.0 and a narrow HttpFoundation 8.1.9 security refresh. TASK-00009 has independent review
   acceptance, QA PASS and is merged in the selected base. The maintainer subsequently accepted the concrete
   migration/security/consumer scope and single-TASK decomposition: [TASK-00014](tasks/00014-TASK.md) now
   implements the exact pair/security refresh with a passing local gate (26 tests / 127 assertions). Candidate A
   has independent Review acceptance and applicable non-visual QA PASS; [PR #17](https://github.com/johnnickell/project-codeigniter/pull/17) is open against `develop` for human review/merge after Land's final remote-head verification. Hosted checks are optional and unrun.
   Separately authorized [TASK-00010](tasks/00010-TASK.md) delivers the
   [engineering proposal](engineering-alignment-proposal.md), not permission to upgrade packages or enforce
   undecided policy. Its local verification, independent review acceptance and applicable QA PASS are recorded in
   the TASK; PR publication and human review/merge remain separate delivery facts.
2. Continue the [AccessControl application Wayfinder](wayfinder/codeigniter-access-control-application-map.md#frontier)
   with the WF-001 audit of the installable released pair. WF-002 is closed as a runtime planning decision;
   it does not qualify CodeIgniter's Mailpit inbox.
3. Use [TASK-00003](tasks/00003-TASK.md#handoff-to-task-00046) for the Common 2 pair and native caller changes
   when TASK-00046 is eligible. The rehearsal does not complete the WF-001 audit or qualify bootstrap.

The maintainer-approved [upstream reconciliation](UPSTREAM-RECONCILIATION.md) preserves `develop`'s dependency
lock and carries its legacy lean-gate proposal into TICKET-00007/TASK-00010. Its unfinished coverage/tooling
requirements are tracked, not marked complete or silently enforced.

## Access Control cutover sequence

1. Finish independent tooling under its existing gates. Keep general tooling and independent PHP work on
   their existing paths; neither waits on Access Control. [TASK-00047](tasks/00047-TASK.md) prepares native
   PostgreSQL setup and migrations for fresh account installs independently of bootstrap qualification.
2. [TASK-00046](tasks/00046-TASK.md) is the first Access Control product cutover. After tooling and qualified
   evidence from [Symfony TASK-00043](https://github.com/johnnickell/project-symfony/blob/cda61666b2433c079f9e30a358a97b7dd896daeb/planning/tasks/00043-TASK.md)
   with the exact package pin, qualify the native Spark path on disposable PostgreSQL. Keep the existing
   implementation and procedure until TASK-00047 is verified and the native app and Spark prove parity
   against the same PostgreSQL account store. No in-place MySQL migration is planned.
3. After bootstrap cutover, pair the paused use cases in [TICKET-00012](tickets/00012-TICKET.md#decisions-and-progress)
   and [TICKET-00013](tickets/00013-TICKET.md#decisions-and-progress) with their corresponding Access Control
   TASKs. Resume each only with matching supplier evidence and a reconciled PostgreSQL plan. Keep native
   CodeIgniter wiring and verification, accepted first-admin and Users behavior, and existing dependency edges.
   Do not retire a working implementation until its replacement has native host parity.

## Current decomposition handoffs

- [TICKET-00008](tickets/00008-TICKET.md#decisions-and-progress): actual package upgrade. The maintainer accepted
  TASK-00009's dated Common 1.4.0 / AccessControl 0.8.0 proposal, narrow HttpFoundation 8.1.9 security refresh and
  bounded consumer scope. [TASK-00014](tasks/00014-TASK.md) now completes the dependency/native-composition/
  verification/documentation slice locally; automatic parent completion closes TICKET-00008. Exactly three package
  entries changed; native factories remain compatible. Candidate A has independent Review acceptance and applicable
  non-visual QA PASS; [PR #17](https://github.com/johnnickell/project-codeigniter/pull/17) is open against `develop` for human review/merge after Land's final remote-head verification. Hosted checks are optional and unrun. Broader engineering adoption remains unfinished.
- [TICKET-00009](tickets/00009-TICKET.md#approved-task-decomposition): approved TASK decomposition is complete.
  [TASK-00015](tasks/00015-TASK.md) delivers passing native PHP coding/architecture checks;
  [TASK-00016](tasks/00016-TASK.md) independently delivers one full-suite run collecting coverage, aiming for
  100% primarily from units with integration contribution; [TASK-00017](tasks/00017-TASK.md), which builds on both,
  strengthens complete read-only local/hosted orchestration. The provider-check inventory assigns applicable
  checks, capability-specific N/A and deferred upstream advisors. TASK-00015 now implements locally passing
  coding checks on the native source (26 tests / 130 assertions), with qualified versions/scan paths/exceptions
  in [PHP standards](agents/php-standards.md). Candidate A has independent Review acceptance and applicable
  non-visual QA PASS; publication and final remote-head verification were pending at its historical
  administrative-closeout checkpoint. Single-run coverage has measured gaps, and the complete
  read-only gate closes the scoped engineering requirement.
- [TICKET-00010](tickets/00010-TICKET.md#current-delivery-handoff): separately authorized
  [TASK-00013](tasks/00013-TASK.md#current-delivery-status) delivered the bounded runtime-ignore/binding/
  routing-verification slice and closes its parent automatically. Independent Review accepted and applicable QA
  passed the acceptance candidate; [PR #16](https://github.com/johnnickell/project-codeigniter/pull/16) is open
  against `develop` for human review/merge. Hosted checks are optional and unrun. Native selection/resume and
  Herdr child/log qualification were not performed. The original seven planning paths were included with
  TASK-00009 by explicit instruction; implementation authority came later from the user's Build invocation.

The narrowed TICKET-00006/00007 investigations did not themselves complete the delivery requirements.
Automatic parent completion now closes EPIC-00002's recorded scope without qualifying broader adoption. TASK-00014 candidate A
has independent Review acceptance and applicable non-visual QA PASS; [PR #17](https://github.com/johnnickell/project-codeigniter/pull/17) is open against `develop` for human review/merge after Land's final remote-head verification. Hosted checks are optional and unrun. Engineering-enforcement TASK decomposition is approved and written under TICKET-00009; use the TASK Board for execution selection.
No full adoption decomposition or completion is claimed; the unrelated application Wayfinder stays gated.

## EPIC status

<!-- planning:epics -->
| EPIC ID | Title | Target | Status |
|---|---|---|---|
| [EPIC-00001](epics/00001-EPIC.md) | Maintain the governed CodeIgniter starter and package integration | starter-foundation | done |
| [EPIC-00002](epics/00002-EPIC.md) | Adopt current Fight packages and Agent OS engineering conventions | qualified-codeigniter-adoption | done |
| [EPIC-00003](epics/00003-EPIC.md) | Adopt the shared React frontend for human accounts and administration | production-ready-human-accounts | done |
<!-- /planning:epics -->

## Planning Frontier

These are decomposition decisions, not executable TASKs. Use the [TASK Board](tasks/BOARD.md) for
implementation. [Automatic parent completion](CONVENTIONS.md#automatic-parent-completion) closes eligible parents
in the same operation that completes their children.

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
