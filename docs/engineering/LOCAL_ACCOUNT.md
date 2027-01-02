# First-admin setup and verification

Use the enrolled **HTTPS** origin and a disposable database. The loopback HTTP listener is only for the
starter smoke check. Never send a password, invitation or access credential there.

## Fresh PostgreSQL bootstrap

The local operator uses Spark to prepare one pending first Super Admin and runs a separate
Spark invitation command to inspect, capture or recover its exact activation delivery.
Keep this procedure on the selected checkout's fresh PostgreSQL store. Existing PostgreSQL and
MySQL databases require their original application and setup procedure.

## Prepare the selected checkout

1. Follow [local QA and shared HTTPS](LOCAL_TOOLING.md#local-qa-and-shared-https). Start or reuse the stack
   for this exact checkout. Use its verified enrolled origin and normal certificate trust.
2. Run the locked installs and frontend build:

   ```sh
   ./bin/composer install --no-interaction --prefer-dist --no-progress
   npm ci
   npm run build
   ```

   Use Node 22 or newer. `npm ci` installs the exact public React Foundation and React Router versions in the lock.
   The frontend build includes TypeScript checking; assets go in ignored
   `public/assets/account/`. The PHP image provides the native PostgreSQL extension (`pgsql`), Sodium and Argon2id.
3. [Provision a private PostgreSQL database](#provision-a-private-postgresql-database) for this checkout.
4. In the selected checkout's ignored, mode-0600 `.env` (or equivalent secret injection), set the native
   `database.default.hostname`, `database.default.database`, `database.default.username` and
   `database.default.password`. For the Docker example, use `account-db` as the hostname. The connection
   defaults are the `Postgre` driver, port 5432, schema `public` and `DBDebug=false`. Set these account values:

   | Setting | Value |
   |---|---|
   | `accounttransport.origin` | Exact enrolled HTTPS origin without a trailing slash or an explicit default port. |
   | `accounttransport.csrfKey` | Private 32 random bytes, encoded as 64 lowercase hex characters. |
   | `accounttransport.accessKey` | A different key in the same format for account access-token signing. |
   | `accounttransport.invitationKey` | A third independent key in the same format. It seals activation material for local setup and User restoration. Keep it unchanged while staged activation material is retained. |
   | `accounttransport.resetKey` | Another independent key in the same format. It encrypts reset credentials staged for **private local capture**, not passwords or access tokens. Keep it unchanged while local delivery may need retry. |

   Set `CI_ENVIRONMENT = development` once in that ignored `.env` for ordinary local setup and recovery.
   Keep secrets out of commands, source, screenshots and logs. Missing required security settings fail closed.
   Keep separate synthetic browser or production-profile verification on `CI_ENVIRONMENT = production`
   without debug capture. The bootstrap and capture commands refuse production.

## Provision a private PostgreSQL database

Use PostgreSQL 17 with its default `READ COMMITTED` isolation. Create a new database from `template0` and
use its empty `public` schema with a dedicated, non-superuser database owner. Use 32 random bytes encoded
as 64 lowercase hexadecimal characters for the owner password. Generate it privately with
`openssl rand -hex 32`. Give the database a unique name for this checkout, for example
`ci4_accounts_abc123`. Verify the server, database name, owner and schema against the new allocation before
setting the connection details. Existing PostgreSQL stores and MySQL installations are outside this fresh setup.
There is no supported in-place upgrade or data import.

For a local Docker preview, set `account_network` to the exact private network of the Compose project
returned by `fight-project`, and `account_db_container` to a unique container name for this preview.
Use `docker network inspect "$account_network"` to confirm the Compose project label and attached
checkout services. Start a disposable database on that one network with no published ports:

```sh
POSTGRES_PASSWORD="$(openssl rand -hex 32)" docker run --detach --rm \
  --name "$account_db_container" --network "$account_network" --network-alias account-db \
  --env POSTGRES_PASSWORD postgres:17-bookworm
docker exec "$account_db_container" pg_isready -h 127.0.0.1
docker exec -it "$account_db_container" psql -U postgres
```

After PostgreSQL accepts connections, create the owner and database inside `psql`. Substitute the name
chosen for this checkout and enter the generated owner password privately at the `\password` prompt.

```sql
CREATE ROLE ci4_accounts LOGIN;
\password ci4_accounts
CREATE DATABASE ci4_accounts_abc123 OWNER ci4_accounts TEMPLATE template0;
REVOKE CONNECT ON DATABASE ci4_accounts_abc123 FROM PUBLIC;
```

Record the disposable container name for teardown. The application connects as `ci4_accounts`, which
owns only its new database.

## Migrate and prepare the pending Super Admin

Run the guarded migration first from the selected checkout. Pass the exact database name from
provisioning. Spark uses the application's default connection, checks the expected PostgreSQL database,
its owner, isolation and empty `public` schema, then commits the native migrations and their history together.

```sh
./bin/spark account:migrate-fresh ci4_accounts_abc123
```

If the command exits nonzero, stop. Use only read-only inspection to verify the server, database name,
owner, schema and committed history. Keep any initialized database with its data. The Spark status command can
create a migration history table when it is missing, so run it only after the guarded migration exits successfully.

```sh
./bin/spark migrate:status
```

Verify that every account migration shows a batch. In the local development checkout, confirm the intended
email address and the database named in `database.default.database`. Setup and invitation operations check that
Spark is connected to that PostgreSQL database as its owner, using the `public` schema and `READ COMMITTED`.
They do not take a database argument or use a name supplied by the driver as the expected target. Use a synthetic
address in a local fixture:

```sh
./bin/spark access:bootstrap:admin first-admin@example.test --confirm
```

Any existing User closes setup, regardless of Role or status. Keep the printed User ID.
A successful command prepares one pending account with `ROLE_USER`
and `ROLE_SUPER_ADMIN`, a seven-day invitation and a permanent bootstrap record. The initial
Super Admin retains the existing version-controlled grants. The configured System identity
provides attribution. Capture and activation follow separately.

A nonzero exit means inspection is needed. Use the original User ID if one was printed,
especially when Spark could not confirm the outcome. The permanent record closes bootstrap
even if the account or invitation is later gone. Restore the database and its bootstrap record
together. If the record's retention cannot be verified, stop and escalate before attempting setup.

## Capture, recover and activate the invitation

Set `user_id` to the retained User ID, then inspect the invitation. The output distinguishes the
original delivery ID from the current User state, delivery ID, status and expiry. The current reads
may change between calls. Set `delivery_id` to the exact **current** delivery ID, not the original
one if the invitation has since been replaced. Writes targeting a stale ID are refused.

```sh
./bin/spark access:bootstrap:invitation "$user_id"
```

For due pending work, create the private directory if it does not exist. Verify it is a real
mode-0700 directory owned by the CLI user for this checkout. Run `deliver` for local capture:

```sh
mkdir -m 0700 writable/account-capture  # only if absent
./bin/spark access:bootstrap:invitation "$user_id" deliver "$delivery_id" --confirm
```

The handler commits its delivery claim before writing the mode-0600
`writable/account-capture/DELIVERY_ID.eml` file. A `delivered` status records local capture, not
mailbox arrival or activation. Check the file privately.

If capture could not be confirmed, inspect that User and delivery again before proceeding:

- For an unexpired retryable failure, correct the local capture issue, then run
  `./bin/spark access:bootstrap:invitation "$user_id" retry "$delivery_id" --confirm`.
  Inspect and deliver the same generation.
- For an unexpired permanent failure, run
  `./bin/spark access:bootstrap:invitation "$user_id" resend "$delivery_id" --confirm`.
  Inspect and deliver the successor using its new ID. It keeps the original User and gets a
  new seven-day expiry. Recovery success confirms recording the change, not delivery.
- At or after expiry, escalate. This procedure allows setup once. Changing the address requires
  a separate operator decision outside bootstrap recovery.

Open the captured link only on the verified enrolled HTTPS origin. Set a password, sign out,
sign in directly at `/login`, reload `/account` and sign out again. Keep the invitation fragment
out of logs, screenshots and issue text. The public frontend retires it from the URL. Browser
activation uses the persisted grant and browser signing keys. Retain the activation staging key
while capture or recovery is pending.

If the browser cannot confirm activation, the form clears the invitation and password fields
and links to `/login`. Check access by signing in. If sign-in fails, contact the operator. An
absent User, missing invitation or failed read does not establish that setup rolled back.

## Issue and capture an ordinary invitation

The [HTTP contract](invitations.openapi.json) requires a live Bearer User with `INVITE_USERS` and the exact
configured HTTPS Origin. Send only `email`. The response identifies the pending User, not the delivery.
If recording cannot be confirmed, retain the returned User ID and do not resubmit. The starter does not
provide ordinary invitation inspection; operators need a separately authorized exact lookup to reconcile it.

On the selected development checkout, `./bin/spark account:capture-invitations` processes up to 20 due
activation deliveries in the existing private mode-0700 `writable/account-capture/`. The bootstrap generation
stays with its separate command. The worker claims existing work before writing a capture file; a retryable
capture failure leaves the same work recoverable and does not create a new invitation. No production mail
provider is configured. Keep capture files and complete links out of evidence and logs.

## Recover a password or change it while signed in

Use the exact HTTPS checkout with an active synthetic account and `CI_ENVIRONMENT = development`. Start at
`/login` → **Forgot your password?**. Submit the email once and check for the same acknowledgement as for an
unknown address. Acknowledgement only means the request was handled, not that a delivery was made. Run:

```sh
./bin/spark account:capture-password-resets
```

The command requires a valid, independent reset capture key and refuses production. The HTTP reset request
uses the same non-throwing readiness check as handler registration: if local staging is unavailable, the route
still acknowledges a valid request without dispatching or staging it. The command expires stale delivery
material and processes at most 20 due reset messages. On confirmed local
capture, open the private mode-0600 message titled **Reset your password** from the existing mode-0700
`writable/account-capture/`. The link expires after one hour. Opening it clears the fragment; only the
submitted form changes the password. Reset revokes the reset account's sessions, creates none, and does not
replace or expire a different account's browser cookie. Sign in again with the new password. To change a
password while signed in, go to **Account** → **Change password** and provide the current and confirmed new
password. Success revokes all sessions, expires the browser's refresh cookie and returns no credentials.

If the browser cannot confirm a sent reset, it clears the link and password fields. Try signing in before
requesting a new link. After an unconfirmed signed-in change, return to **Account**, sign out and sign in again
before starting another change. Neither screen offers to repeat the unconfirmed submission. A rejected current
password is different: the session stays signed in and the form offers correction.

If capture is unconfirmed, check committed state and the private mailbox before trying again. Keep credentials,
complete links and capture contents out of logs and issue text. Verify production separately using synthetic
configuration and no live delivery.

## Inspect and revoke your own sessions

Sign in to the same synthetic account in two separate browser profiles, not two tabs sharing a cookie.
In the first profile, open **Account** → **Active sessions**. The list identifies the current session.
This host does not store device hints, so the browser and device labels are unknown. Confirm revocation of
only the other profile. Check that the list loads again without that session and that the second profile
cannot regain access by reloading `/account`. Sign out from the first profile to end its current session.
Same-origin tabs can receive a best-effort notification; separate browser profiles lose server access at the
next protected request, not via a guaranteed push. If revocation is unconfirmed, check the refreshed list
before deciding whether another confirmation is needed. Do not replay the request automatically.

## Browse Users and change account status

Sign in as an administrator and open **Users** from **Your account**. The list accepts `page` (1–1000),
`per_page` (1–100), `sort` (`ID` or `Created`) and `order` (`asc` or `desc`). It defaults to page 1,
25 rows and `Created asc`. CodeIgniter orders the full directory before paging and breaks creation-time
ties by ascending ID. Search and filters are not supported. List options and unrelated host options stay
in the URL when opening a detail or returning to the table.

The browser asks before changing status. Disable ends the target's active sessions and cancels reset authority;
enable never revives either. A deleted account can be restored to active or to pending activation. The latter
clears the old password and stages a fresh sealed grant without sending mail. Neither restore option exposes
a delivery or deletion route. The policy bars self-administration and protects the sole managed Super Admin
assignment in the current schema. Read and write permissions are independent at the server.

For the production profile on a fresh installation, provision the private PostgreSQL database and use the
same guarded migration and history check. Configure the exact HTTPS origin and independent keys above,
then build and serve the locked browser assets. Configure the activation staging key to enable restore operations; production still
refuses local capture commands. Existing grant generations are retained. A rollback to the old singleton-grant
schema is refused once any user has more than one generation.

## HTTP and production boundary

| Route | Contract |
|---|---|
| Unmatched `GET` | Explicit native routes and existing static assets win. Otherwise CodeIgniter serves boot schema 2 with HTTP `200`; React Router matches account pages or displays Not Found. If `Accept` explicitly prefers `application/json` over HTML, the fallback returns a JSend `404`. Unmatched non-GET requests never serve the shell. |
| `GET /api/v1/auth/csrf` | Nonce-bound proof and host-only Secure, HttpOnly, SameSite=Strict cookie. |
| `GET /api/v1/validations/{form}` | Application-wide public form metadata. Account forms are `login`, `invitation_activation`, `password_reset_request`, `password_reset_completion`, and `password_change`. |
| `POST /api/v1/auth/{activate,login,refresh,logout}` | Same-origin JSON, exact HTTPS Origin and `X-CSRF-Proof`; Secure refresh cookie scoped to `/api/v1/auth`. Logout revokes the current session. |
| `POST /api/v1/auth/password-reset` | Same-origin and CSRF-bound. Valid email requests receive the same acknowledgement, including when rate-limited. Local eligible requests stage one sealed delivery generation. |
| `POST /api/v1/auth/password-reset/complete` | Same-origin and CSRF-bound. Valid submitted reset credential consumes the grant and changes the password atomically with session revocation. |
| `POST /api/v1/auth/password/change` | Same-origin with current Bearer authority and native `READ_SELF_ACCOUNT` admission. Checks the admitted session and current password before changing authority. `409` allows current-password correction; absent, stale or lost authority receives `401`. |
| `GET /api/v1/me` | Short-lived Bearer token plus current session, user and native `READ_SELF_ACCOUNT` admission; safe ID, canonical email and role/permission names. |
| `GET /api/v1/me/sessions` | Current Bearer session and `READ_OWN_SESSIONS`. Defaults to page 1 with 25 rows; accepts `page` (1–1000) and `per_page` (1–100). Rows are ordered by creation time and ID. |
| `GET /api/v1/users` and `GET /api/v1/users/{id}` | Current Bearer session and native `READ_USERS`. Top-level JSend data contains only safe user fields and, for list requests, paging and counts. |
| `POST /api/v1/users/{id}/{enable,disable,restore}` | Current Bearer session, exact HTTPS Origin and the matching `ENABLE_USERS`, `DISABLE_USERS` or `RESTORE_USERS` permission. JSON requires `confirm: true`; restore also requires `restoration_state` (`active` or `pending_activation`). Confirmed success returns `data: null`. Denied, missing, ineligible and stale-at-write outcomes return `403`, `404`, `409` and `412`; a stale actor session returns `401`. On an unconfirmed result, re-read under current authority rather than replaying the write. |
| `DELETE /api/v1/me/sessions/{id}` | Current Bearer session, exact HTTPS Origin, empty JSON object and `DELETE_OWN_SESSIONS`. No authentication cookies are used by this route. Current target returns `409` with `use_logout`; a missing, foreign or no-longer-usable target returns `404`. |

Login and activation validate the receiving methods' Fight declarations after origin and CSRF admission.
The native password filter keeps the matching route's admission and validates bounded JSON against its action's
rules. PHP omits exception arguments during input validation and both direct password writes, including failures.
The existing client can show exported rule errors on fields and other failures on the form. Neither private
fields nor messages outside the packaged schema are returned as field errors.

Follow the [application-wide export procedure](LOCAL_TOOLING.md#export-form-metadata) after editing an
account form declaration. The account submissions retain native JSON decoding because Common rejects repeated
member names; adopting that stricter contract requires an API-owner decision. Refresh and logout expect an empty
object and use Common's decoder.

Both reset routes are explicitly public but still require origin and CSRF. Password change requires the
existing live self permission. Only validated, throttle-admitted reset requests with local
staging configured reach the command bus. The router uses the shared Fight Common container to resolve the
handler from CodeIgniter services. Reset completion and signed-in change use the released
password service directly, so raw passwords and reset credentials do not enter command payloads.

Account responses use a top-level JSend object, `application/json` and `Cache-Control: no-store`. Do not
rewrite these headers at the gateway; the released frontend checks the exact values. Access tokens live
in memory for 15 minutes. Ordinary refresh cookies are browser-session cookies; remembered sessions idle
out after 30 days or expire after 365 days. Configure an effective CodeIgniter throttler/cache for the
installation; the local login limiter is not a distributed or external denial-of-service control.

Terminate browser TLS at the trusted gateway and isolate the origin so it is not directly reachable by
public clients. PHP may see an internal HTTP hop; the app checks Host and Origin without treating forwarded
scheme or authority headers as trustworthy. Do not rely on request headers in place of origin isolation.
Production refuses the local setup and capture commands, and has no public capture or bootstrap route. The production reset request acknowledges without staging
local delivery because no production delivery provider is configured. Production mail, deployment, public
registration, invitations, role changes and other-user session administration are not part of this slice.

Remove only this run's private capture, test settings and isolated database after verification. For the
Docker example, stop the recorded database container with `docker stop "$account_db_container"` before
retiring its network. The disposable container and its anonymous data volume are removed on exit.
[Stop the selected preview](LOCAL_TOOLING.md#stop-or-restart-a-preview) when the owning workflow no longer
needs it. [Retirement](LOCAL_TOOLING.md#retire-docker-before-source) is a separate step for the authorized
owner. Do not retire shared ingress, database services or other checkouts.
