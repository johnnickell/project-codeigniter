# WF-001 — Released Package Contract Audit

**Labels:** `wayfinder:research`
**Mode:** AFK
**Status:** Open
**Map:** [CodeIgniter AccessControl Starter Application](../codeigniter-access-control-application-map.md)
**Depends on:** —

## Question

What complete public contract do the requested released package versions expose, and which capabilities belong at
an HTTP, CLI, worker, or composition-only boundary in this CodeIgniter starter?

## Must decide

- Audit installed release artifacts, public documentation, and exported symbols without treating package
  internals, development revisions, or another starter's interpretation as consumer authority.
- Inventory every public authentication, account lifecycle, user, role, permission, grant, session,
  managed-policy, Agent, notification, audit, transaction, and publication capability.
- Record every public command, query, service, port, value object, event, result, error, and semantic guarantee
  that downstream CodeIgniter adapters must preserve.
- Classify each capability as HTTP, CLI, worker, composition-only, or deliberately unsupported, with an explicit
  reason for any unsupported surface.
- Identify package-version compatibility constraints and genuine omissions without inventing project-owned
  Domain or Application behavior to fill them.

## Resolution boundary

This ticket may settle the authoritative released consumer surface and its initial boundary classification. It
may not choose CodeIgniter routes, Spark commands, persistence mappings, filters, queue topology, UI coverage, or
implementation TASKs. It cannot close from a branch, alias, candidate commit, unpublished tree, or inferred
future release contents.

## Resolution

Open. The maintainer chose the latest stable releases of both packages, superseding the original
Common v1.2.0 / AccessControl v0.2.0 pins and the [earlier v1.4.0 / v0.8.0 proposal](../research/2026-10-24-latest-stable-fight-baseline.md).

The [earlier compatibility check](../research/wf-001-latest-stable-pair.md) found that AccessControl 0.12.0
excluded Common 2.0.0. [TASK-00003](../../tasks/archive/00003-TASK.md#engineering-result-before-independent-review)
then installed the published AccessControl 0.13.0 and Common 2.0.0 together in isolation. The compatibility
hold no longer applies to this exact pair. The full exported-contract inventory and boundary classification
remain open. This does not authorize upgrading the project or change the installed starter dependencies.
