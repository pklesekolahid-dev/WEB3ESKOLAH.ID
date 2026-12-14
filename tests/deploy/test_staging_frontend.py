import importlib.util
import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

SCRIPT = Path(__file__).resolve().parents[2] / 'scripts/deploy_staging_frontend.py'
spec = importlib.util.spec_from_file_location('deploy', SCRIPT)
assert spec is not None and spec.loader is not None
deploy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(deploy)


class Transfer:
    def __init__(self, files):
        self.files = files.copy()
        self.writes = []

    def fetch(self, path):
        return self.files[path]

    def put(self, path, data):
        self.writes.append(path)
        self.files[path] = data


class FakeSftp:
    def __init__(self, fail=False):
        self.batches, self.fail = [], fail

    def run(self, *commands):
        self.batches.append(commands)
        if self.fail and len(self.batches) == 1:
            raise RuntimeError('SFTP: transfer failed')


class SftpTransportTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.workdir = Path(tmp.name)

    def test_upload_goes_through_a_readable_temp_file_then_renames(self):
        client = FakeSftp()
        deploy.Target(client, self.workdir).put(deploy.MANIFEST, b'{}')
        put, chmod, rename = client.batches[0]
        self.assertTrue(put.startswith('put '))
        self.assertTrue(chmod.startswith('chmod 644 '))
        self.assertTrue(rename.endswith(f'"{deploy.REMOTE_ROOT}/{deploy.MANIFEST}"'))

    def test_failed_upload_removes_the_temp_file(self):
        client = FakeSftp(fail=True)
        with self.assertRaises(RuntimeError):
            deploy.Target(client, self.workdir).put(deploy.MANIFEST, b'{}')
        self.assertTrue(client.batches[-1][0].startswith('-rm '))

    def test_rejects_paths_outside_the_allowlist(self):
        target = deploy.Target(FakeSftp(), self.workdir)
        for path in ('.env', 'public/build/assets/../../.env', 'resources/views/pages/admin/x.blade.php'):
            with self.subTest(path=path), self.assertRaises(ValueError):
                target.route(path)

    def test_failures_are_categorised_without_copying_server_replies(self):
        self.assertEqual(deploy.diagnose('secret Permission denied (publickey).'), 'login rejected')
        self.assertEqual(deploy.diagnose('secret something else'), 'transfer failed')

    @patch.dict('os.environ', {'STAGING_SSH_KEY': ''})
    def test_missing_key_stops_before_connecting(self):
        with patch.object(deploy.subprocess, 'run') as run, self.assertRaisesRegex(RuntimeError, 'STAGING_SSH_KEY'):
            with deploy.connect():
                pass
        run.assert_not_called()


class StagingFrontendTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.asset = 'public/build/assets/app-test.css'
        self.previous = {p: b'previous' for p in (*deploy.VIEWS, deploy.MANIFEST)}
        self.expected = {p: b'new' for p in deploy.VIEWS}
        self.expected[self.asset] = b'.new {}'
        self.expected[deploy.MANIFEST] = json.dumps({'resources/css/app.css': {'file': 'assets/app-test.css'}}).encode()
        for p, content in self.expected.items():
            target = self.root / p
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(content)
        (self.root / '.env').write_text('not for deploy')

    def test_package_contains_only_explicit_views_and_build_files(self):
        self.assertEqual(deploy.package(self.root), self.expected)

    def test_rejects_manifest_path_outside_assets(self):
        (self.root / deploy.MANIFEST).write_text('{"css":{"file":"assets/../../.env"}}')
        with self.assertRaises(ValueError):
            deploy.package(self.root)

    def test_wrong_target_does_not_write(self):
        target = Transfer(self.previous)
        with patch.object(deploy, 'public_bytes', return_value=b'other site'):
            with self.assertRaisesRegex(RuntimeError, 'does not match'):
                deploy.publish(target, self.expected)
        self.assertEqual(target.writes, [])

    def test_publishes_assets_first_and_manifest_last(self):
        target = Transfer(self.previous)
        def public(path):
            return target.fetch('public' + path)
        with patch.object(deploy, 'public_bytes', side_effect=public), patch.object(deploy, 'smoke'):
            deploy.publish(target, self.expected)
        self.assertEqual(target.writes[0], self.asset)
        self.assertEqual(target.writes[-1], deploy.MANIFEST)
        self.assertEqual(target.files, self.expected)

    def test_restores_changed_views_and_manifest_if_smoke_check_fails(self):
        target = Transfer(self.previous)
        def public(path):
            return target.fetch('public' + path)
        with patch.object(deploy, 'public_bytes', side_effect=public), patch.object(deploy, 'smoke', side_effect=RuntimeError('smoke failed')):
            with self.assertRaisesRegex(RuntimeError, 'smoke failed'):
                deploy.publish(target, self.expected)
        self.assertEqual({p: target.fetch(p) for p in self.previous}, self.previous)
        self.assertIn(self.asset, target.files)

    def test_compares_blade_before_writing_and_preflight_stays_read_only(self):
        target = Transfer(self.previous)
        with patch.object(deploy, 'public_bytes', return_value=b'previous'):
            deploy.publish(target, self.expected, preflight=True)
        self.assertEqual(target.writes, [])
