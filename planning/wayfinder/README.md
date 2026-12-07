# Wayfinder Maps

Maps chart uncertain destinations before EPIC/TICKET/TASK decomposition. A map indexes decision tickets, not a
second store of decisions. Start with its authored Frontier; generated state below comes from the map records.

<!-- planning:maps -->
| Map | Status |
|---|---|
| [codeigniter-access-control-application-map](codeigniter-access-control-application-map.md) | Active |
<!-- /planning:maps -->

## Current frontier and adoption context

The CodeIgniter AccessControl application's authored runtime-decision frontier remains
[WF-002](tickets/WF-002-codeigniter-local-development-runtime-contract.md). The Fight Agent OS ingress contract
is available, and the maintainer accepted its current worktree HTTPS names. The decision remains Open pending
upstream support for a local Mailpit HTTPS hostname.
The map's older v0.2.0 package-audit baseline needs its owner's acceptance of the
[dated reconciliation proposal](research/2026-10-24-latest-stable-fight-baseline.md) from completed investigation
[TICKET-00006](../tickets/00006-TICKET.md). The maintainer subsequently accepted Common v1.4.0 / AccessControl
v0.8.0 and the narrow HttpFoundation 8.1.9 refresh under [TICKET-00008](../tickets/00008-TICKET.md).
[TASK-00014](../tasks/00014-TASK.md) implements that baseline with local consumer verification; independent
Review and applicable QA remain outstanding. This is not acceptance of the map's new audit baseline and does
not change the package-audit gate. Repository-wide current priority and unfinished adoption are visible on
the [TASK Board](../tasks/BOARD.md) and [Roadmap](../ROADMAP.md).

Use `_MAP_TEMPLATE.md` and `tickets/_WAYFINDER_TICKET_TEMPLATE.md`; `research/` contains evidence, not parallel
decisions. Archive only by explicit request through `./bin/archive-planning`, after the map/decisions are Closed,
its frontier is empty, and its implementation handoff is linked. [Archived maps](archive/maps/README.md).
