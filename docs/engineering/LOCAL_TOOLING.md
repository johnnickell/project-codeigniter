# Local runtime and verification

Use one managed Compose stack for application checks and local previews. Install and register `fight-project`
using the [Agent OS project runbook](https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/PROJECT_ENVIRONMENTS.md).
A bound Pi worker uses `fight_project` for lifecycle commands. Planning-only verification needs neither Docker
nor an application setup. No command here enrolls a domain or changes DNS, trust or shared ingress.

For local account setup, follow the [fresh PostgreSQL bootstrap](LOCAL_ACCOUNT.md#fresh-postgresql-bootstrap)
procedure in the same selected checkout.

## Managed host PHP

The build and planner use the verified Agent OS API 1 toolchain, separately from application PHP `^8.5.14`.
If the launcher or exact pair is missing, follow the [Agent OS install and recovery procedure](https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/LOCAL_TOOLING.md#install-and-select-an-exact-provider)
using an exact Agent OS qualification handoff or release record for your platform. Require `planning` for
`./bin/planning-check` and both `planning` and `verification-selection` for local `./bin/build`.
The default launcher is `$HOME/.fight-php-tooling/fight-tooling`. Use `FIGHT_TOOLING_LAUNCHER` and
`FIGHT_TOOLING_PAIR` for an explicitly selected installation and pair; do not fall back to system PHP.
GitHub Actions installs the pair with the pinned setup action and the configured `FIGHT_TOOLING_KIT` repository
variable. A compatible kit update changes that selection, not this repository. Hosted jobs start fresh.
`./bin/planning-check` is read-only; use `--write` only to refresh validated planning views.
Python 3 is needed only by `./bin/archive-planning`: the shared archive API does not repair incoming and
outgoing Markdown links. Preview before applying an explicitly authorized archive.

## Worktree layout support

For a fresh standalone checkout, `fight-project` defaults to the canonical checkout's `HEAD` as the base.
Run `fight-project project-codeigniter worktree TASK-NNNNN` only after verifying the canonical checkout is clean
on `develop`, its `HEAD` matches the fetched `origin/develop` revision for the TASK, and `FIGHT_PROJECT_BASE_OID`
is unset.
If those conditions are not met, use bound Pi selection with the verified `develop` revision; do not let `up`
allocate from an unverified base. Select main only with `--main`.
The [sibling layout declaration](../../.config/fight-worktree-layout) places source under
`<main-parent>/.worktrees/project-codeigniter/source/` and runtime under the adjacent `runtime/` directory.
Keep an existing registered checkout and its saved installation on resume, including older in-repository
layouts. Do not move a registration, guess a project name, or create another checkout to clear a hold.
Use `status` or `logs` without starting services. Keep durable evidence under canonical main's `.runs/`.
The `output` action reports the selected runtime output path without creating it.

## Prepare the verification app

For main, substitute `--main` for `TASK-NNNNN`. Run application wrappers inside the selected checkout:

```sh
fight-project project-codeigniter up TASK-NNNNN
./bin/composer install --no-interaction --prefer-dist --no-progress # if dependencies are not prepared
./bin/build
fight-project project-codeigniter status TASK-NNNNN
```

Compose starts PHP-FPM and waits for its socket before starting Nginx. Nginx's health check serves a static
file so readiness does not require vendor files. This is not proof of a browser or database journey.
The app uses the host UID/GID and mounts its own source at `/app` and linked Git metadata read-only.
Composer, PHP and tests write to the selected checkout, including `vendor/`, `var/cache/`,
`var/reports/` and `writable/`. Composer and Docker layer caches remain; no application result is reused.

`./bin/exec` targets the same `app` service via `fight-project exec`; Composer and focused PHPUnit use it too.
A linked checkout must be on its registered TASK or QA branch. The wrappers never start a stack. Use direct
`fight-project … exec … web …` for Nginx commands, or to name a service explicitly.

## Stop or restart a preview

When the owning workflow no longer needs the preview and no checks or writers are active, stop the selected
stack with `fight-project project-codeigniter stop TASK-NNNNN` (use `--main` only for a main preview). A bound Pi
worker uses `fight_project` on its assigned checkout. Stop withdraws live routes but keeps the checkout and
volumes. Repeat `up` on the same selection to restart. Only the authorized owner can
[retire Docker and source](#retire-docker-before-source).

## Rebuild a rejected app

Use the selected project's original installation. Check `status` and `logs` after a startup failure, correct
only the affected prerequisite, then repeat `up` on that selection. Compose builds the declared images with
its normal layer cache and replaces services when their images change. Do not change runtime or select main
to get a passing gate.
Keep existing legacy stacks and interrupted teardown with the installation that created them. Do not feed
old locator files into the managed runtime or delete them to force adoption.

## Prepare PHP for native CI

The [Build workflow](../../.github/workflows/build.yml) compares committed event SHAs with the shared selector.
Planning-only runs check comparison whitespace and validate planning without application PHP, Composer, Docker
or ingress. Other runs prepare native PHP `^8.5.14`, Composer 2, Xdebug, the PostgreSQL PHP extension and
locked dev dependencies before calling `./bin/build --native`. For a matching local native run, prepare those same app inputs on `PATH` and
install the managed host pair first. Native runs never start Docker. Local results are not hosted evidence.

## Export form metadata

Register the receiving Action on a native route and give its `#[Validation]` declaration a unique form name.
Spark uses the native registered-controller inventory, so HTTP method and hostname restrictions do not
hide forms from the export. Unnamed declarations stay server-only; mark private fields or unsupported
browser rules `serverOnly`. The same declarations still govern submissions on the server.

After changing a public declaration, run `./bin/exec php spark validation:forms export` and commit the
refreshed files in `app/Validation/`. Fight Common projects the supported client rules. The build checks the
files without rewriting them. Keep them outside the web root; `GET /api/v1/validations/{form}` serves them
to the same-origin browser client and returns `404` for unknown forms.

Set `app.baseURL` to the public HTTPS root. Existing installs that set `accounttransport.origin` continue to
use that explicit origin for metadata reads. The endpoint needs no account or CSRF key.

## The once-only build

`./bin/build` includes staged, unstaged and untracked source in selection against `origin/develop`. A proven
planning-only comparison runs whitespace and planning offline; missing comparison evidence selects the full
gate. `./bin/build --native` explicitly runs the full native gate. Neither entry installs or updates packages,
fixes source or applies Rector changes. Full runs validate planning, then run:

1. Composer manifest/lock, installed platform, runtime policy and governance.
2. PHP syntax/strict types/namespaces, Fight Common PHPCS, PHPStan, Deptrac and Rector dry-run.
3. A read-only check of packaged form metadata, then one complete PHPUnit run with line coverage
   and JUnit output, followed by report attribution.
4. Safe production profile and public dependency checks, then fresh coverage publication under `var/reports/coverage/`.

Each full run streams output and records `build.log` and `result.json` under main's
`.runs/build/verification/<project>/<run>/`. The first nonzero exit stops later checks. The build compares
tracked and unignored source, modes, HEAD, index and status before and after on success or failure. The app
reads a marker from the exact checkout bind before running the suite. The gate lock and the shared application
phase lock protect verification output, not the whole runtime. Do not change Git, source, vendor or runtime or
run tools that write the same files during a gate. Wait for native writers to exit after interruption; a missing
result, interrupted run or old coverage directory is not a pass. Keep the log in the TASK handoff.

## Retire Docker before source

Land records delivery evidence outside source and uses bound `down` once for the eligible published TASK;
independent QA owns its disposable fixture and bound cleanup. Follow the Agent OS runbook for exact published
head and PR proof, safe working directory, and interruption recovery. Retire only selected services, task image
tags, private networks, disposable volumes and owned routes. Preserve main data, external storage, unpublished
work, the remote branch and canonical evidence. A native teardown failure holds source removal. Repeat only
unfinished operations on the saved installation. No separate hook, global Docker scan or dependency purge.

## Local QA and shared HTTPS

For a credential-free smoke test, run `fight-project project-codeigniter exec TASK-NNNNN web wget -q -O /dev/null
http://127.0.0.1/` in the selected stack. For browser smoke, use the loopback port for `web` shown by the Docker
dashboard under that exact Compose project. Never use HTTP for an account journey. For authorized HTTPS checks, use only the
verified URL returned by `up` for the existing binding, with normal DNS and certificate validation. Missing
preview prerequisites leave that scenario incomplete under the
[independent QA rule](../../planning/CONVENTIONS.md#independent-qa-and-evidence).

## Automatic local domain registration

Agent OS owns binding selection and routes; CodeIgniter declares only the private `web` backend. Do not run
separate consumer registry or gateway commands. An unenrolled checkout needs no binding to start or verify.
See the [retired v3 ingress plan](https://github.com/johnnickell/project-codeigniter/blob/c19d708db60b02d9c85912d07f9db341f65d3a04/planning/tasks/00045-TASK.md)
for historical context, not current startup or recovery instructions.
