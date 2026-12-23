"""Fail-closed stage, release metadata and dev CI evidence checks. No remote writes."""
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET


def stage(event, ref, payload, repository):
    if event == 'pull_request':
        pull = payload['pull_request']
        target = pull['base']['ref']
        if target == 'dev':
            return 'preflight'
        if target == 'main':
            if pull['head']['ref'] != 'dev' or pull['head']['repo']['full_name'] != repository:
                raise ValueError('Main accepts pull requests only from this repository\'s dev branch.')
            return 'main'
    elif event in ['push', 'workflow_dispatch'] and ref.startswith('refs/heads/'):
        branch = ref.removeprefix('refs/heads/')
        if branch in ['dev', 'main']:
            return branch
        if event == 'workflow_dispatch':
            return 'preflight'
    raise ValueError(f'Unsupported CI event/ref: {event} {ref}')


def requires_windows_doctor(selected, event):
    return selected in ['dev', 'main'] or (selected == 'preflight' and event == 'pull_request')


def gate(selected, event, needs):
    if selected not in ['preflight', 'dev', 'main']:
        raise ValueError('Missing or invalid CI stage.')
    expected = {'stage': 'success', 'compatibility': 'success',
                'windows_doctor': 'success' if requires_windows_doctor(selected, event) else 'skipped',
                'documentation': 'skipped' if selected == 'preflight' else 'success',
                'provenance': 'success' if selected == 'main' else 'skipped'}
    for job, result in expected.items():
        actual = needs.get(job, {}).get('result')
        if actual != result:
            raise ValueError(f'{job}: expected {result}, got {actual}')


def metadata(root):
    package = json.loads((root / 'composer.json').read_text())
    headings = re.findall(r'^## v(\d+\.\d+\.\d+)\b', (root / 'CHANGELOG.md').read_text(), re.M)
    if not headings:
        raise ValueError('No release version in CHANGELOG.md.')
    version = headings[0]
    line = '.'.join(version.split('.')[:2]) + '.x-dev'
    aliases = package['extra']['branch-alias']
    ns = {'d': 'https://www.phpdoc.org'}
    doc = ET.parse(root / 'phpdoc.dist.xml')
    checks = {
        'package name': package.get('name') == 'websign-dev/sillbeam-core',
        'package type': package.get('type') == 'symfony-bundle',
        'license': package.get('license') == 'MIT',
        'tag-derived version (no hard-coded Composer version)': 'version' not in package,
        'main/dev aliases': all(aliases.get(key) == line for key in ['dev-main', 'dev-dev']),
        'version branch alias': aliases.get('dev-dev-v' + '.'.join(version.split('.')[:2]) + '.x') == line,
        'API documentation version': doc.find('d:version', ns).get('number') == version,
        'API documentation title': doc.findtext('d:title', namespaces=ns) == f'Sillbeam Core {version} API',
        'README install version': f'composer require websign-dev/sillbeam-core:^{version}' in (root / 'README.md').read_text(),
        'release notes': (root / f'docs/releases/{version}.md').is_file(),
        'migration guide': (root / f'docs/migration/{version}.md').is_file(),
        'source URL': package.get('support', {}).get('source') == 'https://github.com/WebSign-Dev/sillbeam-core',
    }
    failed = [label for label, valid in checks.items() if not valid]
    if failed:
        raise ValueError('Release metadata mismatch: ' + ', '.join(failed))
    return version


def candidates(event, sha, payload, parents, repository):
    if event == 'pull_request':
        stage(event, 'refs/pull/merge', payload, repository)
        return [payload['pull_request']['head']['sha']]
    if event not in ['push', 'workflow_dispatch'] or len(parents) > 2:
        raise ValueError('Expected a main commit or a normal two-parent merge.')
    # Fast-forward: main SHA itself. Merge: preserve the tested dev second parent.
    return [sha] + ([parents[1]] if len(parents) == 2 else [])


def valid_evidence(run, jobs, sha):
    return (run.get('head_sha') == sha and run.get('head_branch') == 'dev'
            and run.get('event') == 'push' and run.get('status') == 'completed'
            and run.get('conclusion') == 'success'
            and any(job.get('name') == 'CI / Gate' and job.get('conclusion') == 'success' for job in jobs))


def check_dev_evidence(event, sha, payload, repository):
    parents = subprocess.check_output(['git', 'rev-list', '--parents', '-n', '1', sha], text=True).split()[1:]
    base = os.environ.get('GITHUB_API_URL', 'https://api.github.com')

    def get(path):
        request = urllib.request.Request(base + f'/repos/{repository}/' + path, headers={
            'Authorization': 'Bearer ' + os.environ['GH_TOKEN'],
            'Accept': 'application/vnd.github+json', 'X-GitHub-Api-Version': '2022-11-28',
            'User-Agent': 'Sillbeam-Core-CI'})
        with urllib.request.urlopen(request, timeout=30) as response:
            return json.load(response)

    for candidate in candidates(event, sha, payload, parents, repository):
        query = urllib.parse.urlencode({'branch': 'dev', 'event': 'push', 'head_sha': candidate, 'per_page': 100})
        runs = get('actions/workflows/ci.yml/runs?' + query)['workflow_runs']
        if not runs:
            continue
        # Use the newest run, never silently fall back to older green evidence for the same SHA.
        run = max(runs, key=lambda row: row['id'])
        jobs = []
        page = 1
        while True:
            batch = get(f'actions/runs/{run["id"]}/jobs?filter=latest&per_page=100&page={page}')['jobs']
            jobs.extend(batch)
            if len(batch) < 100:
                break
            page += 1
        if valid_evidence(run, jobs, candidate):
            print(f'PASS dev push CI: {candidate} (run {run["id"]})')
            return
    raise ValueError('No successful dev push CI with CI / Gate for this exact integration SHA. '
                     'Use dev → main with a merge commit or fast-forward; squash/rebase loses provenance.')


def main():
    command = sys.argv[1]
    if command == 'metadata':
        print('PASS release metadata: ' + metadata(Path(__file__).resolve().parents[2]))
        return
    if command == 'gate':
        gate(os.environ.get('CI_STAGE', ''), os.environ['GITHUB_EVENT_NAME'], json.loads(os.environ['CI_NEEDS']))
        print('PASS CI / Gate: ' + os.environ['CI_STAGE'])
        return
    payload = json.loads(Path(os.environ['GITHUB_EVENT_PATH']).read_text())
    event, ref, repo = (os.environ[key] for key in ['GITHUB_EVENT_NAME', 'GITHUB_REF', 'GITHUB_REPOSITORY'])
    selected = stage(event, ref, payload, repo)
    if command == 'stage':
        matrix = {'php': ['8.4'], 'symfony': ['7.4.*']} if selected == 'preflight' else {
            'php': ['8.4', '8.5'], 'symfony': ['7.4.*', '8.1.*', '8.2.*']}
        with open(os.environ['GITHUB_OUTPUT'], 'a') as output:
            windows_doctor = json.dumps(requires_windows_doctor(selected, event))
            output.write(f'stage={selected}\nmatrix={json.dumps(matrix)}\nwindows_doctor={windows_doctor}\n')
        print(f'CI stage: {selected}; matrix: {matrix}')
    elif command == 'evidence' and selected == 'main':
        check_dev_evidence(event, os.environ['GITHUB_SHA'], payload, repo)
    else:
        raise ValueError('Unsupported CI policy command/stage.')


if __name__ == '__main__':
    try:
        main()
    except (ValueError, KeyError, OSError, ET.ParseError, subprocess.CalledProcessError) as error:
        print(f'CI policy failed: {error}', file=sys.stderr)
        sys.exit(1)
