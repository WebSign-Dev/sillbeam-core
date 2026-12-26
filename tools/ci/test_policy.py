"""Offline regression tests for the CI release boundary (standard library only)."""
import importlib.util
import itertools
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
import json
import re

spec = importlib.util.spec_from_file_location('policy', Path(__file__).with_name('policy.py'))
policy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(policy)
REPO = 'WebSign-Dev/sillbeam-core'


def pr(base='dev', head='feature/arbitrary-name', repo=REPO):
    return {'pull_request': {'base': {'ref': base}, 'head': {
        'ref': head, 'sha': 'a' * 40, 'repo': {'full_name': repo}}}}


class StageTests(unittest.TestCase):
    def test_retargeting_a_pr_rechecks_the_changed_target(self):
        workflow = (Path(__file__).resolve().parents[2] / '.github/workflows/ci.yml').read_text()
        trigger = re.search(r'(?m)^    pull_request:\n((?:[ \t]{8}.*\n)+)', workflow)
        self.assertIsNotNone(trigger)
        events = re.search(r'types:\s*\[([^\]]+)\]', trigger.group(1))
        self.assertIsNotNone(events, 'Explicit PR event types must include base-branch edits.')
        self.assertIn('edited', [value.strip() for value in events.group(1).split(',')])

    def test_feature_pr_uses_target_instead_of_merge_ref(self):
        self.assertEqual('preflight', policy.stage('pull_request', 'refs/pull/42/merge', pr(), REPO))
        self.assertEqual('main', policy.stage('pull_request', 'refs/pull/42/merge', pr('main', 'dev'), REPO))

    def test_dev_and_main_push_and_manual_dispatch(self):
        for event, branch in itertools.product(['push', 'workflow_dispatch'], ['dev', 'main']):
            self.assertEqual(branch, policy.stage(event, f'refs/heads/{branch}', {}, REPO))
        self.assertEqual('preflight', policy.stage('workflow_dispatch', 'refs/heads/anything', {}, REPO))

    def test_unrelated_events_and_tags_fail_closed(self):
        for event, ref, payload in [('push', 'refs/tags/v0.4.0', {}),
                                    ('workflow_dispatch', 'refs/tags/v0.4.0', {}),
                                    ('push', 'refs/heads/anything', {}),
                                    ('push', 'refs/heads/v0.4.x', {}),
                                    ('pull_request', 'refs/pull/1/merge', pr('v0.4.x')),
                                    ('pull_request', 'refs/pull/1/merge', pr('other'))]:
            with self.assertRaises(ValueError):
                policy.stage(event, ref, payload, REPO)

    def test_main_rejects_feature_and_foreign_dev(self):
        for payload in [pr('main'), pr('main', 'dev', 'attacker/fork')]:
            with self.assertRaises(ValueError):
                policy.stage('pull_request', 'refs/pull/1/merge', payload, REPO)

    def test_workflow_matrix_covers_maintained_symfony_versions(self):
        integration = set(itertools.product(('8.4', '8.5'), ('7.4.*', '8.1.*', '8.2.*')))
        preflight = {('8.4', '7.4.*')}
        scenarios = [
            ('pull_request', 'refs/pull/1/merge', pr(head='v0.4.x'), preflight, True),
            ('push', 'refs/heads/dev', {}, integration, True),
            ('pull_request', 'refs/pull/1/merge', pr('main', 'dev'), integration, True),
            ('push', 'refs/heads/main', {}, integration, True),
            ('workflow_dispatch', 'refs/heads/dev', {}, integration, True),
            ('workflow_dispatch', 'refs/heads/main', {}, integration, True),
            ('workflow_dispatch', 'refs/heads/v0.4.x', {}, preflight, False),
        ]
        for event, ref, payload, expected, windows_doctor in scenarios:
            with self.subTest(event=event, ref=ref, payload=payload), tempfile.TemporaryDirectory() as directory:
                event_path = Path(directory) / 'event.json'
                event_path.write_text(json.dumps(payload))
                output_path = Path(directory) / 'output'
                subprocess.run([sys.executable, policy.__file__, 'stage'], check=True, capture_output=True, env={
                    **os.environ, 'GITHUB_EVENT_NAME': event, 'GITHUB_REF': ref, 'GITHUB_REPOSITORY': REPO,
                    'GITHUB_EVENT_PATH': str(event_path), 'GITHUB_OUTPUT': str(output_path),
                })
                outputs = dict(line.split('=', 1) for line in output_path.read_text().splitlines())
                matrix = json.loads(outputs['matrix'])
                self.assertCountEqual(expected, itertools.product(matrix['php'], matrix['symfony']))
                self.assertIs(windows_doctor, json.loads(outputs['windows_doctor']))

    def test_windows_doctor_workflow_uses_stage_selection_and_existing_branch_triggers(self):
        workflow = (Path(__file__).resolve().parents[2] / '.github/workflows/ci.yml').read_text()
        for event in ('push', 'pull_request'):
            self.assertRegex(workflow, rf'(?m)^    {event}:\n        branches: \[dev, main\]$')
        self.assertIn("windows_doctor: ${{ steps.select.outputs.windows_doctor }}", workflow)
        job = re.search(r'(?m)^    windows_doctor:\n((?:^ {8}.*\n)+)', workflow)
        self.assertIsNotNone(job)
        self.assertIn("needs: stage", job.group(1))
        self.assertIn("if: needs.stage.outputs.windows_doctor == 'true'", job.group(1))
        self.assertIn("runs-on: windows-2025", job.group(1))
        self.assertIn("PHP_OS_FAMILY === 'Windows'", job.group(1))
        for option in ("--group doctor-paths", "--fail-on-empty-test-suite", "--fail-on-skipped", "--fail-on-incomplete"):
            self.assertIn(option, job.group(1))
        self.assertRegex(workflow, r'(?m)^        needs: \[stage, compatibility, windows_doctor, documentation, provenance\]$')

    def test_windows_doctor_group_includes_required_cases(self):
        test = (Path(__file__).resolve().parents[2] / 'tests/Integration/DoctorTest.php').read_text()
        selected = set(re.findall(r"(?m)^    #\[Group\('doctor-paths'\)\]\n    public function (\w+)\(", test))
        for required in ('testCustomRootOverlapNamesTheConfiguredExclusion',
                         'testConventionalBraceExclusionsCanBeVerifiedWithoutExistingModuleDirectories',
                         'testAbsoluteServiceImportRequiresAnExclusionOfTheCustomDiscoveryRoot'):
            with self.subTest(case=required):
                self.assertIn(required, selected)


class GateTests(unittest.TestCase):
    def needs(self, stage):
        return {key: {'result': 'success' if key in ['stage', 'compatibility', 'windows_doctor'] or
                      (key == 'documentation' and stage != 'preflight') or
                      (key == 'provenance' and stage == 'main') else 'skipped'}
                for key in ['stage', 'compatibility', 'windows_doctor', 'documentation', 'provenance']}

    def test_success_and_intentional_skips(self):
        for stage in ['preflight', 'dev', 'main']:
            policy.gate(stage, 'pull_request' if stage == 'preflight' else 'push', self.needs(stage))

    def test_manual_preflight_requires_windows_doctor_to_be_skipped(self):
        needs = self.needs('preflight')
        needs['windows_doctor']['result'] = 'skipped'
        policy.gate('preflight', 'workflow_dispatch', needs)
        needs['windows_doctor']['result'] = 'success'
        with self.assertRaisesRegex(ValueError, 'windows_doctor: expected skipped'):
            policy.gate('preflight', 'workflow_dispatch', needs)

    def test_every_required_failure_skip_cancellation_and_missing_result_blocks(self):
        for stage in ['preflight', 'dev', 'main']:
            event = 'pull_request' if stage == 'preflight' else 'push'
            baseline = self.needs(stage)
            for key, data in baseline.items():
                if data['result'] != 'success':
                    continue
                for status in ['failure', 'cancelled', 'skipped', '', None]:
                    needs = self.needs(stage)
                    needs[key]['result'] = status
                    with self.subTest(stage=stage, job=key, status=status), self.assertRaises(ValueError):
                        policy.gate(stage, event, needs)
                needs = self.needs(stage)
                del needs[key]
                with self.assertRaises(ValueError):
                    policy.gate(stage, event, needs)
        with self.assertRaises(ValueError):
            policy.gate('', 'push', self.needs('main'))


class EvidenceTests(unittest.TestCase):
    def test_pr_sha_merge_parent_and_fast_forward_candidates(self):
        self.assertEqual(['a' * 40], policy.candidates('pull_request', 'm', pr('main', 'dev'), [], REPO))
        self.assertEqual(['m', 'd'], policy.candidates('push', 'm', {}, ['p', 'd'], REPO))
        self.assertEqual(['m'], policy.candidates('push', 'm', {}, ['p'], REPO))
        with self.assertRaises(ValueError):
            policy.candidates('push', 'm', {}, ['a', 'b', 'c'], REPO)

    def test_requires_exact_successful_dev_push_and_gate(self):
        run = {'id': 12, 'head_sha': 'd', 'head_branch': 'dev', 'event': 'push',
               'status': 'completed', 'conclusion': 'success'}
        jobs = [{'name': 'CI / Gate', 'conclusion': 'success'}]
        self.assertTrue(policy.valid_evidence(run, jobs, 'd'))
        for key, value in [('head_sha', 'wrong'), ('head_branch', 'main'), ('event', 'pull_request'),
                           ('status', 'in_progress'), ('conclusion', 'failure')]:
            self.assertFalse(policy.valid_evidence({**run, key: value}, jobs, 'd'))
        for status in ['failure', 'cancelled', 'skipped', None]:
            self.assertFalse(policy.valid_evidence(run, [{'name': 'CI / Gate', 'conclusion': status}], 'd'))
        self.assertFalse(policy.valid_evidence(run, [], 'd'))


class MetadataTests(unittest.TestCase):
    def test_real_metadata_and_drift(self):
        with tempfile.TemporaryDirectory() as directory:
            copy = Path(directory)
            files = {
                'composer.json': json.dumps({
                    'name': 'websign-dev/sillbeam-core', 'type': 'symfony-bundle', 'license': 'MIT',
                    'support': {'source': 'https://github.com/WebSign-Dev/sillbeam-core'},
                    'extra': {'branch-alias': {key: '0.4.x-dev' for key in
                                             ['dev-main', 'dev-dev', 'dev-dev-v0.4.x']}}}),
                'CHANGELOG.md': '# Changelog\n\n## v0.4.0\n',
                'README.md': 'composer require websign-dev/sillbeam-core:^0.4.0',
                'phpdoc.dist.xml': '<phpdocumentor xmlns="https://www.phpdoc.org">'
                                  '<title>Sillbeam Core 0.4.0 API</title>'
                                  '<version number="0.4.0"/></phpdocumentor>',
                'docs/releases/0.4.0.md': '# Release notes',
                'docs/migration/0.4.0.md': '# Migration guide',
            }
            for name, content in files.items():
                dest = copy / name
                dest.parent.mkdir(parents=True, exist_ok=True)
                dest.write_text(content)
            self.assertEqual('0.4.0', policy.metadata(copy))
            for name, old, new in [('phpdoc.dist.xml', '0.4.0', '0.3.0'),
                                    ('README.md', '^0.4.0', '^0.3.0'),
                                    ('composer.json', '0.4.x-dev', '0.3.x-dev')]:
                path = copy / name
                original = path.read_text()
                path.write_text(original.replace(old, new))
                with self.subTest(file=name), self.assertRaises(ValueError):
                    policy.metadata(copy)
                path.write_text(original)


if __name__ == '__main__':
    unittest.main()
