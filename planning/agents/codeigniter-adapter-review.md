# Review CodeIgniter adapters and Unit coverage

Use this checklist when changing or reviewing an entry point, its service wiring, or adapter tests. Keep CodeIgniter’s native `app/` layout and public Composer contracts. A green build does not establish that each adapter follows Fight conventions or reaches the Unit coverage target.

## Repeat the checks

From the selected checkout, [prepare the verification app and locked dependencies](../../docs/engineering/LOCAL_TOOLING.md#prepare-the-verification-app). Reuse the `app` service in the selected managed stack. Record `git rev-parse HEAD`, whether the tree is clean, and the tool versions or missing prerequisites. In the same checkout:

| Check | What to run and how to interpret it |
|---|---|
| Fight formatting | Run `./bin/exec php vendor/bin/phpcs -s`. [`phpcs.xml`](../../phpcs.xml) loads Fight Common and scans `app/`, `tests/`, `scripts/`, `public/`, `spark`, `preload.php` and `rector.php`, including native routes, config, bootstrap and mixed templates. Vendor and generated output are not inputs; see [exact exceptions](php-standards.md#qualified-exceptions). A clean run exits zero; violations report file, line and sniff and fail the gate. `./bin/exec php vendor/bin/phpcs -e` lists the loaded sniffs, not a formatting result. Prefer PHP for new scripts when practical; existing shell launchers and the Python archive helper are not PHPCS inputs or a mandate to port them. |
| Dependency direction | Use both [owning Deptrac commands](php-standards.md#checks-and-source-boundaries). [`deptrac.yaml`](../../deptrac.yaml) analyses owned `app/` class, function, call, file and import dependencies against named layers. External class references are classified, but vendor source, tests and tools are not scanned. Analysis must report no violations or uncovered dependencies; the second check must find no unassigned tokens. Trace dynamic service names, native calls, eligibility and transaction boundaries in source; the graph does not prove them. |
| Per-class Unit lines | Run the command below when reviewing Unit coverage. Record executed/executable PHP lines for each affected owned class, not the combined percentage or just the count of fully covered classes. A zero PHPUnit exit means the tests ran successfully, not that the 100% target was met. Any missed line is a gap to explain; absent or failed measurement is unverified. |
| Full build | Run normal `./bin/build` for the canonical read-only gate. Application changes measure all suites in one fresh run. The combined report and its [suite counts and exclusions](../../tests/README.md#coverage-and-limits) do not replace the Unit-only audit. |

```sh
# Use a fresh report directory for each measurement and do not run alongside the build.
./bin/exec env XDEBUG_MODE=coverage php vendor/bin/phpunit \
  --configuration phpunit.dist.xml --testsuite Unit \
  --coverage-xml .runs/adapter-unit/coverage --log-junit .runs/adapter-unit/junit.xml
```

Use a new ignored path on repetition. `./bin/phpunit` deliberately disables Xdebug for ordinary focused runs; `./bin/exec` selects the same checkout runtime and lets this separate audit enable coverage. In `coverage/index.xml`, locate the file and read its `totals/lines` `executed` and `executable` attributes. For the single-class files below those are class counts; for a multi-class file, use the `class` element’s own `executed` and `executable` attributes in the linked file XML. Compare the file XML's method totals and hit-line entries with the source to narrow the gap. This XML lists hits, not every missed source line. [`phpunit.dist.xml`](../../phpunit.dist.xml) includes `app/`, `public/`, `spark` and `preload.php`, with uncovered files retained, no in-scope path exclusions and no path coverage. Vendor, tests, tooling and generated files are outside the source set. Report 0/0 as no executable lines, not 100%; class counts here do not include template-only source. Lines do not prove branches: read the assertions, check outcomes for applicable success and failure branches, and keep Unit paths mirrored under `tests/unit/` for new or migrated tests. Use roughly 100 Unit : 10 Integration : 1 Functional expanded runnable cases as guidance, not a quota; count skips separately and keep real boundary tests.

To see an observable formatting failure in an isolated, clean checkout, temporarily indent `Home::index()` with one tab instead of four spaces. Run `./bin/exec php vendor/bin/phpcs -s app/Controllers/Home.php`; expect `Generic.WhiteSpace.DisallowTabIndent.TabsUsed` and a nonzero exit. Restore the original spaces, rerun PHPCS on the file, and require `git diff --exit-code -- app/Controllers/Home.php` before the final gate. Do not stage the probe or turn it into a product test.

## Trace the adapter, not just its namespace

Start with [`Routes.php`](../../app/Config/Routes.php): `GET /` is named `home` and calls `Home::index()`. With the locked CodeIgniter, inspect `vendor/codeigniter4/framework/system/CodeIgniter.php::createController()`: the framework calls `new $this->controller()` with no arguments, then injects its request, response and logger via `initController()`. [`BaseController`](../../app/Controllers/BaseController.php) forwards that lifecycle unchanged. [`Home`](../../app/Controllers/Home.php) resolves the global `service('starterGreeting')`, reads title and message, and calls the native `view('home', …)`. [`Config\Services::starterGreeting()`](../../app/Config/Services.php) uses the native shared factory by default and creates a fresh `StarterGreeting` on the nonshared branch. [`home.php`](../../app/Views/home.php) escapes the projected values. [`HelloWorldTest`](../../tests/feature/HelloWorldTest.php) exercises the real route; [`FightCommonIntegrationTest`](../../tests/integration/FightCommonIntegrationTest.php) checks named URL generation through the released adapter.

| Rule | Disposition and what to inspect |
|---|---|
| SOLID, DDD, CQRS and capability ownership | **Aligned for Home:** presentation support has one responsibility and no outward dependencies. No command, query or aggregate is justified for this static page. **Gap for account organization:** `App\Services` mixes presentation, HTTP and local setup; inspect `AccountSessions` and the Spark bootstrap before moving anything. Prefer capability-first adapter namespaces where native discovery permits. For actual owned use cases use `Application/{Context}/{Responsibility}/{Aggregate}` and group the aggregate, typed ID, values, repository contract and messages in `Domain/{Context}/{Aggregate}`. Current-state persistence does not remove the need for inward dependencies or separate read and write intent; it does not require event sourcing. |
| Allowed dependencies | **Aligned for the traced native edges** through Deptrac’s `Controllers → PresentationSupport`, dependency-free `PresentationSupport` and outer `Composition`. Inspect the two Deptrac results plus `Services::fightSynchronousCommandBus()` and `fightCommandRouter()`. **Unverified for absent owned Domain/Application:** for future owned code, Domain may use Fight Common and AccessControl Domain; Application may use owned Domain, all Fight Common, AccessControl Domain/Application and PSR interfaces; Adapter may additionally use owned Application, AccessControl Adapter and necessary third parties. Check package internals in their owning repositories, preserving package dependency direction. The released service-aware router receives the project's shared Fight Common container from `Config\Services::fightServiceContainer()`; the registered handler factory delegates to the native registry. The `PasswordHttp` layer permits the native composition edge and selected package contracts, not host persistence or delivery. `AccountShell` uses the existing Accept parser for content negotiation, not matching browser URLs. |
| Construction, names and helpers | **Scoped native exception:** no required service constructor on `Home` or Spark command classes; use `Config\Services` at the framework entry, with constructor injection below it. **Aligned example:** The bootstrap persistence adapters use constructor-injected native connections and are readonly. Use getters for state consumers need, not for private collaborators by default. Native global `service()` and `view()` are not Fight namespaced helpers; import applicable namespaced helpers with `use function` when used. Inspect `Services.php` for package types and native function calls. |
| HTTP entry contract | **Scoped exception for public Home:** `index()` and the escaped view are a native presentation pair, not a protected API Action, create command or permission/dispatch seam. **Gap for account HTTP:** the registered `AccountApi` methods are not attributed OpenAPI `handle()` operations with paired `respond()` methods. Trace [`AccountApi::mutate()`](../../app/Controllers/AccountApi.php) → [`AccountReads::rejectMutation()`](../../app/Services/AccountReads.php) → bounded JSON/field validation and released operations in [`AccountSessions`](../../app/Services/AccountSessions.php). These are direct service calls, not bus dispatch. The protected `GET /api/v1/me` uses a route `PermissionDeclaration` and [`AccountPermission::before()`](../../app/Filters/AccountPermission.php), not `RequiresPermission`; on admission the controller delegates to [`AccountPrincipal::respond()`](../../app/Services/AccountPrincipal.php). Preserve that native permission boundary and confirm it through [`AccountTransportTest`](../../tests/feature/AccountTransportTest.php). No ordinary public create exists here; for a new one, authorize and validate first, generate the typed ID at the entry, include it in the command, normally dispatch once, and verify the registered route and response. |
| Spark and MCP | **Scoped bootstrap exception:** `./bin/exec php spark list` discovers `access:bootstrap:admin` and `access:bootstrap:invitation`. [`BootstrapAdministrator::run()`](../../app/Commands/BootstrapAdministrator.php) requires local confirmation and a verified PostgreSQL target. It generates the typed `UserId` before dispatch to a dedicated synchronous bus. [`BootstrapInvitation::run()`](../../app/Commands/BootstrapInvitation.php) uses local current-state queries and confirms writes against the exact current delivery ID. Check that setup, recovery and capture use the selected native connection and that these handlers are absent from HTTP and the shared queue router. |

## Password and browser boundaries

Trace the three explicit routes in `Routes.php` through the native [`PasswordAction`](../../app/Filters/PasswordAction.php)
before filter to the matching `handle()` methods in `app/Controllers/Password/`. The filter binds the method's
Fight `Validation` form to the route and checks its admission metadata. Public reset routes explicitly declare
public access and enforce origin/CSRF. The signed-in action requires `READ_SELF_ACCOUNT` and uses the existing
native permission service and live principal lookup. Missing, invalid or conflicting declarations stop before
the action. Confirm the filter hands off only validated input for that request, then the action invokes its use case.

Check that the filter runs each matched action's `#[Validation]` rules through Fight Common before projecting
use-case inputs. Follow the [account runbook](../../docs/engineering/LOCAL_ACCOUNT.md#http-and-production-boundary)
for supported rule additions; other declarations must stop before the action. Only the validated, throttle-admitted
request with configured local staging uses the CommandBus. The released router resolves the handler from the native
registry, and registration and dispatch use the same readiness
check. The reset key encrypts credentials staged for private local capture; it does not sign access tokens or
protect stored passwords. Spark capture requires the key and refuses production. Production and unconfigured delivery still acknowledge without
dispatch. Completion and change call released `PasswordManagement` directly and never put raw passwords or
reset credentials into commands. Check that input validation and both writes suppress exception arguments and
restore the previous PHP setting, including on failure. Check that HTTP owns JSend and cookies, the admitted
session is rechecked at the write boundary, and a confirmed current-password mismatch remains distinct from lost
authority. There is no host Application or Domain logic to classify. When such code is introduced, keep HTTP,
framework, persistence and delivery dependencies outside it and add the inward rules at the same time.

Confirm that the final native GET route does not shadow explicit routes or assets. Equal or implicit JSON
preference serves the shell; JSON explicitly preferred over `text/html; charset=UTF-8` returns one no-store
JSend `404`. React Router owns browser matches and Not Found. The shell grants no session or permission authority.

## Baseline and migration work

The audit used application source at `952e307537390519db7f9f7f3fcd155f2e11e188` (unchanged in this documentation slice). PHP 8.5.12, Xdebug 3.5.0 and PHPUnit 10.5.64 ran 18 Unit cases with 26 assertions and no warnings. PHPCS 4.0.4 loaded 79 sniffs; the tab probe failed with exit 1, then the restored file passed with exit 0 and no diff. Spark listed the command; no invitation was attempted.

| Class (owned source) | Unit lines | Disposition |
|---|---:|---|
| `app/Services/StarterGreeting.php` | 2/2 | Aligned for lines and both returned values. `tests/unit/StarterGreetingTest.php` is flat, not mirrored. |
| `app/Controllers/Home.php`, `app/Controllers/BaseController.php` | 0/5, 0/1 respectively | Gap against Unit target; the routed render is Functional evidence, not Unit evidence. |
| `app/Config/Services.php` | 0/250 | Gap; the native factory branches are not exercised in Unit. Retain real resolution and package tests in Integration. |
| `app/Controllers/AccountApi.php`, `app/Filters/AccountPermission.php` | 0/11, 0/12 respectively | Gap despite Functional transport and admission cases. |
| `app/Services/AccountValidation.php` | 25/25 | Aligned for lines; its Unit tests cover login, activation and unsupported form projections. Flat test path remains a gap. |
| `app/Security/InvitationSecrets.php` | 23/26 | Gap in `encrypt()` (4/5) and `decrypt()` (14/16). Round-trip and rejection assertions do not hit every outcome. |
| `app/Config/FightCommon.php` | 10/11 | Gap despite the trimmed-config and blank-fallback cases in `tests/unit/FightCommonTest.php`. |
| `app/Commands/InviteFirstAdministrator.php`, `app/Services/FirstAdministrator.php` | 0/13, 0/58 respectively | Gap; Spark discovery is not proof of execution. |

The PHP/composition maintainer should address these in the next approved change that owns the affected seam. For Home and Services, keep the route name, page output, `starterGreeting` alias, default shared lifetime and native discovery. Cover owned presentation decisions in mirrored Unit paths if they grow; keep routed rendering and real service wiring at their real boundaries. Do not add fake business behavior or duplicate an integration test to improve a percentage. For account HTTP, add the API metadata and clarify action/response ownership without changing methods, paths, validation, permission, cookies, statuses or JSON expected by the browser client. For bootstrap, review composition and any bus migration separately: retain local-only admission, stable command name and exit semantics, the shared transaction and non-replayed delivery. No code, public API, lockfile, gate phase or business behavior changes in this audit. At the audited baseline, recovery and password change had no registered routes; see the [current account runbook](../../docs/engineering/LOCAL_ACCOUNT.md#recover-a-password-or-change-it-while-signed-in) for the newer route and local capture contracts. Session inspection, other-user and role administration remain separate. Do not infer an implemented journey from scaffolding or the installed packages.
