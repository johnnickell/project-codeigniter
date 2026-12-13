# WF-001 — Released Package Contract Audit

**Labels:** `wayfinder:research`
**Mode:** AFK
**Status:** Open
**Gate:** Latest stable Fight Common and Fight AccessControl install together (AccessControl 0.12.0 excludes Common 2.0.0)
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

The [release compatibility check](../research/wf-001-latest-stable-pair.md) found Common 2.0.0 published, but
AccessControl 0.12.0 requires Common `^1.5.1`. The latest stable pair cannot install together. Wait for a compatible
stable AccessControl release, then recheck the latest stable pair and verify an isolated Composer install before
starting the audit. Do not fall back to Common 1.x without a new scope decision. This does not authorize a project
upgrade or change the downstream dependencies.
