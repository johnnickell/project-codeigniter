# WF-001 latest stable release compatibility

**Historical check.** AccessControl 0.12.0 excluded Common 2.0.0 at the time of this check. The subsequent
[TASK-00003 trial](../../tasks/archive/00003-TASK.md) installed AccessControl 0.13.0 with Common 2.0.0. See
[WF-001](../tickets/WF-001-released-package-contract-audit.md) for the remaining audit.

## Question

Can the latest stable Fight Common and Fight AccessControl releases be installed together for the public-contract audit?

## Short answer

No. Packagist lists Fight Common **2.0.0** and Fight AccessControl **0.12.0** as their latest stable releases. AccessControl 0.12.0 requires Common `^1.5.1`, which excludes 2.0.0. This direct constraint blocks the approved pair before installation or contract auditing.

## Sources

- [Fight Common Packagist release metadata](https://repo.packagist.org/p2/johnnickell/fight-common.json) lists `v2.0.0` at `56cf8f590f68b73b440ca77e64dd4bc977a93e2f`.
- [Fight AccessControl Packagist release metadata](https://repo.packagist.org/p2/johnnickell/fight-access-control.json) lists `v0.12.0` at `3802c3c34b94b5eb8ad74fe2140d2e35f65698c6`. The [immutable release manifest](https://github.com/johnnickell/fight-access-control/blob/3802c3c34b94b5eb8ad74fe2140d2e35f65698c6/composer.json) confirms the constraint.

## Next

Wait for an AccessControl stable release that supports Common 2.x, then recheck both latest stable releases and verify an isolated Composer install before auditing. Do not fall back to Common 1.x without a new scope decision. This check did not run Composer or change the project dependencies. The separate [Common 2.0 migration investigation](../../tasks/archive/00003-TASK.md) keeps its own requirements and status.
