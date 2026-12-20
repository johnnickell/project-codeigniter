---
id: TICKET-00012
epic: EPIC-00003
title: Manage Users, invitations, and other users' sessions
status: needs-info
---

# Manage Users, invitations, and other users' sessions

## Problem statement

Administrators need to onboard people, recover pending delivery, manage access and revoke other users' sessions
without bypassing server authority, corrupting managed policy or exposing private account data.

## Solution and boundaries

Deliver real persisted user administration through the published shared React UI and the compatible `/api/v1`
contract. Provide the Users table and safe details, ordinary and explicitly confirmed elevated invitations,
inspection and recovery of committed delivery work, user enable/disable/restore, eligible Role membership
changes and other-user session inspection and revocation. Allow address correction only for eligible unaccepted
invitations. Do not expose activated-account email change, HTTP user deletion, Agent/HMAC or real mail.

Use [TICKET-00011](00011-TICKET.md)'s account session, native permission admission, managed-policy baseline,
persistence and local capture. Users role assignment also needs the Role catalog contract owned by
[TICKET-00013](00013-TICKET.md); other Users journeys do not wait for the Roles and Permissions screens.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Find and return to a user | N/A: read only | Authorized Users list and safe detail | N/A: read only | Supported table state survives reload, detail/back and browser history |
| Invite or recover delivery | Issue ordinary or confirmed elevated invitation; retry, resend or correct eligible pending delivery | Invitation and committed delivery state | Existing invitation and delivery events where emitted | Persist account and required audit/work; capture mail locally without blindly creating another account |
| Manage user access | Enable, disable, restore to an eligible state, assign or remove an eligible Role | Current user, role membership and Role catalog | Existing user lifecycle and role membership events where emitted | Committed, authorized state is refetched by the UI |
| Inspect or revoke another user's session | Revoke with a restricted audit reason | Safe paged list of the target's active sessions | Existing session revocation event where emitted | Revocation and required audit commit together; affected session loses access |

## Validation and permissions

Enforce separate native server permissions by operation and target, with fresh authority at the write boundary.
Protect managed Roles, self/admin separation and the last active Super Admin. Require explicit confirmation and
separate authority for elevation; enforce the reference restrictions on managed Super Admin membership. Other-user
session management requires live managed Super Admin authority in addition to the operation permission. Validate
and record the required short revocation reason in restricted audit; never return it in public Views. Keep no-store
safe errors and distinguish eligibility, stale state and uncertain outcomes. Refetch authoritative state rather than
replay uncertain mutations.

Validate list inputs and permit only the contracted paging and `ID`/`Created` ordering. Order the authorized
set before paging, stabilize ties, and return consistent rows/counts including empty pages. Preserve unrelated
host URL options. No Access Control search or filters in the UI or API.

## Acceptance and evidence

- On real CodeIgniter HTTPS, the shared UI lists and opens Users, preserves supported table and history state,
  and proves persisted lifecycle, membership and invitation actions with confirmation and refetch.
- Captured local mail and backend state prove invitation issuance and pending recovery. Correction is limited to
  eligible pending work. Incomplete delivery is distinguishable from success and does not create duplicate users.
- Backend checks prove direct denial, no rejected or stale write effects, protected self/last-admin/managed Role
  boundaries, and atomic session revocation with restricted audit. The browser confirms stale access is cleared.
- Record CodeIgniter-owned backend and browser results, Unit-only production coverage for owned behavior,
  normal `./bin/build`, planning and diff checks, and independent Review and QA. Exercise the production route
  boundary with safe test configuration; no production delivery or deployment claim.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00022](../tasks/00022-TASK.md) | Browse Users and manage account status | done |
| [TASK-00023](../tasks/00023-TASK.md) | Invite users and recover pending delivery | needs-info |
| [TASK-00024](../tasks/00024-TASK.md) | Manage a user's Role membership | needs-info |
| [TASK-00025](../tasks/00025-TASK.md) | Inspect and revoke another user's sessions | needs-info |
<!-- /planning:children -->

## Decisions and progress

The maintainer approved the four TASKs above under [EPIC-00003](../epics/00003-EPIC.md). User status and
invitation recovery build independently on the account baseline. Membership also depends on the
[Role catalog TASK](../tasks/00026-TASK.md), not Role or grant writes. Other-user session management reuses the
Users detail and own-session TASKs. The broader Wayfinder stays open and does not gate this slice.
[TASK-00022](../tasks/00022-TASK.md) completes the directory and status slice with independent Review
acceptance and HTTPS QA. Keep that accepted directory and status behavior in place. The three unfinished TASKs
are held until after the [bootstrap cutover](../tasks/00046-TASK.md) and their matching supplier evidence:
[Access Control TICKET-00067](https://github.com/johnnickell/fight-access-control/blob/90f24c46d18f04176dd13f97849aae1c30d90461/planning/tickets/00067-TICKET.md)
for invitations, [TICKET-00072](https://github.com/johnnickell/fight-access-control/blob/90f24c46d18f04176dd13f97849aae1c30d90461/planning/tickets/00072-TICKET.md)
for Role membership, and [TICKET-00070](https://github.com/johnnickell/fight-access-control/blob/90f24c46d18f04176dd13f97849aae1c30d90461/planning/tickets/00070-TICKET.md)
for other-user sessions. Each TASK owns its remaining CodeIgniter wiring and parity checks. Reconcile new
persistence work with the [fresh PostgreSQL target](../tasks/00047-TASK.md) when resuming; retain completed
MySQL evidence.
