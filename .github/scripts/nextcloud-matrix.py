#!/usr/bin/env python3
"""Builds the test matrix of .github/workflows/nextcloud.yml from appinfo/info.xml.

Only the newest Nextcloud (<nextcloud max-version>) is tested, on the
stable<N> branch of nextcloud/server, or on master while that branch does not
exist yet. PHP: the lowest version that both the app (<php min-version
max-version>) and that Nextcloud release (lib/versioncheck.php of the branch)
support, currently 8.5.

Prints GitHub Actions outputs (key=json) to stdout:
  sqlite    that Nextcloud version
  databases that Nextcloud version x {mysql, pgsql}
  docker    that Nextcloud version as official image tag
With --nightly the sqlite matrix also gets nextcloud/server master
(marked experimental: allowed to fail).
"""

import json
import re
import subprocess
import sys
import tempfile
import xml.etree.ElementTree as ET

INFO_XML = 'nextcloud/appinfo/info.xml'
SERVER = 'https://github.com/nextcloud/server'

def php_id(version: str) -> int:
    major, minor = (int(p) for p in version.split('.')[:2])
    return major * 10000 + minor * 100


def php_version(version_id: int) -> str:
    return f'{version_id // 10000}.{version_id // 100 % 100}'


def server_branches() -> set[str]:
    out = subprocess.run(['git', 'ls-remote', '--heads', SERVER, 'stable*'],
                         check=True, capture_output=True, text=True).stdout
    return {line.split('refs/heads/')[1] for line in out.splitlines() if 'refs/heads/' in line}


def server_file(ref: str, path: str) -> str:
    """One file of nextcloud/server, fetched with git: raw.githubusercontent.com
    answers runners with HTTP 503 now and then."""
    with tempfile.TemporaryDirectory() as repo:
        def git(*args: str) -> str:
            return subprocess.run(['git', '-C', repo, *args], check=True,
                                  stdout=subprocess.PIPE, text=True, timeout=120).stdout
        git('init', '--quiet')
        git('remote', 'add', 'origin', SERVER)
        # Without blobs: only the one file below is downloaded.
        git('fetch', '--quiet', '--depth=1', '--filter=blob:none', 'origin', ref)
        return git('show', f'FETCH_HEAD:{path}')


def server_php_range(ref: str) -> tuple[int, int]:
    """[min, max] PHP version ids that lib/versioncheck.php of ref accepts."""
    source = server_file(ref, 'lib/versioncheck.php')
    low = re.search(r'PHP_VERSION_ID\s*<\s*(\d+)', source)
    high = re.search(r'PHP_VERSION_ID\s*>=\s*(\d+)', source)
    if not low or not high:
        sys.exit(f'cannot read the PHP range of nextcloud/server {ref}')
    upper = int(high.group(1))
    # ">= 80600" means 8.5 is the newest supported minor.
    return int(low.group(1)), upper - 100


def test_php(app: tuple[int, int], ref: str) -> str:
    server = server_php_range(ref)
    low, high = max(app[0], server[0]), min(app[1], server[1])
    if low > high:
        sys.exit(f'app PHP {php_version(app[0])}-{php_version(app[1])} and nextcloud/server {ref} '
                 f'PHP {php_version(server[0])}-{php_version(server[1])} have no version in common')
    return php_version(low)


def main() -> None:
    nightly = '--nightly' in sys.argv
    deps = ET.parse(INFO_XML).getroot().find('dependencies')
    newest = deps.find('nextcloud').get('max-version')
    php = deps.find('php')
    app_php = (php_id(php.get('min-version')), php_id(php.get('max-version')))

    ref = f'stable{newest}' if f'stable{newest}' in server_branches() else 'master'
    version = {'nextcloud': newest, 'server-ref': ref, 'php': test_php(app_php, ref)}

    sqlite = [{**version, 'experimental': False}]
    if nightly:
        sqlite.append({'nextcloud': 'master', 'server-ref': 'master',
                       'php': test_php(app_php, 'master'), 'experimental': True})
    databases = [{**version, 'database': db} for db in ('mysql', 'pgsql')]
    docker = [{'nextcloud': newest}]

    for key, value in (('sqlite', sqlite), ('databases', databases), ('docker', docker)):
        print(f'{key}={json.dumps({"include": value}, separators=(",", ":"))}')


if __name__ == '__main__':
    main()
