"""Resolve Git ownership and pin the checkout's generated runtime state."""
import hashlib
import json
from pathlib import Path
import re
import stat

from .resources import registrations, require, text, write_private


def identity(safe, checkout):
    return 'fight-wt-' + hashlib.sha256((str(safe) + '\0' + str(checkout)).encode()).hexdigest()[:12]


def workspace(safe):
    return safe.parent / '.worktrees' / safe.name


def directory(path):
    require(path.is_absolute() and path.resolve() == path and
            all(not part.is_symlink() and (not part.exists() or part.is_dir())
                for part in (path, *path.parents)), 'Aliased or non-directory path: ' + str(path))


def state_paths(safe, checkout, project):
    require(re.fullmatch(r'[a-z0-9][a-z0-9_-]*', project), 'Invalid Compose project')
    old = safe / 'var/worktrees' / project
    cache = safe / '.runs/compose' / project
    new = workspace(safe) / 'runtime' / project
    for path in (old, cache, new):
        directory(path)
    external = checkout.parent == workspace(safe) / 'source'
    require(not new.exists() or (external and not (old.exists() or cache.exists())),
            'Competing runtime state or external state without its exact source slot')
    return (new,) if external and not (old.exists() or cache.exists()) else (old, cache)


def state_identity(path):
    directory(path)
    info = path.lstat()
    return [info.st_dev, info.st_ino]


def locator(safe, paths, checkout, project):
    path = paths[0] / 'locator.json'
    require(not path.is_symlink() and (not path.exists() or path.is_file()), 'Invalid runtime locator')
    if not path.exists():
        return None
    require(path.lstat().st_nlink == 1, 'Aliased runtime locator')
    entry = json.loads(path.read_text())
    require(isinstance(entry, dict) and entry.get('path') == str(checkout) and entry.get('project') == project
            and isinstance(entry.get('branch'), str)
            and entry.get('runtime', str(paths[0])) == str(paths[0]), 'Locator identity mismatch')
    require(paths[0].parent.name != 'runtime' or entry.get('runtime') == str(paths[0]),
            'External runtime locator must pin its state path')
    if 'main' in entry or 'identity' in entry:
        require(entry.get('main') == str(safe) and entry.get('runtime') == str(paths[0])
                and entry.get('identity') == state_identity(paths[0]), 'Replaced or moved runtime state: ' + str(paths[0]))
    return entry


def pin(safe, paths, checkout, project, entry, *, reconcile=None, legacy_head=None):
    state = paths[0]
    saved = locator(safe, paths, checkout, project)
    require(saved is not None or not any(path.exists() for path in paths),
            'Unlocated runtime configuration; inspect before writing')
    value = {**entry, 'project': project, 'runtime': str(state)}
    if checkout != safe:
        if reconcile is not None:
            previous = value if legacy_head is None else {**value, 'head': legacy_head}
            require(saved == previous and all(not path.exists() for path in paths[1:])
                    and state_identity(state) == reconcile,
                    'Legacy locator or observed runtime identity changed; retain state')
        elif saved is None:
            state.mkdir(parents=True, mode=0o700)
        else:
            require('identity' in saved, 'Unpinned worktree locator; inspect before reconciliation')
        identity = state_identity(state)
        require(identity == (reconcile if reconcile is not None else (saved or {}).get('identity', identity)),
                'Runtime identity changed before pinning')
        value.update(main=str(safe), identity=identity)
    write_private(state / 'locator.json', json.dumps(value) + '\n')


def common(root):
    return Path(text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], root)).resolve()


def source_slot(safe, checkout):
    shared = workspace(safe)
    require(checkout != shared and (shared not in checkout.parents or checkout.parent == shared / 'source')
            and checkout not in safe.parents, 'Worktree is not an exact source slot')


def source_absent(path):
    # Only a missing component proves absence; do not follow aliases or swallow lookup errors.
    existing = path
    for part in (*reversed(path.parents), path):
        try:
            mode = part.lstat().st_mode
        except FileNotFoundError:
            existing = part.parent
            break
        require(stat.S_ISDIR(mode), 'Aliased or non-directory source: ' + str(part))
    require(existing.resolve(strict=True) == existing, 'Aliased source: ' + str(path))
    return existing != path


def resolve(root, selector=None, removed=False, *, docker_only=False):
    entries = registrations(root)
    safe = Path(entries[0]['path'])
    directory(safe)
    require(safe.is_dir() and text(['git', 'rev-parse', '--show-toplevel'], safe) == str(safe)
            and common(safe) == common(root), 'Canonical main Git ownership mismatch')
    if selector is None:
        return safe, safe, safe.name, entries[0]
    found = [entry for entry in entries if selector in
             (entry['path'], entry['branch'], Path(entry['path']).name)]
    require(len(found) <= 1, 'Ambiguous worktree; use the exact registered path')
    if found:
        entry = found[0]
        checkout = Path(entry['path'])
        directory(checkout)
        require(checkout.is_dir() and text(['git', 'rev-parse', '--show-toplevel'], checkout) == str(checkout)
                and common(checkout) == common(safe), 'Registered worktree identity changed')
        if checkout != safe:
            source_slot(safe, checkout)
        return safe, checkout, identity(safe, checkout), entry
    require(removed and Path(selector).is_absolute() and str(Path(selector)) == selector,
            'Expected a registered worktree or exact retired absolute path')
    checkout = Path(selector)
    source_slot(safe, checkout)
    denied = None
    try:
        require(source_absent(checkout), 'Foreign source is not a registered checkout')
    except PermissionError as error:
        if not docker_only:
            raise
        denied = error
    project = identity(safe, checkout)
    paths = state_paths(safe, checkout, project)
    entry = locator(safe, paths, checkout, project)
    # A pin can authorize explicit Docker teardown, but cannot prove source absence.
    if denied is not None and (entry is None or 'identity' not in entry):
        raise denied
    if entry is None:
        require(not any(path.exists() for path in paths), 'Unlocated checkout/runtime; cannot prove retirement')
    return safe, checkout, project, entry
