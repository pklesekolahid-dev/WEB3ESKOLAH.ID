"""Build the release assets that install.php and the admin updater download.

Run after `composer install --no-dev` and `npm run build`:

    python3 scripts/build_release.py 1.2.0 dist/

Writes:
    esekolah-web3-<version>.zip         application package (code, vendor, built assets)
    esekolah-web3-<version>.zip.sha256  its checksum
    esekolah-installer-<version>.zip    the "mini hosting" package: install.php + petunjuk
"""
import hashlib
import re
import sys
import time
import zipfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from deploy_production import release_files, tracked_files  # noqa: E402

VERSION = re.compile(r'\d+\.\d+\.\d+(-[0-9A-Za-z.\-]+)?')
EXECUTABLE = ('artisan',)

INSTALL_GUIDE = """CARA INSTAL WEBSITE SEKOLAH
===========================

1. Di cPanel, buka MySQL(R) Databases:
   - buat database baru,
   - buat user baru (simpan passwordnya),
   - tambahkan user ke database dengan ALL PRIVILEGES.
2. Buka File Manager, masuk ke folder website (biasanya public_html),
   upload file zip ini lalu Extract. Akan muncul file install.php.
3. Buka https://domainanda/install.php di browser.
4. Isi nama database, username, password database, dan akun admin, lalu klik Instal.
5. Setelah selesai, masuk ke admin lewat https://domainanda/panel-login

Pembaruan berikutnya cukup dari menu Pembaruan di dashboard admin.
Versi: {version}
"""


BUILD_TIME = time.localtime()[:6]


def add(archive, name, data, executable=False):
    # Real build time, not a fixed date: PHP's opcache compares file times to notice new code.
    info = zipfile.ZipInfo(name, date_time=BUILD_TIME)
    info.compress_type = zipfile.ZIP_DEFLATED
    info.external_attr = (0o100755 if executable else 0o100644) << 16
    archive.writestr(info, data)


def build(root, version, out):
    if not VERSION.fullmatch(version):
        raise SystemExit(f'Invalid version: {version}')
    out.mkdir(parents=True, exist_ok=True)

    package = out / f'esekolah-web3-{version}.zip'
    files = release_files(root, tracked_files(root))
    with zipfile.ZipFile(package, 'w') as archive:
        for path in files:
            data = (version + '\n').encode() if path == 'VERSION' else (root / path).read_bytes()
            add(archive, path, data, executable=path in EXECUTABLE or path.startswith('vendor/bin/'))
        if 'VERSION' not in files:
            add(archive, 'VERSION', (version + '\n').encode())

    digest = hashlib.sha256(package.read_bytes()).hexdigest()
    (out / f'{package.name}.sha256').write_text(f'{digest}  {package.name}\n')

    installer = out / f'esekolah-installer-{version}.zip'
    with zipfile.ZipFile(installer, 'w') as archive:
        add(archive, 'install.php', (root / 'installer/install.php').read_bytes())
        add(archive, 'CARA-INSTAL.txt', INSTALL_GUIDE.format(version=version).encode())

    print(f'{package.name}: {len(files)} files, {package.stat().st_size // 1024} KiB')
    print(f'{installer.name}: {installer.stat().st_size // 1024} KiB')
    return package, installer


if __name__ == '__main__':
    if len(sys.argv) != 3:
        raise SystemExit(__doc__)
    build(Path.cwd(), sys.argv[1].lstrip('vV'), Path(sys.argv[2]))
