# CodeIgniter Architecture Boundary

CodeIgniter owns application configuration, `Config\\Services` discovery, routing, controllers, views, Spark console entry points, and future framework adapters. Fight Common and Fight AccessControl remain public Composer dependencies; copied Domain or Application trees and unpublished-package internals are prohibited.

The bootstrap keeps the public hello-world seam. CodeIgniter serves the credential-free browser shell only
for GET `/login`, `/activate`, `/account`, `/account/password`, `/reset-password` and `/reset-password/complete`. React owns
history and hosts the published account components. API paths, assets, other methods and operational paths
never fall back to the shell. CodeIgniter owns the account transport and keeps session and permission
admission on the server. See the [first-admin runbook](docs/engineering/LOCAL_ACCOUNT.md) for routes and setup.

`App\\` remains mapped to `app/`; CodeIgniter-native controllers, configuration, and service discovery are not
relocated to another framework's layout. The named `home` route supplies URL-generation integration evidence;
the certification-only `/framework-support/receipt` alias is retired.

TASK-00007 retires framework-support receipt and dependency-lane certification. The starter verifies its behavior
and important public-package integrations, not a separate package-release receipt authority. Dependency
preparation is explicit; `./bin/build` checks the prepared runtime without installing or updating packages.
Production-profile checks use safe test credentials and intercepted provider transports; they are not evidence
of live delivery, deployment readiness, or a clean `--no-dev` installation.

## Stable consumer composition

The selected lock is CodeIgniter **4.7.7**, Common **1.5.3** and AccessControl **0.12.0**, with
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

## First-admin request and commit boundaries

This sequence describes the implemented slice. Arrows are runtime calls, not static dependencies.

```text
1. Spark -> FirstAdministrator -> AccountPolicy + User + ActivationGrant (one commit)
2. Released delivery handler -> grant claim commit -> PrivateInvitationCapture -> outcome commit
3. Browser HTTPS -> CodeIgniter AccountApi -> origin/CSRF -> released account/session operations
4. GET /me -> native PermissionFilter -> live session + user + role/permission -> safe principal
```

- [`FirstAdministrator`](app/Services/FirstAdministrator.php) takes the initial managed role reservation
  under a conditional write. It commits the pending user and encrypted invitation with the reservation.
  The released delivery handler claims before invoking [`PrivateInvitationCapture`](app/Delivery/PrivateInvitationCapture.php)
  and separately records the outcome. The local capture never opens a mail connection. No HTTP caller can
  reserve an administrator or read capture. [`AccountPolicy`](app/Persistence/AccountPolicy.php) defines one
  immutable initial role and permission; managed and custom catalog writes are not part of this slice.
- [`AccountSessions`](app/Services/AccountSessions.php) passes validated input to released `UserAuthentication`
  and `SessionLifecycle`. The caller's transaction couples grant consumption, User authority and a new
  refresh session on activation. Login couples the new session and authority revision. The
  [`AccountSessionStore`](app/Persistence/AccountSessionStore.php) uses indexed credential digests, never raw
  refresh credentials, and compares the complete predecessor and revision for rotation or revocation.
  Configure MySQL `READ COMMITTED` so a losing request can observe a concurrent winner.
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
1. HTTPS reset request -> origin/CSRF, bounded form, local throttle -> released request handler
   -> User fence + sealed reset generation (one commit) -> generic acknowledgement
2. Local Spark -> released delivery claim commit -> private mailbox -> delivery outcome commit
3. HTTPS reset submit -> origin/CSRF -> released PasswordManagement
   -> User fence + consume grant + update password version + revoke sessions (one commit)
4. HTTPS change submit -> origin/live Bearer permission -> released PasswordManagement
   -> User + admitted session fences + update password version + cancel reset + revoke sessions (one commit)
```

The reset grant store validates complete predecessor state against the latest indexed generation. Claim and
outcome writes require the issuing User authority; cancellation erases recoverable material in the same
transaction as a password-version change. Public redemption does not restore or modify the browser session.
A successful password change expires the account's browser refresh cookie. A confirmed current-password
mismatch returns `409` only after rechecking the admitted session under the same User and session fences.
Missing, stale or lost authority still requires authentication. Neither operation issues credentials.
The private mailbox only writes from local Spark; production serves the routes but does not stage local
reset delivery or invoke capture.

The diagrams omit public schemas, failure branches, the shared ingress implementation and out-of-scope journeys.
Transaction boundaries and header compatibility are separate from independent acceptance and production deployment.

StreamId tuple/hash/JSON migration consequences are documented in the [README](README.md#stable-package-baseline).

## Maintained native dependency checks

TASK-00015 enforces the current responsibility map through `deptrac.yaml`: controllers depend on framework,
logging and presentation support; `StarterGreeting` has no outward dependencies. The account HTTP layer
owns public form projections, session transport and the safe principal read. Native permission delegation,
account setup, security and persistence use their selected AccessControl ports. Configuration is the concrete composition root;
views and native procedural registration remain explicit outer seams. Common Domain,
Application and Adapter contracts are separate external layers, not a universal `Fight\\` allowance. There is no
owned Domain/Application layer today. New unclassified source fails the unassigned-token check and needs a
reviewed responsibility/ruleset rather than a catch-all collector.

Reusable router, Guzzle, Twig and local-storage collaborators now use native shared registrations. Queue delivery
still traverses the synchronous pipelines; selected connection/request/response lifecycles remain native.
Dependency analysis cannot resolve dynamic service/view names or prove transaction, authorization or package
ownership semantics. Review these explicitly. [PHP standards](planning/agents/php-standards.md) owns scan paths,
precise tool adaptations/exceptions and their revisit triggers. No runtime analysis shim or second container is
introduced.
