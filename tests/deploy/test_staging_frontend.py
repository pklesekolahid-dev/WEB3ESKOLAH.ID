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


class ConnectionDiagnosticTest(unittest.TestCase):
    @patch.dict('os.environ', {'STAGING_FTPS_VIEWS_USER': 'dummy-user', 'STAGING_FTPS_VIEWS_PASSWORD': 'dummy-password'})
    @patch.object(deploy, 'ReusingFTP')
    def test_distinguishes_connection_tls_and_login_failures_without_leaking_replies(self, factory):
        from ftplib import error_perm

        for method, error, expected in (
            ('connect', TimeoutError('dummy-password'), 'TCP connect'),
            ('auth', OSError('dummy-password'), 'TLS handshake'),
            ('login', error_perm('530 dummy-password'), 'login (FTP 530)'),
            ('prot_p', error_perm('534 dummy-password'), 'data protection (FTP 534)'),
        ):
            with self.subTest(method=method):
                client = factory.return_value
                client.reset_mock(side_effect=True)
                getattr(client, method).side_effect = error
                with self.assertRaises(RuntimeError) as caught:
                    deploy.connect('VIEWS')
                self.assertIn(expected, str(caught.exception))
                self.assertNotIn('dummy-password', str(caught.exception))
                client.close.assert_called_once()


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
