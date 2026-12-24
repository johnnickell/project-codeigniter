# Local Docker, worktrees and build evidence

Use host PHP CLI 8.4 or newer, Git and Docker with Compose v2 for verification. `./bin/build` also requires
host PCNTL for interruption handling. Image and Composer downloads belong to explicit setup. Python 3 remains
necessary for the full web/ingress lifecycle, linked-checkout verification setup, archive command and guarded
source retirement, not the gate or main verification setup. The full web lifecycle also requires native Compose `!override` support. Worktrunk is needed only
for guarded source removal and must support `remove --foreground --format=json --yes`.

## Planned AccessControl rollout

After Symfony qualification, the [planned AccessControl baseline](LOCAL_ACCOUNT.md#planned-accesscontrol-baseline)
aligns Docker, `bin/*` and `scripts/*` around a thin Spark wrapper. It adds host-wide OpenAPI and named-form
validation exports and separate development and production PHP profiles (production for staging). Verify that web,
CLI and workers suppress sensitive exception arguments before retiring the local password trace safeguard. Keep
native scheduling while qualifying scalable async Command and Event workers and authorized post-commit Mercure
notifications. Use the current tooling below until the replacement is verified.

## Select the checkout

`bin/up` and `bin/down` without a selector always operate on the canonical main checkout. From an isolated
registered worktree, explicitly select it for lifecycle commands. Tooling, Composer and focused wrappers inside
that worktree select its project automatically. Do not set ambient `COMPOSE_FILE` or `COMPOSE_PROJECT_NAME` to
choose a target; the wrapper selects files, project and environment explicitly.

```sh
./bin/up                                      # Main stack
./bin/down                                    # Main down, named data volumes retained
./bin/up --worktree /absolute/registered/path  # One isolated stack
./bin/down --worktree /absolute/registered/path
```

Git registrations resolve paths, branches and unambiguous short names. Ambiguity fails before effects. Each
worktree's project hashes the canonical repository and exact checkout path, so branches may change without
renaming its resources. Worktree ports bind dynamically on loopback; inspect the actual published port with
`./bin/runtime docker compose ps`. Compose health is not proof of an application/browser journey. No shared
ingress enrollment, custom DNS, certificate enrollment, database migrations or imported main data is implicit.
Already-enrolled local projects maintain their host binding and HTTPS preview during startup as described below.

## Worktree layout support

Resolve main using the Git registration and common directory, not the current directory. Work, Build, Sync and
Land keep an explicit or saved registered checkout, even when it uses an older layout. Never move a registration
or allocate a second checkout to resume a run. Keep coordination, run locks, handoffs and independent reports
under main's ignored `.runs/`. Identify work by project, TASK, run and revision; host paths are local locators.

The sibling layout puts source in `<main-parent>/.worktrees/<main-basename>/source/<slug>` and private runtime
files in the adjacent `runtime/<compose-project>`. Mount the exact checkout and, when needed, read-only Git
metadata. Never mount the shared workspace or redirect mutable paths through main. Keep lifecycle-owned state
in the runtime slot: the locator, private configuration, Compose scratch, teardown and verification models.
Generated Composer dependencies and caches, application output and disposable build output may stay in the
exact source checkout. Composer, the application and the gate write through its `/app` bind, including
`vendor/`, `writable/`, `var/cache/` and `var/reports/`. Startup does not prepare a second cache. Guarded
source retirement removes that disposable output with the checkout. Keep durable execution evidence under
canonical main's ignored `.runs/`, not in the source or runtime slot.

New isolated allocations use the sibling layout when canonical main has the regular file
[`.config/fight-worktree-layout`](../../.config/fight-worktree-layout) containing exactly `sibling-v1` and one LF.
The [target workflow binding](../../planning/agents/shared-workflows.md#fresh-unbound-checkout-selection)
explains how Fight selects the path when native Pi leaves the checkout unbound. An eligible existing registration
is reused, not moved. Main is selected only by explicit request. A reviewed revert of the declaration restores
`<main>/.runs/worktrees/<slug>` for new allocations; it does not move existing source, runtime or evidence.
An invalid declaration holds new allocation rather than selecting a different path.

For a separately authorized manual selection, check the path and effective Worktrunk startup hooks first.
Set `main`, `branch` and a vacant canonical sibling `checkout` to their exact values:

```sh
wt -C "$main" switch --create "$branch" --base develop --path "$checkout" --no-cd
```

Verify the resulting registration, branch and revision, then pass its exact path to the selected skill with
`--checkout`. Reuse an eligible registration instead of allocating if one already owns the branch. Do not depend
on a global Worktrunk template or use manual registration as a fallback after a failed default allocation.

Run `./bin/runtime inspect --worktree /absolute/registered/path` to report the exact checkout, current branch and
revision, Compose project and locator without preparing or starting anything. Existing legacy `var/worktrees/<project>`
and `.runs/compose/<project>` are left where they are. Aliases, mismatched identity and competing state hold the
affected operation. Do not move or delete either state to resolve an uncertain result.

Linked-checkout locators pin the canonical main path and the runtime directory's device and inode for the
HTTPS supplier. A previous CodeIgniter locator with `path`, `branch`, `head`, `project` and `runtime` can be
reconciled in place only when its owner confirms the original directory with an independent device/inode
observation and the exact Git registration. Do not use a fingerprint first observed after an uncertain move or
replacement. At an idle boundary, use the command for the mode that created the slot.

For a verification-only slot, run:

```sh
./bin/runtime verification-state --worktree /exact/registered/path --reconcile-locator DEV INO
```

The command admits either the matching running verification app (no ports or data volumes, unchanged
revision) or a normally stopped verification slot. A stopped slot must retain only the matching five-field
locator and verification down model, with no project containers, networks or volumes. The original revision
must be the current revision or its ancestor on the same registered branch. After successful reconciliation,
restart a stopped app with `./bin/up --verification --worktree /exact/registered/path` from that checkout.
For a full web slot, run this from the exact linked checkout, whether the stack is still up or was already
brought down normally:

```sh
./bin/runtime reconcile-web --worktree /exact/registered/path --reconcile-locator DEV INO
```

The command requires the original five-field locator on the same registered branch and a current or ancestor
revision. The saved full web override must match what the selected checkout would generate. Native ownership
checks still hold foreign resources and consumers, even stopped ones; if containers remain, at least one must
match the full Compose configuration, and none may be a verification app. The command only pins the locator:
it does not stop containers, delete volumes or change ingress. Afterward the ordinary full Compose commands
work again. Use `./bin/down --worktree /exact/registered/path` only when ready to discard the isolated
stack's disposable named volumes as usual; **save any needed data first**. Then use `./bin/up --worktree
/exact/registered/path` to prepare it again, or let the guarded retirement procedure finish an eligible teardown.

If preparing HTTPS separately, rerun the supplier's exact plan. Reconciliation does not fix an existing
identity mismatch. If the saved override no longer matches or state is unknown, moved or competing, retain it
for its owner; do not edit the locator or bypass teardown checks.

## Prepare the verification app

From the selected isolated checkout, prepare the app and dependencies for the gate:

```sh
./bin/up --verification --worktree "$PWD"
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/build
./bin/build --force                           # Deliberate fresh application gate
./bin/exec php --version
./bin/down --verification --worktree "$PWD"    # When no longer needed
```

From main, omit `--worktree "$PWD"`. `--verification` runs only the `app` service on its private network, with
no published port or ingress setup. It uses the same checkout project, image tag and source mount as the full
web stack. If that stack is already prepared, use its `app` rather than starting another runtime; stop it with
its existing lifecycle. `--verification` refuses to take over a web stack or shared resources. Its cleanup
checks exact project and checkout labels, removes its app and private network, and leaves the local image tag
and shared builder cache for later preparation. GitHub Actions does not use this Docker lifecycle.

Main and worktrees have separate images, networks, source mounts and generated output. Explicit image
preparation installs Xdebug 3.5.0; features are off except for canonical PHPUnit coverage. The native Git
common directory is mounted read-only so linked-worktree locators work without a metadata copy.

## Rebuild a rejected app

If the gate reports PHP below the current minimum, missing Composer or the wrong Xdebug version, replace the
app from the checkout that ran `./bin/build`. Building an image alone does not replace the running app.
Wait for builds and focused tests to finish, and keep the runtime mode you originally started.
If unsure, list the selected checkout's containers and show their verification label:

```sh
./bin/runtime docker ps -a --format '{{.Names}} {{.Label "io.fight.verification-runtime"}}'
```

The verification app shows `1`; the full web app has no verification label. If you cannot confirm ownership
or mode, stop rather than switch modes or rebuild another checkout.

**Verification app only:** Remove the verification container and its private network, then rebuild and start
it again. This keeps the checkout, installed dependencies and local image tag. From a linked checkout:

```sh
./bin/down --verification --worktree "$PWD" && ./bin/up --verification --worktree "$PWD"
```

From canonical main, omit `--worktree "$PWD"` from both commands. Never run unqualified `./bin/up` or
`./bin/down` from a linked checkout: they target main.

**Full web stack:** Do not bring the stack down. From the root of either checkout, `./bin/runtime docker
compose` selects that checkout's project. Rebuild and forcibly replace only `app`, then reload the running
Nginx service so it resolves the replacement app's address:

```sh
BUILDX_NO_DEFAULT_ATTESTATIONS=1 ./bin/runtime docker compose build --pull app &&
    ./bin/runtime docker compose up --detach --no-build --no-deps --force-recreate --wait --wait-timeout 120 app &&
    ./bin/runtime docker compose exec -T web nginx -s reload
```

Expect a brief interruption. The replacement discards the old app container's writable layer, not the checkout
or mounted volumes. Preserve any needed files stored only in that layer before running the commands.
Rerun `./bin/build` only after recovery succeeds. To deliberately switch modes for browser use, follow
[the full web setup](#local-qa-and-shared-https).

## Two caches with different lifetimes

Docker's ordinary shared builder retains downloaded layers and build cache across worktrees. Lifecycle down
never runs a machine-wide prune, clears a shared builder or force-removes an immutable image ID. Isolated down
removes only reserved task image tags, project containers, private networks and disposable named volumes.
Main down preserves named data volumes. Unknown resource labels and foreign consumers, including stopped
containers, hold the affected teardown instead of being treated as disposable.

## Prepare PHP for native CI

The [GitHub workflow](../../.github/workflows/build.yml) requests the latest available PHP 8.5 patch, Xdebug
with features off by default, Composer 2, and the extensions for the lock and gate, including PCNTL and SQLite3.
Before installing the committed lock and dev tools, it prints the actual PHP executable's version and rejects
anything outside `^8.5.14`. To check an equivalent native environment, put that PHP and Composer on `PATH`,
then run:

```sh
composer install --no-interaction --prefer-dist --no-progress
./bin/build --native
```

Native verification never checks or starts a Compose project. If a prerequisite fails, fix the runner setup
or install the locked dependencies; the gate stops without falling back to Docker. It requires working Git
checkout metadata and rejects an alternate Git index. Native runs always execute the application checks freshly
and do not write the local Docker reuse pointer. Check GitHub Actions for the actual hosted revision and result;
a native run elsewhere or a local Docker run is not hosted evidence.

## The once-only build

`./bin/build` and `./bin/build --native` check a prepared checkout. Neither installs or updates dependencies,
audits, builds images, starts services, exports configuration or fixes source. The gate disables Composer network
access and the default Packagist repository in a private Composer home so locked PHP-version checks work offline.
Both take a Git/source snapshot and run read-only PHP planning once. The local Docker entry also verifies the
registered Compose project, exactly one running `app` container, the `/app` bind and a checkout marker read
inside that container. Both check the prepared Composer, Xdebug and vendor tools. Every fresh run shares these
ordered checks:

1. Composer manifest/lock, installed platform, runtime policy and repository governance.
2. PHP syntax/strict types/namespaces, Fight Common PHPCS, PHPStan, both Deptrac checks and Rector dry-run.
3. One complete PHPUnit run with line coverage and JUnit output, followed by suite attribution/report generation.
4. Safe production profile with test-only values, then public-package boundaries. If everything passes, the
   gate moves coverage reports into `var/reports/coverage/` and verifies the expected artifacts.

The gate stops on the first failing check and propagates its exit. Later checks did not run. The host compares
starting and final tracked/unignored bytes, path types, modes, Git HEAD/index and status on both success and
failure. A dirty starting tree is allowed; a change that leaves it dirty in the same way still fails if the bytes
or mode differ. The gate does not restore anyone's work. This is a before/after check, not a live monitor; it
cannot detect edits restored before the final observation. Unsupported or unreadable snapshots fail closed.

Each admitted run prints its absolute log path under canonical main's
`.runs/build/verification/<compose-project>/<run>/`. The log contains ordered commands, durations, exits and
warnings. The sibling `result.json` records checkout, project, HEAD and the final result. Keep these links in
Work or Land's TASK handoff so they still resolve after source retirement. Old coverage can remain after a
failed attempt; use the current run outcome, not the report directory alone. The disposable Docker success
pointer is `var/build.json` in the selected checkout; its run ID resolves only in that checkout's canonical
verification folder. Reuse requires matching app container/image/start, source, governing instructions, installed
`vendor/`, local `.env` bytes and mode if present, expected output artifacts, and unchanged original log and
result. A symlinked `.env`, a symlink in tracked or unignored source, or a tracked path beneath a symlink makes
application evidence ineligible for reuse. The host does not follow these links: an absolute link may resolve
differently inside `/app`, and a relative link may point outside the files being checked. The gate runs the app
checks freshly and does not save reusable evidence for redirected inputs. It does not prove arbitrary
container-internal changes or external service state. Ordinary planning record contents are excluded only from
application reuse; they are still snapshotted and checked freshly. Old formats, missing evidence and changed
inputs miss. Do not rerun the full suite because only the worker role changed.
`--force` invalidates prior reuse and deliberately runs the application gate fresh.

Both build modes, `./bin/phpunit` and the verification runtime lifecycle share `checkout.lock` in the
canonical per-project verification folder. The phase runner also locks test/report work inside the selected
checkout at `var/cache/build/container.lock` in case the Docker CLI disconnects before its child exits. The
checkout marker and private Composer scratch stay in `var/cache/build/<run>/`. The linked verification app
binds its exact checkout and read-only Git metadata, with no separate bind for canonical evidence. Main's
verification and web app containers still bind the entire main checkout at `/app`, which includes canonical
`.runs/`; the web service also binds main read-only. Mount visibility is not proof of an active reader, but
hold retirement under an overlapping mount unless the [guard qualifies it](#retire-docker-before-source).
Wait for the owner; never delete retained lock files to unblock a run. Under a running gate, do not change
source, vendor or runtime or run raw tool commands that write shared output. On interruption, wait for native
processes to exit; then inspect the printed log and final result. A missing result or an interrupted attempt
is not success. A hard kill may leave
private `var/cache/coverage.*` staging and no final snapshot; preserve the log, confirm the writer is gone and
run the gate again. No source cleanup or force reset is needed.

For linked checkouts the verification model `verification-compose.json` lives beside the pinned locator;
main uses `var/cache/verification/`. The selected runtime path contains generated Compose configuration
and a locator, not another resource inventory or worker/PID ledger. Application boot never depends on `.runs/`.
Keep evidence while consumed; record final results in the existing work record/PR before retiring exact owned
scratch and generated output. Preserve unknown/unique data and unrelated sessions. No new TASK record is
required for this explicitly authorized rollout.

### Adopt the evidence paths at an idle boundary

Before updating an existing checkout, let its old build, focused tests and verification lifecycle commands
finish, including any container-side phases. Old and new wrappers use different locks; do not overlap them
on the same checkout. Update through normal Git integration. Keep old logs, locks, and generated models in
place; the next normal build misses an old `var/build.json` and records a new result. A prepared verification
app remains usable. Its next verification lifecycle command renders a new model at the pinned runtime location.
No migration, installation setting, layout switch, or symlink is needed for the local wrappers.

For role handoffs and shared workflow upgrades, use the [target workflow binding](../../planning/agents/shared-workflows.md#run-evidence-and-safe-updates).

## Retire Docker before source

`bin/runtime finish` checks the exact checkout and publication identity before running public
`bin/down --worktree PATH`. Docker teardown comes before source removal. Repeating finish uses native Docker
inventories; unavailable inventory is an error. Preserve the locator until source retirement.
Do not delete source with raw Git/rm, force Worktrunk or bypass its hooks.

Review and QA may use exact local fixture proof for guarded runtime behavior. Live public `finish` is a
post-publication delivery check, not a prerequisite for technical acceptance or opening the PR. After required
independent acceptance, exact publication verification and durable outcome recording, run from the safe
canonical checkout with the dual-layout lifecycle. If that checkout cannot safely run the entry against the
published subject, record the exact hold in the delivery receipt and qualify it on the first eligible delivery
with the code in place. Do not patch main or create a synthetic PR to obtain proof.

Retire any enrolled route first using its existing supplier procedure; unenrolled loopback-only previews
have no supplier route to retire:

```sh
./bin/runtime finish --worktree /absolute/registered/path   --outcome /absolute/surviving/outcome.md --published-oid FULL_OID   --pr https://github.com/OWNER/REPOSITORY/pull/NUMBER
```

The outcome must survive outside disposable source. Finish checks the exact live PR, ref and published OID
before teardown so a different registration at the same path cannot inherit the original delivery proof.
For intentional runtime-only teardown, use `bin/down --worktree PATH`. The shared guarded remover requires
clean tracked/untracked source, no active source consumers and no filesystem protections.
All ignored files inside the delivered task checkout are disposable, including dependency installs and
build output. Save anything needed for delivery in the PR or surviving outcome before running finish. It rechecks effective
pre/post-remove hooks in both canonical and target contexts. Only absent hooks or the exact repository hook
in `.config/wt.toml` are admitted; unknown/user/changed hooks retain source without suppressing Docker down.
Native per-invocation consent never persists trust or skips a hook. A canonical checkout missing the supported
`bin/down` must adopt it through normal delivery before removal; do not patch an active main checkout to
circumvent that hold.

An open PR qualifies once it is ready for review and its exact head is published. Check status
does not affect cleanup. A verified merged PR also qualifies.
Finish uses Worktrunk's ordinary clean-source and non-force branch rules. An unchanged unmerged local ref may
be retained; the remote PR head is not deleted. Check source, registration, local ref, Docker resources and
runtime state separately. Source and generated runtime paths both need host-consumer checks. Inspect all
container mounts, including stopped containers, before probing processes: disjoint binds need no probe, direct
binds hold, and a parent bind requires readable process views under the same mount namespace and root.
The guard checks mounts and native host readers again after slower admission work, before native source or
runtime removal. These are snapshots, not exclusion locks. Do not stop shared services to clear a hold.
If Git removal completed but the locator survives, retry with the same absolute path and revision so finish can
verify and retire only the remaining effects. After success, repeat with the original absolute path, including
for an existing legacy checkout registered outside the standard layouts. Do not redirect through a surviving
ref. With no registration or locator, finish only verifies absence of the exact path, configuration and native
project resources. It cannot prove a previous retirement or ref outcome; keep the original outcome for that.
Any remaining unlocated resources, alias or conflicting identity hold cleanup.

## Runtime-free qualification fixtures

An owning qualification caller can pass `runtime_free_fixture=True` to
`scripts/local_tooling/worktrunk.py`'s guarded `remove` with the fixture's canonical primary, exact linked
checkout and expected commit. This is for generated local Git fixtures. The caller must establish ownership.
The guard requires absent remotes, application declarations, runtime settings and project Docker resources,
successful native inventories and absent effective removal hooks. The existing source, ancestry, consumer
and protection checks still apply. Retry only with the original absolute path. Published delivery and
application or QA environments use the Docker-first path above.

## Local QA and shared HTTPS

Browser and HTTPS checks need the full web stack. The verification app has no published HTTP port. From
inside the selected linked checkout, wait for any build or focused test to finish. If you started the
verification app, stop it first with `./bin/down --verification --worktree "$PWD"`. Continue only after it
succeeds: the two modes use the same Compose project and private network. Do not use full-stack teardown for
this switch; verification teardown keeps dependencies and the image tag.

Start the full stack with `./bin/up --worktree "$PWD"` (without `--verification`), and prepare dependencies
with `./bin/composer install --no-interaction --prefer-dist --no-progress` if not already prepared. For main,
run from the canonical checkout and omit `--worktree "$PWD"` in both lifecycle commands. `--build-only`
prepares images without starting HTTP services and is not browser setup.

The QA agent runs browser checks and captures evidence in the canonical QA run. Use the loopback URL from
`./bin/runtime docker compose ps` only for a loopback check. For an enrolled HTTPS check, verify the selected
checkout and its registered origin using normal DNS and TLS; a healthy stack or a `200` alone does not identify
the checkout. If the authorized fixture, browser or trust prerequisites are missing, follow the
[independent QA incomplete-check rule](../../planning/CONVENTIONS.md#independent-qa-and-evidence).
A person may preview a result without providing test evidence.

The following shared HTTPS setup commands are for an already authorized setup or preview, not a QA fallback.
Use them from the selected checkout with an absolute path to a Fight Agent OS supplier checkout that supports
framework previews. QA does not change enrollment, DNS or trust to obtain a passing check.

```sh
./bin/ingress certificate --certificate-action setup --supplier "$supplier"
./bin/ingress preview --supplier "$supplier"
```

Operate the shared supplier separately. In Herd mode, render the owned include after certificate setup
and before preview. For a single framework, use `./bin/ingress herd-config --supplier "$supplier"`.
For multiple frameworks, render all consumers together using the supplier's documented command.
Inspect, install, syntax-check and reload the owned Herd include explicitly. See
`docs/engineering/RESOURCE_LIFECYCLE.md` in Fight Agent OS for details.

The framework owns its HTTP service and readiness. Stop the linked web stack and its gateway together using
`./bin/down --worktree "$PWD"` (or `./bin/down` from main). Remove its preview leaf explicitly with
`./bin/ingress certificate --certificate-action remove --supplier "$supplier"` after teardown.

## Maintainer ownership

`etc/local-tooling.json` binds the project name, runtime resource names and reusable output paths.
`scripts/Tooling/` owns host verification and the app-only lifecycle; `scripts/local_tooling/` retains the full
web, ingress and guarded retirement adapters. Guarded native removal modules
(`resources.py`, `source.py`, `publication.py`, `worktrunk.py`) were adopted verbatim from Fight Agent OS
`scripts/resource_lifecycle` at `cbdf91562b2a5a8afb1c67cb83f24891f52015c5` (2026-11-02). Runtime selection and
build evidence are local adaptations, not copied provider application services. Changes require explicit
comparison and qualification; no private-path dependency, symlink or automatic synchronization is installed.
Validate these tools directly with native Compose/Worktrunk and normal gates, outside product test suites.

CodeIgniter’s native generated `writable/cache` and `writable/logs` trees are output artifacts: their final bytes are verified before reuse. Tracked files in output trees remain source inputs.

Local development builds set native `BUILDX_NO_DEFAULT_ATTESTATIONS=1` for the build command so cached executable layers retain a stable immutable image identity instead of a timestamped attestation index. Release/publication commands retain their own policy. This does not permit publishing local images.

Use `./bin/runtime docker ps` to list all selected-checkout containers and their published ports, including plain-run tool previews. `docker compose ps` lists Compose services only.

CLI and Composer wrappers use the invoking host UID/GID, with a temporary home and checkout-local Composer cache, so generated files remain host-readable on Linux. The gate verifies `writable/fight-common-storage` as a generated output artifact; it preserves this application storage during preparation. Changed storage invalidates reuse. Existing unreadable storage is an explicit verification failure; tooling never changes its ownership or deletes it to obtain a cache hit.

## Automatic local domain registration

The reviewed local Fight installation owns its canonical `var/local-ingress/hosts.json`.
Configure discovery once with that supplier's `bin/local-domain install`, or set
`FIGHT_INGRESS_SUPPLIER` to its absolute checkout path for one invocation. Discovery
uses `fight/local-ingress.json` beneath `XDG_CONFIG_HOME` (default `~/.config`), never
a private author path. DockerProxy is optional; the standard supplier supports its
own loopback front door and scoped DNS. Unenrolled projects retain ordinary startup.

Enroll this app's chosen `local.{domain}` explicitly using the supplier's
`bin/local-domain plan --project-root /absolute/canonical/app --namespace local.example.com
--primary`, then apply the printed plan. `local.example.com` is illustrative; this
starter does not choose a public domain for its users. DNS, trust and project leaf
preparation remain separate explicit operator operations.

Once enrolled, `bin/up --worktree /exact/path --task TASK-NNNNN` updates the shared
local registry, including build-only preparation. Existing bindings remain stable;
new worktrees may infer a TASK only from `feature/task-NNNNN-*` and its actual record.
Normal startup then connects the running app through its exact HTTPS preview.
Main uses its explicitly assigned base name. Missing configured supplier, certificate
or routing prerequisites fail clearly. No fallback origin, silent CA enrollment,
shared service restart or database import occurs.

`bin/ingress` can use the same discovery pointer when `--supplier` is omitted.
`bin/down` stops only the selected runtime and gateway; it retains the binding for restart.
Do not use shared ingress shutdown to stop a checkout. Before enrolled source retirement,
save the original supplier's proof outside the disposable checkout, then apply only the exact
reviewed binding-removal plan while the checkout is still registered. A missing binding is
not proof of retirement. Hold source or saved-state removal when proof or its guard is unavailable;
independently safe scoped Docker teardown can still proceed.

[TASK-00045](https://github.com/johnnickell/project-codeigniter/blob/c19d708db60b02d9c85912d07f9db341f65d3a04/planning/tasks/00045-TASK.md) tracks the missing launcher integration. Until it is
verified, don't assume `bin/up` or standalone preview pins the binding, or that plain `finish` checks
supplier proof. For changes to this handoff, use supplier commands for registry operations. Pass the
supplier's ID and host unchanged to enrolled preview, use exact-checkout lookup for standalone preview,
and keep the existing unenrolled startup and registry-free `--verification` behavior. Discover required
commands via supplier help, not the PHP toolchain API or registry schema version. If a required command
or binding check fails, stop the affected operation without falling back to another origin or reading
the registry directly.

Project leaves cover the base and one-level wildcard; use explicit certificate
`renew`/`restore` and refresh affected gateways, preserving the shared CA.

This adapter rollout was authorized with Fight Agent OS TASK-00589 on 2026-11-10.
Only local tooling changes; no framework product capability or dependency upgrade.
Validate with native commands and this repository's full gate. Independent acceptance,
publication and live installation remain separate from implementation.
