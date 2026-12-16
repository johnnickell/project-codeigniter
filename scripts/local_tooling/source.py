"""Source-removal guards, independent of explicit disposable Docker teardown."""
import json
import os
import re
from pathlib import Path, PurePosixPath
import stat
import subprocess
import sys

from .preparation import lookup
from .resources import Hold, query, require, text


def parent_mount_unused(container, mount, path, source, safe):
    """Qualify parent-only exposure without stopping unrelated application services"""
    target = str(PurePosixPath(mount['Destination']) / path.relative_to(source))
    require(container['State']['Running'], 'Parent source mount requires live consumer qualification')
    configured = json.dumps({key: container['Config'].get(key) for key in ('WorkingDir', 'Entrypoint', 'Cmd')})
    require(target not in configured, 'Container configuration consumes candidate source')
    invisible = 'Parent-mounted container process visibility unavailable with configured identity: ' + container['Id'][:12]
    host = container['HostConfig']
    require(host['PidMode'] in ('', 'private') and not host['Privileged'] and
            not {'ALL', 'SYS_ADMIN', 'CAP_SYS_ADMIN'} & {cap.upper() for cap in host.get('CapAdd') or []} and
            all(not PurePosixPath(m['Destination']).is_relative_to('/proc') for m in container['Mounts']),
            invisible)
    # Use the configured identity. The projected path is meaningful only in a
    # proven common root and mount namespace; unobservable or racing tasks hold.
    # Return status only: no process arguments, descriptors or private data escape.
    script = r'''
self=/proc/$$
[ "$self/ns/pid" -ef /proc/1/ns/pid ] || exit 2
[ "$(readlink "$self/root")" = / ] || exit 2
awk '$4 == "/" && $5 == "/proc" && $(NF-2) == "proc" && $NF !~ /(^|,)hidepid=/ { visible = 1 }
     END { exit !visible }' "$self/mountinfo" || exit 2
for process in /proc/[0-9]*; do
    [ "$process" = "$self" ] && continue
    threads=$(ls -A "$process/task") || exit 2
    [ -n "$threads" ] || exit 2
    for tid in $threads; do
        task="$process/task/$tid"
        [ "$task/ns/mnt" -ef "$self/ns/mnt" ] && [ "$task/root" -ef "$self/root" ] &&
            [ "$(readlink "$task/root")" = / ] || exit 2
        grep -F -q -- "$1" "$task/cmdline" "$task/maps"
        status=$?
        [ "$status" -eq 0 ] && exit 3
        [ "$status" -eq 1 ] || exit 2
        fds=$(ls -A "$task/fd") || exit 2
        for descriptor in cwd exe; do
            value=$(readlink "$task/$descriptor") || exit 2
            case "$value" in "$1"|"$1"/*|"$1 (deleted)") exit 3 ;; /*) ;; *) exit 2 ;; esac
        done
        for fd in $fds; do
            value=$(readlink "$task/fd/$fd") || exit 2
            case "$value" in
                "$1"|"$1"/*|"$1 (deleted)") exit 3 ;;
                /*|'pipe:['*']'|'socket:['*']'|anon_inode:*) ;;
                *) exit 2 ;;
            esac
        done
    done
done
'''
    result = subprocess.run(['docker', 'exec', container['Id'],
                             'sh', '-c', script, 'source-consumer-check', target],
                            cwd=safe, capture_output=True, text=True, timeout=60)
    require(result.returncode != 3, 'Parent-mounted container consumes candidate source: ' + container['Id'][:12])
    require(result.returncode == 0 and not result.stderr, invisible)


def readonly_docker_handles(output, safe):
    """Admit only positively identified macOS Docker file-sharing read handles"""
    records, process, descriptor = [], {}, None
    for line in output.splitlines():
        key, value = line[:1], line[1:]
        if key == 'p':
            process, descriptor = {'pid': value}, None
        elif key == 'u':
            process['uid'] = value
        elif key == 'f':
            descriptor = {'process': process, 'fd': value}
            records.append(descriptor)
        elif descriptor is not None and key in ('a', 't'):
            descriptor[key] = value
    require(records, 'Source consumer visibility unavailable')
    qualified = set()
    for record in records:
        process = record['process']
        require(record.get('a') == 'r' and record.get('t') in ('REG', 'DIR') and
                record['fd'].removeprefix('*').isdigit() and process.get('uid') == str(os.getuid()),
                'Source has active/unknown cwd, writer or reader; retain source')
        pid = process['pid']
        if pid not in qualified:
            executable = text(['ps', '-p', pid, '-o', 'comm='], safe)
            require(executable == '/System/Library/Frameworks/Virtualization.framework/Versions/A/'
                                  'XPCServices/com.apple.Virtualization.VirtualMachine.xpc/Contents/MacOS/'
                                  'com.apple.Virtualization.VirtualMachine',
                    'Source reader is not qualified Docker file sharing')
            handles = text(['lsof', '-nP', '-p', pid, '-Fn'], safe).splitlines()
            disk = Path.home() / 'Library/Containers/com.docker.docker/Data/vms/0/data/Docker.raw'
            require(disk.is_file() and 'n' + str(disk) in handles,
                    'Virtualization reader lacks actual Docker runtime backing evidence')
            qualified.add(pid)


def bind_source(reported):
    """Resolve only a missing suffix; denied inspection and dangling aliases hold."""
    require(reported.is_absolute() and '..' not in reported.parts, 'Container bind source visibility unavailable')
    ancestor = reported
    try:
        while True:
            try:
                resolved = ancestor.resolve(strict=True)
                return resolved, resolved / reported.relative_to(ancestor)
            except FileNotFoundError:
                try:
                    ancestor.lstat()
                except FileNotFoundError:
                    require(ancestor != ancestor.parent, 'Container bind source root unavailable')
                    ancestor = ancestor.parent
                else:
                    raise
    except (OSError, RuntimeError) as error:
        raise Hold('Cannot inspect container bind source ' + str(reported) + ': ' + str(error)) from error


def check_mounts(paths, safe):
    # Inspect running and stopped mounts before any process probe. An exact or
    # child bind always holds, even if Docker reports a missing path.
    from .runtime import container_inventory

    if not paths:
        return
    containers = container_inventory(safe)
    names = sorted({mount['Name'] for container in containers for mount in container['Mounts']
                    if mount['Type'] == 'volume'})
    volumes = {value['Name']: value for value in query(['docker', 'volume', 'inspect', *names], safe)} if names else {}
    require(set(volumes) == set(names), 'Container volume visibility unavailable')
    parents = []
    unverified = None
    for container in containers:
        for mount in container['Mounts']:
            kind = mount['Type']
            if kind in ('tmpfs', 'image'):
                continue
            if kind == 'volume':
                volume = volumes[mount['Name']]
                require(volume['Driver'] == 'local', 'Container volume backing storage is unknown')
                options = volume.get('Options') or {}
                if options:
                    require({'bind', 'rbind'} & set(options.get('o', '').split(',')) and options.get('device'),
                            'Container volume backing storage is unknown')
                reported = Path(options.get('device', mount['Source']))
                host_bind = bool(options)
            else:
                require(kind == 'bind', 'Container mount type is unknown')
                reported = Path(mount['Source'])
                host_bind = True
            ancestor, source = bind_source(reported)
            for path in paths:
                # Filesystem identity also catches aliases on case-insensitive hosts.
                require(not reported.is_relative_to(path) and not source.is_relative_to(path) and
                        not any(part.samefile(path) for part in (ancestor, *ancestor.parents)),
                        'Bind dependency remains for ' + str(path) + '; release its exact consumer')
                if source in path.parents:
                    require(kind == 'bind', 'Parent volume dependency remains for ' + str(path))
                    parents.append((container, mount, path, source))
                else:
                    require(reported not in path.parents and
                            not (ancestor == source and any(source.samefile(parent) for parent in path.parents)),
                            'Ambiguous or missing parent mount for ' + str(path))
            if host_bind and ancestor != source:
                state = container['State']
                # For a missing suffix, Docker's configured path cannot qualify a live mount.
                if not (state.get('Status') in ('created', 'exited') and state.get('Pid') == 0 and
                        all(state.get(key) is False for key in ('Running', 'Restarting', 'Paused', 'Dead'))):
                    unverified = unverified or (container['Id'][:12], kind, mount['Destination'])
    for container, mount, path, source in parents:
        parent_mount_unused(container, mount, path, source, safe)
    if unverified:
        consumer, kind, destination = unverified
        raise Hold(f'Live bind separation unverified: container {consumer}, {kind} at {destination}; '
                   'retain source/runtime until its mount is qualified or released by its owner')


def check_host(checkout, safe):
    result = subprocess.run(['lsof', '-nP', '-Fpuaftn', '+D', str(checkout)], cwd=safe,
                            capture_output=True, text=True, timeout=60)
    require(result.returncode in (0, 1) and not result.stderr.strip(), 'Source consumer visibility unavailable')
    # All actual container mounts/processes were checked above. Cached read-only
    # Docker VM handles are not an active task; unknown readers/writers still hold.
    if result.stdout.strip():
        readonly_docker_handles(result.stdout, safe)


def check_filesystem(checkout, safe):
    device = checkout.parent.stat().st_dev
    if sys.platform.startswith('linux'):
        for line in Path('/proc/self/mountinfo').read_bytes().splitlines():
            encoded = line.split()[4]
            mount = Path(os.fsdecode(re.sub(rb'\\([0-7]{3})', lambda m: bytes([int(m[1], 8)]), encoded)))
            require(mount != checkout and checkout not in mount.parents, 'Nested mount retained')

    def walk_error(error):
        raise error

    acl_batch = []

    def check_acls():
        require(len(text(['ls', '-lde', '--', *acl_batch], safe).splitlines()) == len(acl_batch),
                'Source ACL protection or ambiguous filesystem inventory; no automatic stripping')
        acl_batch.clear()

    for directory, dirs, files in os.walk(checkout, followlinks=False, onerror=walk_error):
        if Path(directory) != checkout:
            require(lookup(Path(directory) / '.git') is None, 'Nested Git checkout retained')
        for path in [Path(directory), *(Path(directory) / name for name in [*dirs, *files])]:
            info = path.lstat()
            require(info.st_dev == device, 'Nested filesystem retained')
            require(info.st_uid == os.getuid() and not getattr(info, 'st_flags', 0), 'Source filesystem protection/foreign owner')
            require(not stat.S_ISSOCK(info.st_mode), 'Source socket remains')
            if sys.platform == 'darwin':
                acl_batch.append(str(path))
                if len(acl_batch) == 128:
                    check_acls()
    if acl_batch:
        check_acls()


def check(checkout, safe):
    check_filesystem(checkout, safe)
    check_mounts((checkout,), safe)
    check_host(checkout, safe)
