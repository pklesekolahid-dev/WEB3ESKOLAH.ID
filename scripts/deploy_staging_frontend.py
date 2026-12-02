"""Publish an explicit allowlist to the existing ESEKOLAH staging instance."""
import argparse
import io
import json
import os
import re
import secrets
import ssl
import sys
from ftplib import FTP, FTP_TLS, error_perm, error_temp, error_reply
from pathlib import Path
from urllib.request import Request, urlopen

HOST = 'tiga.arvacloud.com'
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
    if b'id="school-heading"' not in home or b'<summary>Menu</summary>' not in home:
        raise RuntimeError('Staging did not render the expected homepage')
    for path, content in files.items():
        if path.startswith('public/') and public_bytes(path.removeprefix('public')) != content:
            raise RuntimeError(f'Staging content differs: {path}')
    for path in ('/berita', '/layanan', '/profil/informasi-umum', '/panel-login'):
        public_bytes(path)


def publish(target, files, preflight=False):
    previous = {p: target.fetch(p) for p in (*VIEWS, MANIFEST)}
    if public_bytes('/build/manifest.json') != previous[MANIFEST]:
        raise RuntimeError('FTPS manifest does not match the public staging manifest')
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


class ReusingFTP(FTP_TLS):
    def ntransfercmd(self, cmd, rest=None):
        # Some FTPS servers require the data connection to reuse the TLS session.
        control = self.sock
        if not isinstance(control, ssl.SSLSocket) or not getattr(self, '_prot_p', False):
            raise RuntimeError('FTPS requires TLS on control and data connections')
        conn, size = FTP.ntransfercmd(self, cmd, rest)
        try:
            return self.context.wrap_socket(conn, server_hostname=self.host, session=control.session), size
        except Exception:
            conn.close()
            raise


class Target:
    def __init__(self, views, build):
        self.views, self.build = views, build

    def route(self, path):
        if path in VIEWS:
            return self.views, path.removeprefix('resources/views/')
        if path == MANIFEST or (path.startswith('public/build/') and ASSET.fullmatch(path.removeprefix('public/build/'))):
            return self.build, path.removeprefix('public/build/')
        raise ValueError('Deploy path outside allowlist')

    def fetch(self, path):
        ftp, name = self.route(path)
        with io.BytesIO() as content:
            ftp.retrbinary('RETR ' + name, content.write)
            return content.getvalue()

    def put(self, path, data):
        ftp, name = self.route(path)
        temp = name + '.deploy-' + secrets.token_hex(8) + '.tmp'
        try:
            ftp.storbinary('STOR ' + temp, io.BytesIO(data))
            ftp.rename(temp, name)
        except Exception:
            try:
                ftp.delete(temp)
            except Exception:
                pass
            raise


def connect(kind):
    username = os.environ.get(f'STAGING_FTPS_{kind}_USER')
    password = os.environ.get(f'STAGING_FTPS_{kind}_PASSWORD')
    if not username or not password:
        raise RuntimeError(f'Missing FTPS credentials for {kind.lower()}')
    ftp = ReusingFTP(context=ssl.create_default_context(), timeout=25)
    step = 'TCP connect'
    try:
        ftp.connect(HOST, 21)
        step = 'TLS handshake'
        ftp.auth()
        step = 'login'
        ftp.login(username, password)
        step = 'data protection'
        ftp.prot_p()
        return ftp
    except Exception as exc:
        ftp.close()
        detail = ''
        if isinstance(exc, (error_perm, error_temp, error_reply)):
            code = re.match(r'^[1-5][0-9]{2}\b', str(exc))
            if code:
                detail = f' (FTP {code[0]})'
        raise RuntimeError(f'FTPS {kind.lower()}: failed at {step}{detail}') from None


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--mode', choices=('validate', 'preflight', 'deploy'), required=True)
    mode = parser.parse_args().mode
    files = package(Path.cwd())
    if mode == 'validate':
        print('Validated deploy allowlist:', ', '.join(files))
        return
    if os.environ.get('GITHUB_REF') != 'refs/heads/staging':
        raise RuntimeError('Only refs/heads/staging may access FTPS')
    if os.environ.get('STAGING_FTPS_VIEWS_USER') == os.environ.get('STAGING_FTPS_BUILD_USER'):
        raise RuntimeError('Use separate scoped FTPS accounts for views and build')
    with connect('VIEWS') as views, connect('BUILD') as build:
        publish(Target(views, build), files, preflight=mode == 'preflight')
    if mode == 'deploy':
        print('Staging frontend published and verified.')


if __name__ == '__main__':
    try:
        main()
    except Exception as exc:
        # Do not expose server replies or tracebacks from authenticated transfers.
        print(str(exc) if type(exc) is RuntimeError else f'Deploy failed: {type(exc).__name__}', file=sys.stderr)
        sys.exit(1)
