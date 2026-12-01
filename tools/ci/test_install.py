"""Exercise the CI installer against controlled real subprocess failures."""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

SCRIPT = Path(__file__).with_name('install-dependencies.sh')


class InstallTests(unittest.TestCase):
    def run_installer(self, mode, responses):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            (root / 'responses.json').write_text(json.dumps(responses))
            (root / 'composer').write_text('''#!/usr/bin/env python3
import json, os, sys
from pathlib import Path
root = Path(os.environ['INSTALL_TEST_ROOT'])
calls = root / 'calls.json'
rows = json.loads(calls.read_text()) if calls.exists() else []
rows.append(sys.argv[1:]); calls.write_text(json.dumps(rows))
responses = json.loads((root / 'responses.json').read_text())
status, message = responses[min(len(rows)-1, len(responses)-1)]
print(message)
sys.exit(status)
''')
            (root / 'sleep').write_text('#!/bin/sh\nprintf "%s\\n" "$1" >> "$INSTALL_TEST_ROOT/sleeps"\n')
            for name in ['composer', 'sleep']:
                (root / name).chmod(0o755)
            process = subprocess.run(['bash', str(SCRIPT), mode], text=True, capture_output=True,
                                     env={**os.environ, 'PATH': str(root) + os.pathsep + os.environ['PATH'],
                                          'INSTALL_TEST_ROOT': str(root)})
            calls = json.loads((root / 'calls.json').read_text()) if (root / 'calls.json').exists() else []
            sleeps = (root / 'sleeps').read_text().splitlines() if (root / 'sleeps').exists() else []
            return process, calls, sleeps

    def test_rate_limit_retries_same_install_without_resolving_again(self):
        result, calls, sleeps = self.run_installer('install', [
            [100, 'file could not be downloaded (HTTP/2 429 )'], [0, 'installed']])
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual(2, len(calls))
        self.assertEqual(calls[0], calls[1])
        self.assertEqual('install', calls[0][0])
        self.assertIn('--no-plugins', calls[0])
        self.assertIn('--no-scripts', calls[0])
        self.assertEqual(['15'], sleeps)

    def test_expired_phar_url_retries_reinstall_with_signature_plugin_enabled(self):
        result, calls, sleeps = self.run_installer('phpdoc', [
            [1, 'fopen failed: HTTP/1.1 618 jwt:expired'], [0, 'PHAR signature successfully verified']])
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual(['reinstall', 'phpdocumentor/shim'], calls[0][:2])
        self.assertNotIn('--no-plugins', calls[0])
        self.assertIn('--no-scripts', calls[0])
        self.assertEqual(calls[0], calls[1])
        self.assertEqual(['15'], sleeps)

    def test_wrapped_composer_expired_redirect_is_retried(self):
        result, calls, sleeps = self.run_installer('phpdoc', [
            [1, 'HTTP request failed! HT  \n  TP/1.1 618 jwt:expired'],
            [0, 'PHAR signature successfully verified']])
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual(2, len(calls))
        self.assertEqual(['15'], sleeps)

    def test_phpdoc_requires_confirmed_signature_verification(self):
        result, calls, sleeps = self.run_installer('phpdoc', [[0, 'No GnuPG found to verify signature!']])
        self.assertEqual(1, result.returncode)
        self.assertEqual(1, len(calls))
        self.assertEqual([], sleeps)

    def test_exhausted_network_failure_preserves_exit_code(self):
        result, calls, sleeps = self.run_installer('install', [[100, 'HTTP/2 429']])
        self.assertEqual(100, result.returncode)
        self.assertEqual(3, len(calls))
        self.assertEqual(['15', '30'], sleeps)

    def test_security_and_dependency_failures_do_not_retry(self):
        for message in ['Signature verification failed', 'Your requirements could not be resolved',
                        'Security advisories block installation', 'HTTP/2 403 Forbidden',
                        'HTTP/2 429 recovered earlier\nSignature verification failed',
                        'curl error 28 recovered earlier\nUnable to verify "phpdoc" with "phpdoc.asc"!']:
            with self.subTest(message=message):
                result, calls, sleeps = self.run_installer('install', [[1, message]])
                self.assertEqual(1, result.returncode)
                self.assertEqual(1, len(calls))
                self.assertEqual([], sleeps)

    def test_matrix_provisions_signed_phpdoc_before_phpunit(self):
        workflow = (Path(__file__).resolve().parents[2] / '.github/workflows/ci.yml').read_text()
        matrix = workflow.split('    compatibility:\n', 1)[1].split('    documentation:\n', 1)[0]
        self.assertIn('run: bash tools/ci/install-dependencies.sh phpdoc', matrix,
                      'PHPDoc JSON integration tests require the verified PHAR in every matrix cell.')
        self.assertLess(matrix.index('run: bash tools/ci/install-dependencies.sh install'),
                        matrix.index('run: bash tools/ci/install-dependencies.sh phpdoc'))
        self.assertLess(matrix.index('run: bash tools/ci/install-dependencies.sh phpdoc'),
                        matrix.index('run: composer test'))

    def test_success_and_unsupported_mode(self):
        result, calls, sleeps = self.run_installer('install', [[0, 'installed']])
        self.assertEqual(0, result.returncode)
        self.assertEqual(1, len(calls))
        self.assertEqual([], sleeps)
        result, calls, sleeps = self.run_installer('update', [[0, 'must not run']])
        self.assertNotEqual(0, result.returncode)
        self.assertEqual([], calls)


if __name__ == '__main__':
    unittest.main()
