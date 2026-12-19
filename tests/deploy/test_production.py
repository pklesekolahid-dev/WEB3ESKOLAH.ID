import importlib.util
import os
import tarfile
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

SCRIPT = Path(__file__).resolve().parents[2] / 'scripts/deploy_production.py'
spec = importlib.util.spec_from_file_location('deploy_production', SCRIPT)
assert spec is not None and spec.loader is not None
deploy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(deploy)


def make_tree(root, paths):
    for path in paths:
        target = root / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(path)


class ReleaseFilesTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.root = Path(self.tmp.name)
        self.tracked = [
            'artisan', 'public/index.php', 'app/Models/User.php', '.env.example',
            '.env', '.env.production', 'tests/Feature/ExampleTest.php', '.github/workflows/x.yml',
            'storage/app/.gitignore', 'docs/readme.md', 'deploy/server/deploy.sh',
            'database/dump.sql', 'database/seeders/DatabaseSeeder.php',
        ]
        make_tree(self.root, self.tracked + ['vendor/autoload.php', 'public/build/manifest.json'])

    def tearDown(self):
        self.tmp.cleanup()

    def test_keeps_code_and_build_output(self):
        files = deploy.release_files(self.root, self.tracked)
        for path in ('artisan', 'public/index.php', 'app/Models/User.php',
                     'database/seeders/DatabaseSeeder.php', 'vendor/autoload.php', 'public/build/manifest.json'):
            self.assertIn(path, files)

    def test_drops_secrets_dumps_and_server_owned_paths(self):
        files = deploy.release_files(self.root, self.tracked)
        for path in ('.env', '.env.example', '.env.production', 'tests/Feature/ExampleTest.php', '.github/workflows/x.yml',
                     'storage/app/.gitignore', 'docs/readme.md', 'deploy/server/deploy.sh', 'database/dump.sql'):
            self.assertNotIn(path, files)

    def test_requires_build_output(self):
        (self.root / 'vendor/autoload.php').unlink()
        (self.root / 'vendor').rmdir()
        with self.assertRaisesRegex(RuntimeError, 'Missing build output: vendor'):
            deploy.release_files(self.root, self.tracked)

    def test_package_has_no_owner_and_executable_artisan(self):
        files = deploy.release_files(self.root, self.tracked)
        package = self.root / 'out.tar.gz'
        deploy.build_package(self.root, files, package)
        with tarfile.open(package) as archive:
            members = {m.name: m for m in archive.getmembers()}
        self.assertEqual(sorted(members), files)
        self.assertEqual(members['artisan'].mode, 0o755)
        self.assertEqual(members['public/index.php'].mode, 0o644)
        self.assertTrue(all(m.uid == 0 and m.uname == '' for m in members.values()))


class FakeServer:
    def __init__(self, replies):
        self.replies = list(replies)

    def read(self, remote):
        return self.replies.pop(0) if self.replies else None


class WaitTest(unittest.TestCase):
    def test_returns_status_and_log(self):
        server = FakeServer(['ok\n', 'installed'])
        self.assertEqual(deploy.wait_for_install(server, 'a' * 40, poll=0), ('ok', 'installed'))

    def test_times_out_when_cron_never_runs(self):
        with self.assertRaisesRegex(RuntimeError, 'check the cron job'):
            deploy.wait_for_install(FakeServer([]), 'a' * 40, poll=0, limit=0.01)


class RecordingClient:
    def __init__(self):
        self.commands = []

    def run(self, *commands, timeout=300):
        self.commands.extend(commands)


class ClearStatusTest(unittest.TestCase):
    def test_removes_previous_result_of_same_commit(self):
        client = RecordingClient()
        deploy.Server(client, Path('.')).clear_status('b' * 40)
        self.assertEqual(client.commands, [
            f'-rm "web3-deploy/status/{"b" * 40}"',
            f'-rm "web3-deploy/status/{"b" * 40}.log"',
        ])


class GuardTest(unittest.TestCase):
    def test_missing_key_is_reported(self):
        with patch.dict(os.environ, {'DEPLOY_SSH_KEY': ''}):
            with self.assertRaisesRegex(RuntimeError, 'Missing secret DEPLOY_SSH_KEY'):
                with deploy.connect({}):
                    pass

    def test_server_settings_come_from_secrets(self):
        env = {'DEPLOY_HOST': 'host.example', 'DEPLOY_USER': 'u', 'DEPLOY_HOST_KEY': 'host.example ssh-ed25519 AAAA',
               'DEPLOY_SITE': 'https://site.example/'}
        self.assertEqual(deploy.server_settings(env)['DEPLOY_SITE'], 'https://site.example')
        with self.assertRaisesRegex(RuntimeError, 'Missing secret DEPLOY_HOST, DEPLOY_USER'):
            deploy.server_settings({**env, 'DEPLOY_HOST': '', 'DEPLOY_USER': ' '})
        with self.assertRaisesRegex(RuntimeError, 'https'):
            deploy.server_settings({**env, 'DEPLOY_SITE': 'http://site.example'})

    def test_diagnose_categories(self):
        self.assertEqual(deploy.diagnose('Permission denied (publickey).'), 'login rejected')
        self.assertEqual(deploy.diagnose('Host key verification failed.'), 'server host key does not match')
        self.assertEqual(deploy.diagnose('something else'), 'transfer failed')


if __name__ == '__main__':
    unittest.main()
