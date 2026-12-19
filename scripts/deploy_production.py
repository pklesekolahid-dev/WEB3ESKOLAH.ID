"""Package the built app and hand it to the cron installer on the cPanel account.

GitHub Actions runs this after `composer install --no-dev` and `npm run build`.
It uploads one tarball over SFTP; deploy/server/deploy.sh (run by cron) unpacks
it, links shared storage, .env and upload folders, and switches `current`.
"""
import argparse
import contextlib
import os
import re
import secrets
import subprocess
import sys
import tarfile
import tempfile
import time
from pathlib import Path
from urllib.request import Request, urlopen

# Server details come from repository secrets so the public repo does not name the host:
# DEPLOY_HOST, DEPLOY_USER, DEPLOY_HOST_KEY (a known_hosts line) and DEPLOY_SITE (https URL).
SERVER_SETTINGS = ('DEPLOY_HOST', 'DEPLOY_USER', 'DEPLOY_HOST_KEY', 'DEPLOY_SITE')
REMOTE_BASE = 'web3-deploy'
SERVER_SCRIPT = 'deploy/server/deploy.sh'
BUILT_DIRS = ('vendor', 'public/build')
EXCLUDED_PREFIXES = ('.github/', 'deploy/', 'docs/', 'installer/', 'node_modules/', 'scripts/', 'storage/', 'tests/')
EXCLUDED_NAMES = re.compile(r'(^|/)(\.env(\..*)?|.*\.(sql|sqlite|log))$')
SHA = re.compile(r'[0-9a-f]{40}')
WAIT_SECONDS = 420


def release_files(root, tracked):
    """Tracked files plus build output, minus what must stay on the server."""
    files = set()
    for path in tracked:
        if path.startswith(EXCLUDED_PREFIXES) or EXCLUDED_NAMES.search(path):
            continue
        if (root / path).is_file():
            files.add(path)
    for directory in BUILT_DIRS:
        base = root / directory
        if not base.is_dir():
            raise RuntimeError(f'Missing build output: {directory}')
        for item in base.rglob('*'):
            if item.is_file() and not item.is_symlink():
                files.add(item.relative_to(root).as_posix())
    if 'artisan' not in files or 'public/index.php' not in files:
        raise RuntimeError('Package is missing the Laravel entry points')
    return sorted(files)


def build_package(root, files, destination):
    with tarfile.open(destination, 'w:gz') as archive:
        for path in files:
            info = archive.gettarinfo(root / path, arcname=path)
            info.uid = info.gid = 0
            info.uname = info.gname = ''
            info.mode = 0o755 if path == 'artisan' or path.startswith('vendor/bin/') else 0o644
            with open(root / path, 'rb') as handle:
                archive.addfile(info, handle)


def tracked_files(root):
    output = subprocess.run(['git', 'ls-files', '-z'], cwd=root, check=True, capture_output=True).stdout
    return [p for p in output.decode().split('\0') if p]


def server_settings(environ=os.environ):
    values = {name: environ.get(name, '').strip() for name in SERVER_SETTINGS}
    missing = [name for name, value in values.items() if not value]
    if missing:
        raise RuntimeError('Missing secret ' + ', '.join(missing))
    if not values['DEPLOY_SITE'].startswith('https://'):
        raise RuntimeError('DEPLOY_SITE must be an https URL')
    values['DEPLOY_SITE'] = values['DEPLOY_SITE'].rstrip('/')
    return values


class Sftp:
    def __init__(self, key_file, known_hosts, user, host):
        self.command = [
            'sftp', '-q', '-b', '-', '-i', str(key_file),
            '-o', 'IdentitiesOnly=yes', '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=25',
            '-o', 'StrictHostKeyChecking=yes', '-o', f'UserKnownHostsFile={known_hosts.as_posix()}',
            f'{user}@{host}',
        ]

    def run(self, *commands, timeout=300, attempts=3):
        # The shared host sometimes drops a connection; every batch here is safe to repeat.
        for attempt in range(1, attempts + 1):
            try:
                result = subprocess.run(self.command, input='\n'.join(commands) + '\n',
                                        capture_output=True, text=True, timeout=timeout)
            except subprocess.TimeoutExpired:
                raise RuntimeError('SFTP: timed out') from None
            dropped = 'Connection closed' in result.stderr or 'Connection reset' in result.stderr
            if not (result.returncode and dropped and attempt < attempts):
                break
            time.sleep(10 * attempt)
        if result.returncode:
            # GitHub masks the host and user secrets in logs, so sftp's own error lines are safe to show.
            detail = [line for line in result.stderr.splitlines() if line.strip()][-3:]
            raise RuntimeError('SFTP: ' + diagnose(result.stderr) + ''.join('\n  ' + line for line in detail))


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


class Server:
    def __init__(self, client, workdir):
        self.client, self.workdir = client, workdir

    def upload(self, local, remote, mode):
        temp = f'{remote}.part-{secrets.token_hex(6)}'
        try:
            self.client.run(f'put "{Path(local).as_posix()}" "{temp}"', f'chmod {mode} "{temp}"',
                            f'rename "{temp}" "{remote}"')
        except Exception:
            with contextlib.suppress(Exception):
                self.client.run(f'-rm "{temp}"')
            raise

    def clear_status(self, sha):
        """Forget the result of an earlier run of the same commit."""
        self.client.run(f'-rm "{REMOTE_BASE}/status/{sha}"', f'-rm "{REMOTE_BASE}/status/{sha}.log"')

    def read(self, remote):
        """Return the remote file's text, or None when it does not exist yet."""
        local = self.workdir / secrets.token_hex(8)
        try:
            self.client.run(f'get "{remote}" "{local.as_posix()}"', timeout=60)
        except RuntimeError as exc:
            if 'transfer failed' in str(exc):
                return None
            raise
        return local.read_text(errors='replace')


def wait_for_install(server, sha, poll=15, limit=WAIT_SECONDS):
    deadline = time.monotonic() + limit
    while time.monotonic() < deadline:
        status = server.read(f'{REMOTE_BASE}/status/{sha}')
        if status is not None:
            return status.strip(), server.read(f'{REMOTE_BASE}/status/{sha}.log') or ''
        time.sleep(poll)
    raise RuntimeError('Server did not pick up the release in time; check the cron job')


def smoke(site):
    request = Request(f'{site}/?deploy_check={secrets.token_hex(8)}', headers={'Cache-Control': 'no-cache'})
    with urlopen(request, timeout=20) as response:
        if response.status != 200:
            raise RuntimeError(f'Site answered HTTP {response.status}')
    for path in ('/berita', '/panel-login'):
        with urlopen(f'{site}{path}', timeout=20) as response:
            if response.status != 200:
                raise RuntimeError(f'{path} answered HTTP {response.status}')


@contextlib.contextmanager
def connect(settings):
    key = os.environ.get('DEPLOY_SSH_KEY', '').replace('\r', '').strip()
    if not key:
        raise RuntimeError('Missing secret DEPLOY_SSH_KEY')
    with tempfile.TemporaryDirectory() as tmp:
        workdir = Path(tmp)
        key_file, known_hosts = workdir / 'key', workdir / 'known_hosts'
        with open(os.open(key_file, os.O_WRONLY | os.O_CREAT, 0o600), 'wb') as handle:
            handle.write((key + '\n').encode())
        known_hosts.write_bytes((settings['DEPLOY_HOST_KEY'] + '\n').encode())
        client = Sftp(key_file, known_hosts, settings['DEPLOY_USER'], settings['DEPLOY_HOST'])
        client.run(f'-mkdir {REMOTE_BASE}', f'-mkdir {REMOTE_BASE}/incoming', f'-mkdir {REMOTE_BASE}/status')
        yield Server(client, workdir)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--mode', choices=('validate', 'deploy'), required=True)
    mode = parser.parse_args().mode
    root = Path.cwd()
    files = release_files(root, tracked_files(root))
    if mode == 'validate':
        print(f'Package ready: {len(files)} files')
        return

    sha = os.environ.get('GITHUB_SHA', '')
    if os.environ.get('GITHUB_REF') != 'refs/heads/main' or not SHA.fullmatch(sha):
        raise RuntimeError('Only refs/heads/main may deploy')
    settings = server_settings()
    with tempfile.TemporaryDirectory() as tmp, connect(settings) as server:
        package = Path(tmp) / f'{sha}.tar.gz'
        build_package(root, files, package)
        print(f'Uploading {len(files)} files ({package.stat().st_size // 1024} KiB)')
        server.clear_status(sha)
        server.upload(root / SERVER_SCRIPT, f'{REMOTE_BASE}/deploy.sh', '700')
        server.upload(package, f'{REMOTE_BASE}/incoming/{sha}.tar.gz', '600')
        status, log = wait_for_install(server, sha)
    if status != 'ok':
        # Workflow logs are public: show only the error lines, not the whole server log.
        errors = [line for line in log.splitlines() if 'SQLSTATE' in line or 'rror' in line or 'missing' in line]
        print('\n'.join(errors[-5:]) or 'No error line found in the server log.', file=sys.stderr)
        raise RuntimeError(f'Server install finished with status: {status}')
    smoke(settings['DEPLOY_SITE'])
    print(f'Deployed {sha}')


if __name__ == '__main__':
    try:
        main()
    except Exception as exc:
        print(str(exc) if type(exc) is RuntimeError else f'Deploy failed: {type(exc).__name__}', file=sys.stderr)
        sys.exit(1)
