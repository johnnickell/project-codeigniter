# Application and Integration Tests

Prepare the local Docker app and locked dependencies before testing:

```sh
./bin/up --verification
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/build
```

For a registered worktree, use `./bin/up --verification --worktree "$PWD"`. An already prepared full web
stack can supply the same `app` service. Image preparation installs Xdebug 3.5.0 for PHP 8.5.12, with Xdebug
features off by default. If the gate reports a missing or wrong driver, follow the
[rejected app recovery steps](../docs/engineering/LOCAL_TOOLING.md#rebuild-a-rejected-app) for your runtime mode
and checkout. Neither `./bin/up --verification` nor `./bin/build` installs or updates dependencies.
[GitHub Actions prepares native PHP](../docs/engineering/LOCAL_TOOLING.md#prepare-php-for-native-ci) and
runs the same suite and attribution step through `./bin/build --native`.

PHPUnit 10 uses CodeIgniter's native bootstrap. The gate runs PHPUnit exactly once,
unfiltered, with `XDEBUG_MODE=coverage` for that invocation only. Focused iteration does not collect coverage
or replace the canonical measurement:

```sh
./bin/phpunit --filter FightTransactionIntegrationTest
```

Each test belongs to one suite: Unit (`tests/unit`) isolates greeting and credential resolution; Integration
(`tests/integration`) covers real package/framework boundaries, including deterministic doubles for transaction
failure paths; Functional (`tests/feature`) exercises the routed HTTP home and native template rendering. Put new
tests in one of these directories. This starter has unusually few unit targets and a wider package integration
surface; do not manufacture business classes or relabel integration cases to change the ratio. See
[PHP standards](../planning/agents/php-standards.md) for analysis boundaries and exceptions.

## Test boundaries

Keep tests of application behavior and important consumer/package integration outcomes. The existing
`FightCommonIntegrationTest` exercises configured services, transaction commit/rollback, database queue
command/event envelopes and retries, local storage/process/scheduling effects, and safe provider transports.
`HelloWorldTest` proves the routed public home response, title, heading, greeting and escaped dynamic text. Named URL generation uses the real `home` route, not a
certification-only production route. On Common 1.4.0 / AccessControl 0.8.0 / HttpFoundation 8.1.9, the
consumer tests also verify StreamId tuple deduplication/key replacement and canonical JSON, selected JSend
status/headers/body, and intercepted PSR-18 network failure. The released JSend adapter double-encodes its envelope
with this CodeIgniter version; tests disclose that inherited limitation, not a top-level JSend object guarantee.

`FightTransactionIntegrationTest` uses the real selected SQLite connection to prove the factory's connection
choice, callback result after commit, original-error rollback, nested rejection, and synchronous publication after
commit (subscriber failure leaves committed state intact). Connection doubles separately cover false versus
thrown begin/status/commit, closed rejection, and cleanup failures without masking the original error. They prove
adapter branching only, not database commit uncertainty, SQL concurrency, shared AccessControl repositories or
safe retry. A thrown commit does not guarantee rollback/reset; connection recovery and authoritative-state
reconciliation remain required. No AccessControl handler/repository journey is composed or accepted.

Do not test receipt machinery, Composer output parsing, quality-tool behavior, build wrappers, or tests themselves
in the product suite. Do not manufacture fake Composer executables or invalid tool fixtures. TASK-00007 removes the
framework-support receipt and verifier-wrapper tests rather than moving them to another test suite.

The gate invokes `scripts/verify-production-profile.php` directly to check the committed HTTP base URL with
CodeIgniter's `SiteURI`, without PHPUnit or environment overrides, and to check production credential rejection
and safe configured provider behavior. Its transports are intercepted/local: no external provider delivery is
claimed. The production check also verifies intercepted Twilio 503 and public/private Mercure failures propagate
with their causes rather than being reported as success. These errors are not approved public diagnostics.
PHPUnit does not invoke that checker to assert its stdout or exit status. Composer/runtime policy,
governance, planning, and public dependency boundaries are likewise checked by their owning tools.

The retired URL check protected the starter's committed HTTP default; the direct `SiteURI` check preserves that
assurance. The routed home and real named URL generation protect boot and routing. The retained SQLite tests
protect actual transaction and queue behavior. The rest of the scaffold checked a framework bootstrap constant,
an example model's seed count and soft delete, and a framework session round trip. There is no owned soft-delete
model or session journey.

## Coverage and limits

After a successful `./bin/build`, open `var/reports/coverage/summary.json` for PHP line counts, per-file
uncovered line numbers and executable files with no hits. `var/reports/coverage/html/index.html` shows the
unadjusted combined PHPUnit coverage, including any literal template output lines counted by the tool.
`coverage.php` (trusted local PHPUnit data, not an input to run from elsewhere) and `junit.xml` are the raw artifacts
from that same invocation. The summary matches each expanded case's PHPUnit coverage ID to its JUnit suite and
counts a line at most once per suite. Suite counts can overlap; do not add them to get combined coverage.
A file with no executable lines is different from an executable file with no hits. The absent owned Domain and
Application layers are N/A, not 100%. Line coverage is neither branch/path coverage nor proof of correctness.
Aim for 100% meaningful owned behavior, primarily via units, without a new percentage gate. See
[TASK-00016](../planning/tasks/00016-TASK.md#completion-notes) for the initial measurements and gap disposition.

The denominator includes the complete `app/` PHP tree, `public/` PHP, `spark`, and `preload.php`:

| Responsibility | Included source |
|---|---|
| Presentation and HTTP | `app/Controllers/`, `app/Services/StarterGreeting.php`, `app/Views/` (home, native error templates and dormant welcome view), `app/Config/Routes.php`, `public/index.php` |
| Native bootstrap and configuration | `app/Common.php`, `app/Config/` (including Boot, Events, Database, routing and literal tables/settings), `app/Language/`, `spark`, `preload.php` |
| Owned package composition and policy | `app/Config/Services.php` and `app/Config/FightCommon.php`, including unexecuted factories or failure paths |

There are no path-level exclusions inside these roots. PHPUnit/Xdebug supply line attribution and the native
total. The summary subtracts only attributed executable lines containing literal template output (`T_INLINE_HTML`)
and no PHP code token; it lists those line numbers and retains the native total for comparison. Mixed PHP/HTML
lines remain in scope. Outside the denominator: Composer `vendor/`
(upstream implementations), `tests/` (test code), `scripts/` and `rector.php` (verification/tooling, not runtime),
and ignored `.runs/`, `var/` and `writable/` generated/runtime data. Non-PHP assets are not scanned.

Use the successful build result, not file presence alone, to establish a current measurement. The gate writes
ignored private staging and replaces the report only after the application phases pass. A failed or interrupted
run may leave a previous report; see the current [build log and result](../docs/engineering/LOCAL_TOOLING.md#the-once-only-build).
It generates the required HTML report directly from the raw same-run coverage; rendering errors or a missing or
empty HTML index fail the gate. Only after all checks pass does the gate publish the complete report. Build reuse
validates the original evidence and report bytes; changed or missing outputs prevent reuse. An interrupted or
failed check is not a successful measurement. Production-profile checks run separately with coverage off, so
their evidence does not count toward PHPUnit line totals.

The gate no longer generates or validates framework-support receipts, resolves lowest/latest dependencies, or
installs a separate `--no-dev` dependency tree. Dependency compatibility exploration and production deployment
qualification require separately scoped maintenance work. Historical certification records remain in planning
and Git history, but are not current verification obligations.
