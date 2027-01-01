# CodeIgniter Architecture Boundary

CodeIgniter owns application configuration, `Config\\Services` discovery, routing, controllers, views, Spark console entry points, and future framework adapters. Fight Common and Fight AccessControl remain public Composer dependencies; copied Domain or Application trees and unpublished-package internals are prohibited.

The public hello-world route, other explicit native routes and existing static assets take precedence. A final
native GET route serves the credential-free shell with HTTP 200, unless the caller explicitly prefers
`application/json` over the actual `text/html; charset=UTF-8` response. That request gets an HTTP 404 with a
top-level JSend object. A tie or wildcard alone keeps HTML. Unmatched non-GET requests do not enter the
fallback. React Router matches browser paths, including Not Found, without a second list in PHP.
CodeIgniter remains authoritative for account admission.
See the [first-admin runbook](docs/engineering/LOCAL_ACCOUNT.md) for routes and setup.

`App\\` remains mapped to `app/`; CodeIgniter-native controllers, configuration, and service discovery are not
relocated to another framework's layout. The named `home` route supplies URL-generation integration evidence;
the certification-only `/framework-support/receipt` alias is retired.

TASK-00007 retires framework-support receipt and dependency-lane certification. The starter verifies its behavior
and important public-package integrations, not a separate package-release receipt authority. Dependency
preparation is explicit; `./bin/build` checks the prepared runtime without installing or updating packages.
Production-profile checks use safe test credentials and intercepted provider transports; they are not evidence
of live delivery, deployment readiness, or a clean `--no-dev` installation.

## Stable consumer composition

The selected lock is CodeIgniter **4.7.7**, Common **2.2.0** and AccessControl **0.13.0**, with
HttpFoundation **8.1.9**.
`Config\\Services::fightTransactionalUnitOfWork()` passes the selected shared `db_connect()` connection to the
released `TransactionalUnitOfWork` adapter; no legacy `UnitOfWork` shim is needed. The tests demonstrate actual
SQLite commit/rollback and selected-connection transaction depth. Do not nest AccessControl handlers inside
another transaction: required writes must use the same actual connection and fences.

Only publish success after confirmed commit. Subscriber failure after commit cannot undo committed state.
The released adapter attempts rollback/status reset on callback failures and false status/commit returns,
preserving the original callback throwable even when cleanup fails. Thrown begin/status/commit errors propagate
without rollback/reset; a thrown commit clears only adapter activity, not connection state or an uncertain
outcome. Failed cleanup or lost acknowledgement requires connection recovery and authorized authoritative-state
reconciliation, not blind replay. Queue submission is not an atomic outbox; retries repeat full event fan-out.

## Super Admin bootstrap and activation boundaries

This sequence describes the implemented slice. Arrows are runtime calls, not static dependencies.

```text
Spark access:bootstrap:admin -> local synchronous CommandBus -> BootstrapSuperAdminHandler
  PostgreSQL installation guard + catalog + pending User and both Roles + marked grant + permanent evidence
  -> one commit -> pending result with original User ID
Spark access:bootstrap:invitation -> exact User and marked delivery read
  retry or resend -> recovery commit -> inspect current state
  deliver -> claim commit -> private local capture -> delivery outcome commit
Browser HTTPS -> native AccountApi -> origin and CSRF -> activation and session commit
  GET /api/v1/me -> native PermissionFilter -> current principal
```

- [`BootstrapAdministrator`](app/Commands/BootstrapAdministrator.php) takes the intended email and confirmation
  and retains the original User ID before synchronous dispatch. Both Spark commands verify the checkout's
  configured database name against the live PostgreSQL target. [`AccountBootstrapEvidence`](app/Persistence/AccountBootstrapEvidence.php)
  fences competing catalog, User and grant writes on the same connection. Any existing User closes setup,
  and the permanent record survives User and grant removal. The immutable policy preserves the installed Super Admin's grants and adds a
  permission-free member role.
- [`BootstrapInvitation`](app/Commands/BootstrapInvitation.php) uses the local QueryBus and requires explicit
  confirmation for any write to the exact current generation. Recovery preserves the bootstrap marker.
  Activation replacements share the User fence before reading the latest grant. Resend checks live PostgreSQL
  time after the row fences. The released delivery handler commits its claim
  before [`PrivateInvitationCapture`](app/Delivery/PrivateInvitationCapture.php) writes to the local mailbox.
  Both command buses are limited to the local Spark composition.
- [`AccountSessions`](app/Services/AccountSessions.php) passes validated input to released `UserAuthentication`
  and `SessionLifecycle`. The caller's transaction couples grant consumption, User authority and a new
  refresh session on activation. Login couples the new session and authority revision. The
  [`AccountSessionStore`](app/Persistence/AccountSessionStore.php) uses indexed credential digests, never raw
  refresh credentials, and compares the complete predecessor and revision for rotation or revocation.
  Fresh installations use PostgreSQL `READ COMMITTED` so a losing request can observe a concurrent winner.
- [`AccountPermission`](app/Filters/AccountPermission.php) delegates the matched route to the released native
  `PermissionFilter`. Its fresh bearer-derived request provider resolves actual current session, User, Role and
  Permission. The controller can only project the admitted request context. Role labels and browser history do
  not grant permission. The snapshot is confined to the short native PHP request, not reusable worker authority.
- [`AccountReads`](app/Services/AccountReads.php) binds CSRF proof to the exact origin, short expiry and Secure
  nonce cookie. Mutations require the exact HTTPS Origin. PHP may see an internal plain HTTP hop; don't expose
  that origin publicly. Neither admission nor native cookie serialization trusts client forwarding headers.
  The app sets exact `application/json` and `no-store` headers, as required by the released client, replacing
  CodeIgniter's default combined cache directives. The inherited Common JSend adapter double-encodes with
  this framework; it is unchanged. Account responses pass the envelope once or use AccessControl's native
  safe error responder. Missing configuration fails closed, and account API requests bypass the debug toolbar.

Password recovery and change add these transaction boundaries:

```text
1. HTTPS reset request -> explicit public route -> PasswordAction filter: origin/CSRF, validation, throttles, readiness
   -> RequestResetAction -> synchronous CommandBus -> ServiceAwareCommandRouter -> shared Fight container -> native handler service
   -> User fence + sealed reset generation (one commit) -> generic acknowledgement
2. Local Spark -> released delivery claim commit -> private mailbox -> delivery outcome commit
3. HTTPS reset submit -> explicit public route -> PasswordAction filter: origin/CSRF, validation, throttle
   -> CompleteResetAction -> PasswordManagement::resetPassword()
   -> User fence + consume grant + update password version + revoke sessions (one commit)
4. HTTPS change submit -> PasswordAction filter: origin, live Bearer permission, validation
   -> ChangePasswordAction -> PasswordManagement::changePassword()
   -> User + admitted session fences + update password version + cancel reset + revoke sessions (one commit)
```

The filter validates bounded JSON against each action's Fight declaration before the action receives typed
input. Login and activation validate their declarations after origin and CSRF admission. Account forms use the
[application-wide metadata endpoint](docs/engineering/LOCAL_TOOLING.md#export-form-metadata).
Only the reset request enters the command pipeline, carrying a checked email. The released router uses
`Config\Services::fightServiceContainer()`, the shared Fight Common container. Its handler factory delegates to
CodeIgniter's native service registry, which still owns construction and lifetime.
Registration and request admission use the same local staging readiness check. Throttled, unconfigured and
production requests still receive generic acknowledgement without dispatch or staging. Redemption and change
call the released password service directly so passwords and reset credentials never enter command payloads.

The reset grant store validates complete predecessor state against the latest indexed generation. Claim and
outcome writes require the issuing User authority; cancellation erases recoverable material in the same
transaction as a password-version change. Public redemption does not restore or modify the browser session.
A successful password change expires the account's browser refresh cookie. A confirmed current-password
mismatch returns `409` only after rechecking the admitted session under the same User and session fences.
Missing, stale or lost authority still requires authentication. Neither operation issues credentials.
The private mailbox only writes from local Spark; production serves the routes but does not stage local
reset delivery or invoke capture.

Own-session requests reuse the native route permission filter and its Bearer-derived principal. The list
query uses the admitted account and session IDs, never client-supplied owner or current-session fields.
The store counts and selects usable sessions in one SQL snapshot, orders by creation time and ID, and applies
paging before joining digest history. The browser receives only the safe projected View with UTC timestamps.
The revoke route requires its own permission and exact HTTPS Origin; it rejects the current session with a
logout conflict and treats foreign targets as missing. The released revoke handler rechecks target usability
and ownership, commits the conditional replacement on the native connection, and emits the event after
commit. The shared session page confirms the action and refetches without automatically replaying it.

```text
Shared Active Sessions page -> CodeIgniter routes -> native permission filter (live Bearer principal)
  GET    + READ_OWN_SESSIONS   -> ListActiveSessions handler -> native scoped SQL -> safe paged View
  DELETE + DELETE_OWN_SESSIONS -> same-origin, eligible own target -> synchronous CommandBus
                               -> RevokeSession handler -> native conditional commit -> revocation event
                               -> success response -> page refetches its list

Exact Git registration -> fight-project -> one Compose stack and optional verified HTTPS route
  CodeIgniter owns Compose services, mounts and readiness; Agent OS owns selection and retirement
```

The [routes](app/Config/Routes.php), [session service](app/Services/AccountOwnedSessions.php), and
[native service registry](app/Config/Services.php) own the HTTP and package wiring. The
[local tooling runbook](docs/engineering/LOCAL_TOOLING.md#worktree-layout-support) describes the managed
selection. It does not authorize HTTPS enrollment.

The diagrams omit public schemas, most failure branches, the shared ingress implementation and out-of-scope journeys.
Transaction boundaries and header compatibility are separate from independent acceptance and production deployment.

StreamId tuple/hash/JSON migration consequences are documented in the [README](https://github.com/johnnickell/project-codeigniter/blob/dbfe843f547000a5ce96eb6f1a80ad4064045a6a/README.md#stable-package-baseline).

## Users directory and status changes

```text
Shared Users UI -> native CodeIgniter routes -> live Bearer permission
  GET  + READ_USERS                 -> released safe User view -> count and page in one SQL statement
  POST + operation-specific access -> released status handler -> actor, session and target write locks
                                     -> user, related authority and typed audit in one commit
                                     -> post-commit event -> authorized UI refetch
```

[`AccountUsers`](app/Services/AccountUsers.php) maps the published `/api/v1` contract. The directory count
and stable page come from one statement, including when the page is empty. The native permission filter checks
reads separately from each status operation. [`AccountUserLifecycleFence`](app/Persistence/AccountUserLifecycleFence.php)
re-resolves authority after locking the actor and session, then locks the target before the repository compares
its complete predecessor. The schema's unique role assignment keeps the single managed Super Admin protected;
any future role-assignment expansion must revisit this fence. The released handler owns lifecycle transitions,
related session/reset or activation writes, and audit on the same connection. A post-commit failure is not
proof of rollback. The shared client re-reads; it does not replay the mutation.

## Maintained native dependency checks

[`PasswordAction`](app/Filters/PasswordAction.php) checks the matched method's Fight `Validation` form and
explicit public or `RequiresPermission` mode before passing validated input by native request identity.
Signed-in change reuses the existing native permission adapter and passes the admitted principal into the
released service; it does not grant authority or replace the write-time checks. Each action uses the existing
HTTP response helpers for JSend, status and cookies. Missing or conflicting declarations fail closed.

`deptrac.yaml` separates native controllers, password HTTP, HTTP projections, permission, persistence and
composition. The password actions can use the released AccessControl use cases and the native password
factory with the admitted principal. The shell uses the released Accept-header parser, not a route matcher.
Configuration owns concrete wiring; HTTP, framework views, persistence and delivery stay outside Application
and Domain. `StarterGreeting` still has no outward dependencies.

There is no owned Domain/Application today; the checks enforce the current adapter edges, not empty layers.
When the starter owns a use case, Domain may use the released Domain contracts but never outer host code.
Application may coordinate owned Domain and released use cases/ports without depending on host HTTP, persistence,
delivery or framework code. Adapters may depend inward, not the reverse. Add reviewed collectors and rules for
new layers when needed. Common Domain, Application and Adapter remain distinct external layers; unclassified
source fails the unassigned-token check.

Reusable router, Guzzle, Twig and local-storage collaborators now use native shared registrations. Queue delivery
still traverses the synchronous pipelines; selected connection/request/response lifecycles remain native.
Dependency analysis cannot resolve dynamic service/view names or prove transaction, authorization or package
ownership semantics. Review these explicitly. [PHP standards](planning/agents/php-standards.md) owns scan paths,
precise tool adaptations/exceptions and their revisit triggers. No runtime analysis shim or second container is
introduced.
