"""Publish an explicit allowlist to the existing ESEKOLAH staging instance."""
import argparse
import contextlib
import json
import os
import re
import secrets
import subprocess
import sys
import tempfile
from pathlib import Path
from urllib.request import Request, urlopen

HOST = 'tiga.arvacloud.com'
USER = 'dejcp3rd'
REMOTE_ROOT = 'web3-staging-app'
# Pinned server identity; a changed key must be confirmed with the hosting provider.
HOST_KEY = 'tiga.arvacloud.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIAomnADTehqaEIiWiHoJxbDmfBxPVgxkrDSiBLI094cQ'
SITE = 'https://projek1.cp3rdmkemenag.my.id'
VIEWS = (
    'resources/views/layouts/main.blade.php',
    'resources/views/pages/layanan/show.blade.php',
    'resources/views/pages/profil/informasi-umum.blade.php',
    'resources/views/welcome.blade.php',
)
MANIFEST = 'public/build/manifest.json'
ASSET = re.compile(r'assets/[A-Za-z0-9_-]+\.[A-Za-z0-9]+')


def package(root):
    def read(path):
        candidate = root / path
        if not candidate.resolve().is_relative_to(root.resolve()) or not candidate.is_file():
            raise ValueError(f'Invalid deploy file: {path}')
        return candidate.read_bytes()

    manifest = read(MANIFEST)
    assets = set()
    for entry in json.loads(manifest).values():
        for asset in [entry['file'], *entry.get('css', []), *entry.get('assets', [])]:
            if not ASSET.fullmatch(asset):
                raise ValueError('Invalid Vite asset path')
            assets.add('public/build/' + asset)
    if not assets:
        raise ValueError('Vite build is empty')
    return {**{p: read(p) for p in (*VIEWS, *sorted(assets))}, MANIFEST: manifest}


def public_bytes(path):
    request = Request(f'{SITE}{path}?deploy_check={secrets.token_hex(8)}', headers={'Cache-Control': 'no-cache'})
    with urlopen(request, timeout=15) as response:
        if response.geturl() != request.full_url or response.status != 200:
            raise RuntimeError(f'Unexpected response from staging: {path}')
        return response.read()


def smoke(files):
    home = public_bytes('/')
    if b'Selamat Datang di Website' not in home or b'Jelajahi Sekolah' not in home:
        raise RuntimeError('Staging did not render the expected homepage')
    for path, content in files.items():
        if path.startswith('public/') and public_bytes(path.removeprefix('public')) != content:
            raise RuntimeError(f'Staging content differs: {path}')
    for path in ('/berita', '/layanan', '/profil/informasi-umum', '/panel-login'):
        public_bytes(path)


def publish(target, files, preflight=False):
    previous = {p: target.fetch(p) for p in (*VIEWS, MANIFEST)}
    if public_bytes('/build/manifest.json') != previous[MANIFEST]:
        raise RuntimeError('Remote manifest does not match the public staging manifest')
    if preflight:
        print('Read-only preflight passed. No files written.')
        return

    # Keep old hashed assets available for cached pages and rollback.
    for path in files.keys() - previous.keys():
        target.put(path, files[path])
    changed = []
    try:
        for path in (*VIEWS, MANIFEST):
            if previous[path] != files[path]:
                changed.append(path)
                target.put(path, files[path])
        smoke(files)
    except Exception:
        failed = []
        for path in reversed(changed):
            try:
                target.put(path, previous[path])
            except Exception:
                failed.append(path)
        if failed:
            raise RuntimeError('Rollback incomplete; inspect staging: ' + ', '.join(failed)) from None
        raise


class Sftp:
    def __init__(self, key_file, known_hosts):
        self.command = [
            'sftp', '-q', '-b', '-', '-i', str(key_file),
            '-o', 'IdentitiesOnly=yes', '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=25',
            '-o', 'StrictHostKeyChecking=yes', '-o', f'UserKnownHostsFile={known_hosts.as_posix()}',
            f'{USER}@{HOST}',
        ]

    def run(self, *commands):
        try:
            result = subprocess.run(self.command, input='\n'.join(commands) + '\n',
                                    capture_output=True, text=True, timeout=120)
        except subprocess.TimeoutExpired:
            raise RuntimeError('SFTP: timed out') from None
        if result.returncode:
            raise RuntimeError('SFTP: ' + diagnose(result.stderr))


def diagnose(stderr):
    # Report a category only; server replies are not copied into the log.
    for needle, reason in (
        ('Host key verification failed', 'server host key does not match'),
        ('Permission denied (', 'login rejected'),
        ('invalid format', 'private key is not readable'),
        ('error in libcrypto', 'private key is not readable'),
        ('Could not resolve', 'connection failed'),
        ('Connection refused', 'connection failed'),
        ('timed out', 'connection failed'),
    ):
        if needle in stderr:
            return reason
    return 'transfer failed'


class Target:
    def __init__(self, client, workdir):
        self.client, self.workdir = client, workdir

    def route(self, path):
        if path in VIEWS or path == MANIFEST or (
                path.startswith('public/build/') and ASSET.fullmatch(path.removeprefix('public/build/'))):
            return f'{REMOTE_ROOT}/{path}'
        raise ValueError('Deploy path outside allowlist')

    def fetch(self, path):
        remote = self.route(path)
        local = self.workdir / secrets.token_hex(8)
        self.client.run(f'get "{remote}" "{local.as_posix()}"')
        return local.read_bytes()

    def put(self, path, data):
        remote = self.route(path)
        temp = remote + '.deploy-' + secrets.token_hex(8) + '.tmp'
        local = self.workdir / secrets.token_hex(8)
        local.write_bytes(data)
        try:
            # chmod first so the web server can read the file once it is renamed into place.
            self.client.run(f'put "{local.as_posix()}" "{temp}"', f'chmod 644 "{temp}"',
                            f'rename "{temp}" "{remote}"')
        except Exception:
            with contextlib.suppress(Exception):
                self.client.run(f'-rm "{temp}"')
            raise


@contextlib.contextmanager
def connect():
    key = os.environ.get('STAGING_SSH_KEY', '').replace('\r', '').strip()
    if not key:
        raise RuntimeError('Missing secret STAGING_SSH_KEY')
    with tempfile.TemporaryDirectory() as tmp:
        workdir = Path(tmp)
        key_file, known_hosts = workdir / 'key', workdir / 'known_hosts'
        with open(os.open(key_file, os.O_WRONLY | os.O_CREAT, 0o600), 'wb') as handle:
            handle.write((key + '\n').encode())
        known_hosts.write_bytes((HOST_KEY + '\n').encode())
        client = Sftp(key_file, known_hosts)
        client.run('pwd')
        yield Target(client, workdir)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--mode', choices=('validate', 'preflight', 'deploy'), required=True)
    mode = parser.parse_args().mode
    files = package(Path.cwd())
    if mode == 'validate':
        print('Validated deploy allowlist:', ', '.join(files))
        return
    if os.environ.get('GITHUB_REF') != 'refs/heads/staging':
        raise RuntimeError('Only refs/heads/staging may access SFTP')
    with connect() as target:
        publish(target, files, preflight=mode == 'preflight')
    if mode == 'deploy':
        print('Staging frontend published and verified.')


if __name__ == '__main__':
    try:
        main()
    except Exception as exc:
        # Do not expose server replies or tracebacks from authenticated transfers.
        print(str(exc) if type(exc) is RuntimeError else f'Deploy failed: {type(exc).__name__}', file=sys.stderr)
        sys.exit(1)
