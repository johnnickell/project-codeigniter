---
id: TICKET-00011
epic: EPIC-00003
title: Sign in, recover an account, and manage your sessions
status: done
---

# Sign in, recover an account, and manage your sessions

## Problem statement

The starter has no working human account journey. A clean installation must let an operator establish the first
administrator and let people access, recover and secure their accounts through the real application.

## Solution and boundaries

Install and lock the published `@fight-systems/react-foundation@0.4.0`. Use public exports, React, TypeScript and
Bootstrap with host-owned branding, navigation and page composition. Do not copy shared or sibling code or add
Tailwind. Replace superseded styling and controls only after checking their callers. Qualify compatible released
CodeIgniter, Fight Common and AccessControl versions and their public adapters. If a required capability is
missing, record the blocker with its package owner; do not bypass the contract or use unpublished dependencies.

Use native CodeIgniter routing, request filters, services, MySQL persistence and migrations. Own the shared
same-origin `/api/v1` account transport and boot schema version `2`, including public form schemas, safe
current-principal reads and a top-level JSend JSON object. Compose the released permission integration in the
real framework pipeline. Document and exercise correctly configured production account routes and fail closed
when required security settings are missing. Local setup and captured mail are not exposed in production.

Document clean setup through existing local HTTPS tooling, independent ignored secrets and keys, explicit
migrations, retry-safe invitation-led Spark first-admin setup with initial managed policy, and bounded delivery
to a private local capture. No public first-user route, self-registration, production mail, deployment or unrelated
runtime work. Other-user administration belongs to [TICKET-00012](00012-TICKET.md) and
[TICKET-00013](00013-TICKET.md).

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Establish the first administrator and activate | Bootstrap managed policy and invitation; deliver and redeem the credential | Setup and committed delivery state | Existing invitation and activation events where emitted | One initial admin reservation, private local capture and an activated account; safe re-entry |
| Sign in, resume and sign out | Login, refresh and logout | CSRF bootstrap, form schemas and current principal | Existing session events where emitted | Scoped cookies, refresh rotation and session retirement |
| Recover access or change a password | Request reset, redeem reset credential, change password | Public form schemas only for recovery | Existing credential and session events where emitted | Captured reset link, committed password change and session revocation |
| Manage own sessions | Revoke an eligible non-current session | Safe paged list of own active sessions | Existing session revocation event where emitted | Revocation takes effect; current-session exit still uses logout |

## Validation and permissions

Keep access credentials in memory and scoped refresh cookies Secure and HttpOnly. Enforce the reference
origin/CSRF and session rotation contract, fresh principal and exact server permission, and no-store safe reads
and errors. Preserve distinct denial, conflict and uncertain outcomes. Keep credentials out of logs and replies
other than contracted credential delivery and issuance. Use generic recovery acknowledgement and one-time
credentials. Require own-session scope; no other-user effects. Use authoritative reads, not automatic replay,
after uncertain outcomes. A delivery acknowledgement is not proof of receipt.

## Acceptance and evidence

- A clean local setup using the published package and qualified lock reaches first-admin activation with captured
  mail, without a public bootstrap shortcut or duplicate administrator on retry.
- The real HTTPS browser and backend prove sign-in, reload/refresh, logout, recovery, password change and
  own-session management. Prove stale access is removed, session and origin/CSRF admission behave as contracted,
  and rejected or uncertain requests are represented truthfully. Check branding, keyboard use and responsive layout.
- A correctly configured production profile serves account routes; missing required security configuration fails
  closed. Use safe test inputs and intercepted transports, not live delivery or deployed infrastructure.
- Record CodeIgniter-owned backend and browser evidence, Unit-only production coverage for owned behavior,
  normal `./bin/build`, planning and diff checks, and independent Review and QA. Name missing package, browser
  or service prerequisites and their owners. Symfony evidence remains reference only.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00019](../../tasks/archive/00019-TASK.md) | Activate the first administrator and sign in | done |
| [TASK-00020](../../tasks/archive/00020-TASK.md) | Recover an account and change a password | done |
| [TASK-00021](../../tasks/archive/00021-TASK.md) | Inspect and revoke your own sessions | done |
| [TASK-00033](../../tasks/archive/00033-TASK.md) | Separate account HTTP from password commands and let React own browser routes | done |
| [TASK-00034](../../tasks/archive/00034-TASK.md) | Split password endpoints into thin CodeIgniter actions | done |
<!-- /planning:children -->

## Decisions and progress

Approved decomposition of [EPIC-00003](../../epics/archive/00003-EPIC.md). This TICKET provides account/session, setup
and admission prerequisites for both administration requirements. The original sequence was first-admin
activation and sign-in, then independent password recovery/change and own-session management slices.
The maintainer added [TASK-00033](../../tasks/archive/00033-TASK.md) as the high-priority follow-up to the password
slice: dispatch reset requests from native HTTP, keep secret-bearing writes on the released password service,
and move browser route matching to React Router.

The first-admin TASK depends on [TASK-00016](../../tasks/archive/00016-TASK.md) for coverage evidence; it does not replace
separate engineering coverage work or close the broader Wayfinder. TASK-00019 now has the account
shell, native MySQL-backed account transport, private first-admin setup and a locally verified HTTPS activation,
sign-in, reload and sign-out journey. It also verifies that an unconfirmed activation directs users to sign
in, without sending another activation. Independent Review accepted the first-admin candidate and QA passed.
For TASK-00020, the maintainer approved a narrow amendment to the original React Foundation `0.2.0` pin:
lock React Foundation `0.4.0` to retire unconfirmed password submissions, and AccessControl `0.12.0` to
separate a confirmed wrong current password from lost authority. No other lock entries are in scope.
[TASK-00020](../../tasks/archive/00020-TASK.md) completed password recovery and change with private capture and session
revocation. Independent Review accepted the candidate and QA passed all 13 scenarios.
[TASK-00033](../../tasks/archive/00033-TASK.md) completes the HTTP and browser routing follow-up, with independent
Review and HTTPS QA. [TASK-00034](../../tasks/archive/00034-TASK.md) then split the three password POST routes into thin
native actions without changing the browser or session contract. Independent Review accepted it and HTTPS QA
passed for both the original candidate and the follow-up PR revision. [TASK-00021](../../tasks/archive/00021-TASK.md)
completes own-session listing and revocation with independent Review acceptance and 12 passing QA scenarios.
All children are complete. Other-user administration remains outside this TICKET.
