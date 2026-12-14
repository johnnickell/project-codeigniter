"""Resolve Git ownership and pin the checkout's generated runtime state."""
import hashlib
import json
from pathlib import Path
import re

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


def locator(paths, checkout, project):
    path = paths[0] / 'locator.json'
    require(not path.is_symlink() and (not path.exists() or path.is_file()), 'Invalid runtime locator')
    if not path.exists():
        return None
    entry = json.loads(path.read_text())
    require(isinstance(entry, dict) and entry.get('path') == str(checkout) and entry.get('project') == project
            and isinstance(entry.get('branch'), str)
            and entry.get('runtime', str(paths[0])) == str(paths[0]), 'Locator identity mismatch')
    require(paths[0].parent.name != 'runtime' or entry.get('runtime') == str(paths[0]),
            'External runtime locator must pin its state path')
    return entry


def pin(paths, checkout, project, entry):
    require(locator(paths, checkout, project) is not None or not paths[0].exists(),
            'Unlocated runtime configuration; inspect before writing')
    write_private(paths[0] / 'locator.json', json.dumps({**entry, 'project': project, 'runtime': str(paths[0])}) + '\n')


def common(root):
    return Path(text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], root)).resolve()


def resolve(root, selector=None, removed=False):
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
            shared = workspace(safe)
            require(checkout != shared and (shared not in checkout.parents or checkout.parent == shared / 'source')
                    and checkout not in safe.parents, 'Worktree is not an exact source slot')
        return safe, checkout, identity(safe, checkout), entry
    require(removed and Path(selector).is_absolute() and str(Path(selector)) == selector,
            'Expected a registered worktree or exact retired absolute path')
    checkout = Path(selector)
    directory(checkout)
    require(not checkout.exists(), 'Foreign source is not a registered checkout')
    project = identity(safe, checkout)
    paths = state_paths(safe, checkout, project)
    entry = locator(paths, checkout, project)
    if entry is None:
        require(checkout.parent in (safe / '.runs/worktrees', workspace(safe) / 'source')
                and not any(path.exists() for path in paths), 'Unlocated checkout/runtime; cannot prove retirement')
    return safe, checkout, project, entry
