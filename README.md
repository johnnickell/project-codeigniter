# Fight CodeIgniter Starter

[Land closeout](planning/CONVENTIONS.md#publication-closeout) owns accepted TASK/current-doc closure, exact live
PR validation and eligible owned local Git/Docker/storage retirement. Human merge remains separate, without a
tracked pending-merge queue or recurring post-merge planning chore. Historical evidence stays; planning is offline.

Public CodeIgniter 4 application composition for Fight Common and Fight AccessControl. It consumes those libraries only through their public Composer packages; CodeIgniter owns service discovery, configuration, HTTP, console, and presentation composition.

Prepare the verification app and locked dependencies explicitly. Use host PHP 8.4+ with PCNTL, Git and Docker
Compose. In a linked checkout, add `--worktree "$PWD"` to the lifecycle commands.

```sh
./bin/up --verification
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/build
```

This starts no HTTP listener. For the hello-world site, use the regular `./bin/up` web stack and open
<http://localhost:18085/> in main; an already prepared web stack's `app` can run the same gate. Stop the
verification-only app with `./bin/down --verification` before switching stacks. The gate does not prepare or
repair the checkout. GitHub Actions uses native PHP, Xdebug and locked runner dependencies, not Docker, for
pushes and pull requests targeting `develop`, `main`, and `release/**`. It runs the same checks through
`./bin/build --native`. Local results do not prove hosted execution.

## Set up and recover an account

Use the [local account runbook](docs/engineering/LOCAL_ACCOUNT.md) for locked dependencies, a private MySQL
schema, migrations and a first-admin invitation on the enrolled HTTPS preview. The operator runs Spark
explicitly; there is no setup, capture or public registration endpoint.

CodeIgniter serves the boot schema 2 shell; React Router owns account pages, including `/account/sessions`.
Explicit native routes and static assets take precedence, and the shell does not grant authority or start over
HTTP. The same-origin `/api/v1` API owns sign-in, password recovery, signed-in password change and own-session
management. The runbook explains how to capture local reset links without sending production mail and how to
verify revocation with two independent browser sessions.

## Stable package baseline

The current account lock uses CodeIgniter **4.7.7**, Fight Common **1.5.3**, Fight AccessControl **0.12.0**,
and the public `@fight-systems/react-foundation` **0.4.0** frontend exports.

TASK-00014 originally adopted exact `johnnickell/fight-common` **1.4.0** and `johnnickell/fight-access-control` **0.8.0**,
rechecked against GitHub releases/tags and Packagist on 2026-10-25. The lock also narrowly refreshes
`symfony/http-foundation` **8.1.6 → 8.1.9** for CVE-2026-108082 and its follow-up parsing correction; no other
package entries change. Composer audit reported no advisories at that check, not a permanent security guarantee.
Registry packages replace the development VCS overrides/alias; `minimum-stability: stable` now rejects accidental
development selections. Exact pins intentionally require a separately reviewed refresh. Composer warns about
the Common exact constraint; the existing validator now recognizes that warning instead of the obsolete commit pin.

Native `app/`, service discovery, HTTP/routes/views and Spark remain the application boundary. The first-admin
slice composes only its account and permission operations; installing a package does not enable any other
journeys. See [composition](ARCHITECTURE.md) and [consumer verification](tests/README.md).

**Migration exception:** Common's `StreamId` now compares/hashes the full tuple and JSON-encodes as a canonical
`stream:v1:<base64 aggregate>:<base64 identifier>` string instead of `{}`. Equal tuples deduplicate/replace keys
in hash collections. Rebuild legacy serialized hash collections where present; persisted stream-name/ID columns
are unchanged. This starter has no owned persisted AccessControl data/schema to migrate. Data-bearing deployments
need a separately accepted migration design, not a destructive reset or compatibility shim.

## Runtime security baseline and refresh

The owned images select PHP `8.5.14-fpm-bookworm` and NGINX `1.30.6-alpine`. Composer requires PHP
`^8.5.14` and resolves against `8.5.14`; this does not upgrade locked packages or change the installed PHP.
PHP 8.5.14 is the [December 17 security release](https://www.php.net/archive/2026.php#2026-12-17-1).
The NGINX baseline remains unchanged; see the [NGINX advisory ranges](https://nginx.org/en/security_advisories.html).
Explicit patch tags need ongoing security review; numerically newer tags are not automatically qualified.

The image still disables `session.upload_progress.enabled` in startup INI, before request parsing. This
safeguard was added following [PHP's October 23 advisory](https://www.php.net/archive/2026.php#2026-10-23-1)
(CVE-2026-115560).
No serializer switch was found in the owned application or the locked CodeIgniter Session implementation.
The locked Symfony `NativeSessionStorage` can change the serializer through caller-supplied options, but the
starter does not instantiate it. The observed FPM serializer is `php`; the advisory requires a non-default
initial serializer followed by a runtime switch to `php` before `session_start()`. This trigger was not
observed in the hello-world starter. We disable unused upload-progress tracking defensively, including for
future configuration changes. Do not replace startup mitigation with application `ini_set()` or `.user.ini`;
reassess it only against an upstream fix.

Follow [local tooling](docs/engineering/LOCAL_TOOLING.md) for explicit main/worktree selection, native
ownership guards, dynamic loopback ports and source removal. Ambient Compose project/file overrides do not
select a worktree. Main retains port 18085; isolated ports come from `./bin/runtime docker compose ps`.
For the selected registered isolated checkout:


```sh
# Pull the pinned base images, rebuild, and replace services whose image changed.
./bin/up --worktree "$PWD"
# On an existing stack, reload NGINX so it resolves the replacement app's address.
./bin/runtime docker compose exec -T web nginx -s reload
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/exec php -v
./bin/runtime docker inspect "$(./bin/runtime docker compose ps -q app)" --format '{{.Image}}'
./bin/runtime docker compose exec -T app /proc/1/exe --version
./bin/exec php-fpm -tt
./bin/exec sh -c 'php-fpm -i | grep -E "PHP Version|Loaded Configuration|Scan this dir|session.upload_progress.enabled|session.serialize_handler"'
./bin/runtime docker compose exec -T web nginx -v
./bin/runtime docker compose exec -T web nginx -t
address="$(./bin/runtime docker compose port web 80)"
curl --fail "http://${address}/"
./bin/build
```

Require PHP 8.5.14 or later within the declared support range, NGINX 1.30.6 on the selected stable line, and effective
FPM `session.upload_progress.enabled` Off. Inspect `./bin/runtime docker compose exec -T web nginx -T` and the FPM startup
configuration for overrides. CLI version/INI output or cached image metadata alone does not prove the settings
of a running FPM request worker; verify the recreated process/image identity and, when needed, query the owned
FPM worker with a temporary non-public diagnostic outside `public/`, removing it afterward. Never publish
`phpinfo()` or use exploit payloads. Revalidate local overrides and all actual deployment workers separately.
These local checks are not deployment, external exposure, incident-response, or host-wide patch evidence.

## Commands

- `./bin/composer install` installs dependencies in the CodeIgniter runtime.
- `./bin/phpunit` supports focused PHPUnit runs without coverage in the prepared runtime.
- `./bin/exec php spark list` runs the CodeIgniter-native Spark console.
- `./bin/build` verifies the prepared local Docker app; `./bin/build --native` verifies the prepared CI runner.
  Both are noninteractive and check planning, Composer metadata/platform/runtime policy, governance,
  PHP syntax/strict-types/namespaces, installed Fight Common PHPCS, PHPStan level 7, Deptrac (including
  unassigned tokens), narrow Rector dry-run, one complete
  PHPUnit execution with line coverage, the safe production profile, and public dependency boundaries.
- `./bin/down` stops the complete Compose runtime.

PHP contributors: read [maintained PHP standards](planning/agents/php-standards.md) for qualified versions,
scan paths, focused commands, plugin/discovery policy and exact native exceptions. Install the committed dev lock
explicitly; a production-only installation cannot run the quality gate. The gate never runs `phpcbf` or applies
Rector changes. It retains exactly one complete PHPUnit invocation; do not prepend focused test runs as phases.
See the [test guide](tests/README.md#coverage-and-limits) for coverage limits and the
[build guide](docs/engineering/LOCAL_TOOLING.md#the-once-only-build) for phase order, evidence and recovery.

Dependency upgrades and compatibility exploration are explicit maintenance operations, not pre-submit tests.
Framework-support receipts and their certification machinery were retired by
[TASK-00007](planning/tasks/00007-TASK.md); historical adoption records do not impose ongoing certification.
The gate no longer certifies a separate `--no-dev` installation or lowest/latest package resolutions.

## Planning and unfinished adoption

Planning uses **EPIC → TICKET → TASK**. Start with the [TASK Board](planning/tasks/BOARD.md) for executable work
and the [adoption EPIC](planning/epics/00002-EPIC.md) for scope and unresolved decisions. The
[migration map](planning/MIGRATION.md) preserves former PRD/T identities.

Adoption of shared engineering, delivery and Pi/skill conventions is approved by default, with explicit
CodeIgniter adaptations. Upgrading both Fight packages to their **latest mutually compatible stable releases**
is the destination; exact releases must be qualified before implementation. TASK-00014 implements the accepted
stable pair and security refresh with local consumer verification; candidate A has independent Review acceptance
and applicable non-visual QA PASS, while [PR #17](https://github.com/johnnickell/project-codeigniter/pull/17) is open against `develop` for human review/merge after Land's final remote-head verification. Hosted checks were optional and unrun at that checkpoint. The scoped engineering work is complete:
[TASK-00015](planning/tasks/00015-TASK.md)'s candidate A has independent Review acceptance and applicable
non-visual QA PASS; at the administrative-closeout checkpoint, publication and final remote-head verification
remain pending in its [durable Land receipt](.runs/tasks/TASK-00015/runs/2026-10-25-land-20261025T105102-0500/receipt.md). [TASK-00016](planning/tasks/00016-TASK.md#completion-notes) delivers single-run coverage; [TASK-00017](planning/tasks/00017-TASK.md) delivers the complete read-only gate. The [shared Pi binding](planning/agents/shared-workflows.md) supplies target
substitutions, native selection/retained RPC boundaries and runtime-file hygiene;
[TASK-00013](planning/tasks/00013-TASK.md#current-delivery-status) records accepted local delivery evidence;
[PR #16](https://github.com/johnnickell/project-codeigniter/pull/16) awaits human review/merge. Native capability
qualification remains limited as recorded there.
The [current planning handoffs](planning/ROADMAP.md#current-decomposition-handoffs)
separate the completed implementation scopes from broader adoption and runtime qualification. Planning migration and
certification removal alone were not package adoption.

This repository is MIT-licensed source, not a release or package-distribution claim. Do not add copied shared source, credentials, production data, login, persistence, browser journeys, tags, Packagist publication, template enablement, or create-project distribution without a separately approved local TASK.

See [local Docker, worktree and build-cache operations](docs/engineering/LOCAL_TOOLING.md) for explicit main/worktree selection, guarded teardown and fresh versus reused gate evidence.
