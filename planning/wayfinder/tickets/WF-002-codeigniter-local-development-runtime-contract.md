# WF-002 — CodeIgniter Local Development Runtime Contract

**Labels:** `wayfinder:grilling`
**Mode:** HITL
**Status:** Open
**Frontier:** Current
**Gate:** Fight Agent OS support for the local Mailpit HTTPS hostname
**Map:** [CodeIgniter AccessControl Starter Application](../codeigniter-access-control-application-map.md)
**Depends on:** —

## Question

What local-development runtime contract makes the complete CodeIgniter starter understandable, healthy,
and persistent where intended, with one primary runtime and opt-in isolated worktree runtimes behind local HTTPS?

## Must decide

- Define the Compose services and responsibilities for Nginx, PHP-FPM, PHP-CLI workers, MySQL, Redis, Cron scheduling,
  private Mercure, Dockerized Node asset development, and one-shot maintenance commands.
- Define the `.env.example` contract, safe local defaults, secret placeholders, generated-key handling, and which
  values are shared by containers, browser tooling, wrappers, and host-facing documentation.
- Define startup ordering, health checks, readiness criteria, restart behavior, graceful shutdown, and
  operator-visible failure modes for each long-running service.
- Define host ports, internal networks, bind mounts, named volumes, persistence and cleanup policy, source and
  asset mounts, and cross-container ownership/permission behavior.
- Define clean-clone bootstrap and the contracts of `./bin/composer`, `./bin/phpunit`, `./bin/up`, `./bin/down`,
  `./bin/exec`, and `./bin/build` for the primary runtime and explicitly selected isolated worktrees.
- Define the local-only HTTPS browser route for Mailpit without publishing SMTP or the Mailpit service port.
- Separate local-development certification from production deployment, distribution, and availability claims.
- Keep Swagger UI and operational dashboards local-only by default and fail closed outside development.

## Resolution boundary

This ticket may settle the local Docker topology and operator contract without knowing the package API surface.
It may not add services, images, environment variables, volumes, runtime code, or wrappers. It does not select or
certify production infrastructure.

## Resolution

Open. The original interview accepted the runtime policy while deferring worktree runtimes and awaiting the
Fight Agent OS proxy contract. The maintainer has since brought isolated worktree runtimes into scope,
accepted the supplier's current HTTPS naming, and required browser access to the Mailpit inbox. The contract
is available; the Mailpit route remains open. This is a planning decision, not implementation authority or
proof of runtime readiness.

### Accepted runtime policy

1. **Complete default startup.** `./bin/up` starts project Nginx, PHP-FPM, MySQL, Redis, PHP-CLI workers,
   Cron scheduling, and private Mercure together. Node's development server is opt-in; asset builds and
   maintenance commands run as one-shot containers.
2. **Shared proxy ingress.** The supplier's Nginx terminates browser TLS and verifies TLS to the selected
   gateway over `fight-local-ingress`. Only the gateway joins that bridge. Application infrastructure stays
   private; publish no project host ports by default. The primary app uses `local.project-codeigniter.dev`.
   API, private Mercure, and optional frontend development traffic go through the app gateway. DNS, trust,
   and project certificate preparation stay explicit operator actions.
3. **Isolated worktree runtimes.** Allow opt-in isolated runtimes with separate Compose identity and data.
   Use generated identities, not custom slugs. Existing `fight-wt-<hash>` values identify Compose projects;
   the current supplier's enrolled HTTPS names are `task-NNNNN-<10-hex-UUID-hash>.local.project-codeigniter.dev`.
   Keep both formats as they are; the Compose identity is not a browser hostname.
4. **Persistent data and explicit cleanup.** Ordinary `./bin/down` preserves local application data. MySQL data
   survives shutdown, and generated dependencies/assets survive container recreation. Deletion requires an
   explicit destructive operation, not ordinary shutdown. Redis durability depends on whether it owns
   disposable cache or durable queue state and remains with
   [WF-007](WF-007-async-scheduling-realtime-contract.md).
5. **Separate startup, setup, and verification.** `./bin/up` builds/starts containers and reports readiness or
   actionable failures. Dependency installation, migrations, key generation, and administrator bootstrap are
   explicit setup commands, never hidden startup side effects. `./bin/build` verifies an already-prepared
   environment without installing dependencies or repairing state.
6. **Explicit configuration and secrets.** A committed `.env.example` will document safe development defaults
   and clearly marked secret placeholders. Actual secrets and generated keys stay ignored by Git. A clean
   clone requires explicit secret setup before security-dependent services become ready; missing required
   secrets produce actionable errors rather than insecure fallbacks. Swagger UI and operational dashboards
   remain development-only and disabled outside development.
7. **Visible failures and graceful shutdown.** Use service-specific health checks and a bounded startup wait.
   Failure to reach required readiness returns nonzero, identifies unhealthy services, and explains how to
   inspect logs. Permit bounded retries for transient failures, not endless restart loops concealing bad
   configuration. Normal shutdown lets workers finish in-flight work within a documented grace period.
   Exact probes, thresholds, and timings require implementation verification.
8. **Containerized developer tooling.** Repository-owned wrappers are the supported entry points; no host PHP,
   Composer, or Node installation is required. FPM, workers, scheduling, and maintenance use a consistent PHP
   version and extension set. Bind-mount editable source, retain editable `client/` source and assets under
   `public/dist/`, and avoid root-owned generated files so host users can edit them.
9. **Deliberate image upgrades.** Retain the current PHP 8.5 baseline unless package qualification requires a
   change. Pin runtime images to reviewed versions/digests rather than floating `latest` tags. Image upgrades
   are deliberate, verified maintenance, not silent normal-startup changes. Select and verify exact versions
   for added services during implementation compatibility checks; none are qualified by this decision.

10. **Mailpit browser access.** The operator must be able to open the local inbox at
    `https://mail.local.project-codeigniter.dev`. Keep Mailpit and SMTP private; expose only the browser
    inbox through a local-only HTTPS route. This does not approve production or per-worktree inbox routes.

### Remaining gate and follow-up

- Agree with the Fight Agent OS ingress owner on a supported route for the Mailpit hostname. The supplier
  [route template](https://github.com/johnnickell/fight-agent-os/blob/e0c6ff8b42f6233db3b6d20913c0658389840c0f/etc/docker/ingress/routes.tmpl#L1-L9)
  admits the enrolled base and generated TASK hostnames, not the `mail` label. DNS and a wildcard certificate
  do not add a route. Do not bypass admission or publish Mailpit directly to make it work.
- The maintainer will look into adding this route upstream for enrolled projects. The supplier documents
  [ingress and TLS ownership](https://github.com/johnnickell/fight-agent-os/blob/e0c6ff8b42f6233db3b6d20913c0658389840c0f/docs/engineering/LOCAL_INGRESS.md)
  and [enrollment and checkout naming](https://github.com/johnnickell/fight-agent-os/blob/e0c6ff8b42f6233db3b6d20913c0658389840c0f/docs/engineering/LOCAL_DOMAINS.md).
  CodeIgniter's [enrollment adapter](../../../docs/engineering/LOCAL_TOOLING.md#automatic-local-domain-registration)
  is documented; no live enrollment or browser readiness for these names was verified.
- Concrete image pins, environment variable names, mounts/ownership mechanics, clean-clone command sequence,
  readiness probes/timings, and destructive-cleanup syntax must be documented and verified in later authorized
  implementation. The accepted policies above constrain those details; this checkpoint does not invent them.
- Redis durability remains a downstream WF-007 decision, not an implied cache-only or durable-queue guarantee.
- No EPIC, requirement TICKET, implementation TASK, runtime configuration, dependency, wrapper, or service was
  created or changed by this decision. No runtime test, package qualification, or deployment readiness is claimed.
