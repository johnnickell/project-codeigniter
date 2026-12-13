# Wayfinder Maps

Maps chart uncertain destinations before EPIC/TICKET/TASK decomposition. A map indexes decision tickets, not a
second store of decisions. Start with its authored Frontier; generated state below comes from the map records.

<!-- planning:maps -->
| Map | Status |
|---|---|
| [codeigniter-access-control-application-map](codeigniter-access-control-application-map.md) | Active |
<!-- /planning:maps -->

## Current frontier and adoption context

[WF-002 — CodeIgniter Local Development Runtime Contract](tickets/WF-002-codeigniter-local-development-runtime-contract.md)
is Closed: Fight Agent OS supports the primary Mailpit HTTPS route. CodeIgniter runtime adoption and browser
verification remain separate.

The active map's [frontier](codeigniter-access-control-application-map.md#frontier) is now
[WF-001 — Released Package Contract Audit](tickets/WF-001-released-package-contract-audit.md). The maintainer
chose the latest stable releases, but [AccessControl 0.12.0 excludes Common 2.0.0](research/wf-001-latest-stable-pair.md).
The audit waits for a compatible stable release. See the [TASK Board](../tasks/BOARD.md) and [Roadmap](../ROADMAP.md) for other work.

Use `_MAP_TEMPLATE.md` and `tickets/_WAYFINDER_TICKET_TEMPLATE.md`; `research/` contains evidence, not parallel
decisions. Archive only by explicit request through `./bin/archive-planning`, after the map/decisions are Closed,
its frontier is empty, and its implementation handoff is linked. [Archived maps](archive/maps/README.md).
