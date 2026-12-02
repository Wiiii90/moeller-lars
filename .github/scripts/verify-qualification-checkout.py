#!/usr/bin/env python3
"""Temporary CI-only verification of the pinned source and generated assets."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys

ROOT = Path.cwd().resolve()
PREFIXES = ('public/js/filament', 'public/css/filament', 'public/fonts/filament')
STATE = Path(os.environ['RUNNER_TEMP']) / 'moeller-prepared-assets.json'


def require(condition, message):
    if not condition:
        raise SystemExit(message)


def git(*args):
    return subprocess.check_output(['git', *args], cwd=ROOT)


def names(*args):
    return [os.fsdecode(p) for p in git(args[0], '-z', *args[1:]).split(b'\0') if p]


def digest(path):
    file = ROOT / path
    require(file.is_file() and file.resolve() == file, f'Missing or non-regular output: {path}')
    with file.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def verify_source(allowed):
    require(git('rev-parse', '--show-toplevel').decode().strip() == str(ROOT), 'Wrong checkout root.')
    require(git('rev-parse', 'HEAD').decode().strip() == os.environ['CANDIDATE'], 'Candidate HEAD changed.')
    require(git('branch', '--show-current').decode().strip() == 'testing', 'Wrong branch.')
    require(os.environ['GITHUB_SHA'] == os.environ['CANDIDATE'], 'Dispatch SHA differs from candidate.')
    for name in ('.env', '.env.testing'):
        require(not os.path.lexists(ROOT / name), f'Unexpected root environment file: {name}')
    require(not names('diff', '--cached', '--name-only', 'HEAD'), 'Unexpected staged changes.')
    changed = names('diff', '--name-only', '--no-renames', 'HEAD')
    unexpected = sorted(set(changed) - allowed)
    untracked = names('ls-files', '--others', '--exclude-standard')
    require(not unexpected and not untracked,
            'Unexpected source changes: ' + json.dumps({'tracked': unexpected, 'untracked': untracked}))
    if changed:
        print('Explicit generated-only tracked delta: ' + json.dumps(sorted(changed)))


def published_assets():
    assets = sorted(names('ls-files', '--', *PREFIXES))
    require(assets, 'No tracked Filament assets found.')
    result = {}
    for package in sorted({Path(name).parts[3] for name in assets}):
        targets = [name for name in assets if Path(name).parts[3] == package]
        vendor = ROOT / 'vendor' / 'filament' / package
        require(vendor.is_dir() and vendor.resolve() == vendor, f'Missing locked Filament package: {package}')
        sizes = {(ROOT / name).stat().st_size for name in targets}
        known = {}
        for file in vendor.rglob('*'):
            if file.is_file() and not file.is_symlink() and file.stat().st_size in sizes:
                relative = file.relative_to(ROOT).as_posix()
                known.setdefault(digest(relative), relative)
        for name in targets:
            value = digest(name)
            require(value in known, f'Published asset is not an exact copy of the prepared locked vendor package: {name}')
            result[name] = {'sha256': value, 'vendor': known[value],
                            'candidate_blob': git('rev-parse', 'HEAD:' + name).decode().strip()}
    return result


def frontend_assets():
    build = ROOT / 'public/build'
    manifest_path = 'public/build/manifest.json'
    manifest = json.loads((ROOT / manifest_path).read_text())
    require(isinstance(manifest, dict) and manifest, 'Missing or empty Vite manifest.')
    outputs = [manifest_path, 'resources/views/filament/generated/analytics-world-map.blade.php']
    for entry in manifest.values():
        for path in [entry['file'], *entry.get('css', []), *entry.get('assets', [])]:
            require(isinstance(path, str) and not Path(path).is_absolute() and '..' not in Path(path).parts,
                    'Invalid generated Vite asset path.')
            outputs.append('public/build/' + path)
    actual = {file.relative_to(ROOT).as_posix() for file in build.rglob('*') if file.is_file()}
    require(set(outputs) - {outputs[1]} == actual, 'Vite output and manifest differ.')
    return {name: digest(name) for name in sorted(set(outputs))}


def main():
    mode = sys.argv[1]
    if mode == 'source':
        verify_source(set())
        return
    if mode == 'published':
        allowed = set(names('ls-files', '--', *PREFIXES))
        verify_source(allowed)
        state = {'candidate': os.environ['CANDIDATE'], 'filament': published_assets(),
                 'locks': {name: digest(name) for name in ('composer.lock', 'package-lock.json')}}
    else:
        state = json.loads(STATE.read_text())
        require(state['candidate'] == os.environ['CANDIDATE'], 'Prepared asset candidate changed.')
        verify_source(set(state['filament']))
        for name, value in state['filament'].items():
            require(digest(name) == value['sha256'] == digest(value['vendor']),
                    f'Published or vendor asset changed after provisioning: {name}')
        for name, value in state['locks'].items():
            require(digest(name) == value, f'Lockfile changed after provisioning: {name}')
        if mode == 'prepare':
            state['frontend'] = frontend_assets()
        elif mode == 'check':
            require(frontend_assets() == state['frontend'], 'Generated frontend outputs changed after provisioning.')
        else:
            raise SystemExit('Unknown verification mode.')
    if mode != 'check':
        STATE.write_text(json.dumps(state, indent=2, sort_keys=True) + '\n')
    print(f'Verified {mode}: {len(state["filament"])} published Filament assets; candidate source unchanged.')


if __name__ == '__main__':
    main()
