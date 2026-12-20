---
id: TICKET-00013
epic: EPIC-00003
title: Manage custom Roles and browse Permissions
status: needs-info
---

# Manage custom Roles and browse Permissions

## Problem statement

Administrators need to inspect existing authority and manage custom Roles and eligible grants without changing
managed policy or Permission definitions. User role assignment needs a safe catalog of available Roles.

## Solution and boundaries

Deliver Roles and Permissions tables and safe details through the published shared React UI and compatible
`/api/v1`. Provide the Role catalog contract needed by [TICKET-00012](00012-TICKET.md), safe Role permission
membership reads, custom Role creation/rename/removal, and eligible Permission grant/revoke. Managed Roles and
Permission definitions are read-only. Do not delete assigned Roles, introduce new policy or add Access Control
search or filters. Host navigation and page composition remain CodeIgniter-owned.

Use [TICKET-00011](00011-TICKET.md)'s account session, native admission and persistence baseline. The catalog
contract is needed for Users role assignment; delivery of these screens does not depend on Users administration.

## Use cases

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Find a Role or Permission and return to a list | N/A: read only | Authorized Role and Permission lists and details; Role permission membership | N/A: read only | Safe records and restorable table state without a write |
| Maintain a custom Role | Create, rename or remove an eligible Role | Current Role, revision and applicable membership | Existing Role events where emitted | Committed change and fresh authoritative view |
| Change a custom Role's grants | Grant or revoke an eligible Permission | Current Role permission membership and Permission details | Existing grant/revocation events where emitted | Committed grant changes and refreshed displayed authority |

## Validation and permissions

Enforce separate native read authorities for Roles and Permissions and both where the membership contract
requires them. Enforce exact operation and target authority for writes, with a fresh check at the write boundary.
Require confirmation and revision checks where contracted. Reject edits to managed Roles, ineligible grants and
removal of assigned Roles. Return safe no-store Views and distinguish missing, denied and stale results. Confirm
mutations and refetch committed state instead of replaying an uncertain write.

Validate bounded paging and `Name`, `ID` and `Created` ordering. Order the authorized set before pagination,
with stable ties and consistent rows/counts, including empty pages. Preserve `Created asc` for direct API callers
who omit sort, while the released UI requests `Name asc` by default for both tables. Restore supported table
state on reload, deep links and Back/Forward without losing unrelated host URL options.

## Acceptance and evidence

- The real CodeIgniter HTTPS browser shows safe, separately authorized Roles and Permissions; tables restore
  paging and sort state and expose no search or filters. The Role catalog supports the Users membership contract.
- Browser and backend checks prove confirmed custom Role and eligible grant changes, server refetch, stale
  handling and direct denial. Rejected changes do not alter state; managed Roles and Permission definitions
  remain protected. Prove whole-set ordering, stable ties and consistent counts from CodeIgniter persistence.
- Record CodeIgniter-owned backend and browser results, Unit-only production coverage for owned behavior,
  normal `./bin/build`, planning and diff checks, and independent Review and QA. Exercise the production route
  boundary with safe test configuration; neither a deployment nor hosted mail is in scope.

## TASKs

<!-- planning:children -->
| ID | Title | Status |
|---|---|---|
| [TASK-00026](../tasks/00026-TASK.md) | Browse Roles and Permissions | needs-info |
| [TASK-00027](../tasks/00027-TASK.md) | Maintain custom Roles and their grants | needs-info |
<!-- /planning:children -->

## Decisions and progress

The maintainer approved both TASKs above under [EPIC-00003](../epics/00003-EPIC.md). The read-only catalogs
come first and supply the Role catalog dependency for [Users role assignment](../tasks/00024-TASK.md). Custom
Role and grant writes follow independently of Users administration. The broader Wayfinder remains open and does
not gate this slice. Implementation has not started. Hold both TASKs until after the
[bootstrap cutover](../tasks/00046-TASK.md) and until the corresponding read and write TASKs under
[Access Control TICKET-00072](https://github.com/johnnickell/fight-access-control/blob/90f24c46d18f04176dd13f97849aae1c30d90461/planning/tickets/00072-TICKET.md)
provide the qualified public package revision and matching use-case evidence. Keep CodeIgniter's native
admission, page composition and parity checks. Reconcile older MySQL references with the
[fresh PostgreSQL target](../tasks/00047-TASK.md) when resuming.
