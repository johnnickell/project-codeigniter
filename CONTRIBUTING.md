# Contributing

Read `AGENTS.md`, `ARCHITECTURE.md`, `planning/README.md`, `planning/CONVENTIONS.md`, and the focused local planning rules before proposing a change. Use EPICs for destinations, TICKETs for requirements, and TASKs for independently verifiable implementation.
Create or update the approved TASK, update behavior documentation, and run `./bin/build` before requesting review.
Record status/priority in metadata, then run `./bin/planning-check --write` and `./bin/planning-check`; do not edit
generated Board/index rows. See `planning/tasks/BOARD.md` for execution and `planning/MIGRATION.md` for old IDs.

For shared Pi skills, use the [target workflow binding](planning/agents/shared-workflows.md) for capability
resolution, native selection, retained RPC resume and independent delivery boundaries. `next` recommends only;
explicit `/skill:build` coordinates delivery, while `./bin/build` only verifies a checkout. Runtime observations are
not canonical Review/QA evidence. Do not install resources, enroll or run paid probes as implicit setup.

Use [Agent OS managed host PHP](docs/engineering/LOCAL_TOOLING.md#managed-host-php) for planning and the build.
Planning-only changes need no application setup. For application checks, start the [selected stack](docs/engineering/LOCAL_TOOLING.md#prepare-the-verification-app)
and run `./bin/composer install --no-interaction --prefer-dist --no-progress` if dependencies are not prepared.
Keep `app` running for `./bin/build`, which never installs dependencies or starts services. For the same
application checks without Docker, see [native PHP and Composer](docs/engineering/LOCAL_TOOLING.md#prepare-php-for-native-ci). See the
[gate guide](docs/engineering/LOCAL_TOOLING.md#the-once-only-build) for logs, locking and failure recovery.
Do not publish tags, packages, templates, or distributions as part of a code change.

Dependency updates and compatibility exploration require deliberate maintenance work. Do not restore support
receipts, lowest/latest certification lanes, tests of gate/verifier scripts, or fake tool output fixtures as
application tests. Preserve real behavior and important package-integration outcomes; see `tests/README.md`.
The retirement decision in TASK-00007 supersedes the old recurring certification obligation, not its history.
It does not complete broader dependency or engineering adoption; EPIC-00002 tracks the remaining decisions.
