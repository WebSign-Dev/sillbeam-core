# Staged CI validation — 2026-12-01

This is the initial validation snapshot. The subsequently authorized fixes and
current audit results are recorded in the [run 53 follow-up](ci-run-53-follow-up-2026-12-01.md).

Scope: local CI/configuration/tooling/documentation changes only. Checkout remained
on `dev`, HEAD `1c0f165e0f8e08ec10c10e6dea9f7fb92f697ff6`; requested working branch
`dev-v0.4.x` points to `522511fc4e68a6f163cca72a53c47f35cf3a493c`.
No branch switch, commit, push, merge, tag, release or settings write was performed.
No runtime code, lockfile, Composer script or benchmark was changed/run as a benchmark round.

## Reference and inspection

- Inspected the actual `.github/workflows/ci.yml`, every root Composer script,
  `phpunit.xml.dist`, compatibility preparation and all three installation helpers.
- Read the live `WebSign-Dev/sillbeam-vscode` workflow `release-check.yml` through
  GitHub API (blob `bff41fec187fb1b66a48e7c219af58e7eed3229a`) and its matching local
  checkout. Adopted target-aware main escalation, pinned actions/read-only tokens
  and exact dev push provenance; omitted VSIX, native-OS and marketplace mechanics.
- Inspected repository rulesets and effective dev/main rules read-only. See the
  [procedure](../operations/ci-release-workflow.md) for precise observations and
  manual setup. Classic branch protection API returned 401; its absence is not asserted.

## Executed checks

| Check | Result |
| --- | --- |
| `actionlint .github/workflows/ci.yml` (1.7.12) | PASS, no diagnostics |
| YAML parse and actual stage/gate commands with simulated A–F events | PASS; target-aware 1/4-cell matrices, expected conditional jobs, failed compatibility rejected in every stage; tag/development-branch pushes do not trigger |
| `python3 -m unittest discover -s tools/ci -p 'test_*.py'` | PASS, 10 tests including exhaustive required-job failure/cancel/skip/missing-result subcases, retarget trigger, main origin/provenance and metadata drift |
| `python3 tools/ci/policy.py metadata` | PASS, 0.4.0 |
| `git diff --check` | PASS |
| Root and reference-app `composer validate --strict` | PASS |
| `composer check-platform-reqs` | PASS for installed host dependencies |
| `composer test` | PASS, 726 tests / 209159 assertions, PHP 8.5.4 |
| `composer analyse` | PASS, no PHPStan errors |
| `composer architecture` | PASS, 0 violations, 0 errors, 0 warnings; 460 uncovered existing dependencies reported by Deptrac |
| `composer cs:check` | PASS, 0 of 253 files need fixes |
| `composer docs:build` | PASS, phpDocumentor 3.10.0 |
| `composer test:flex-recipe` | PASS, existing application/no Doctrine, both kernels/removal |
| Fresh, existing-route, Doctrine and fresh+Doctrine Flex variants with `SILLBEAM_SYMFONY_VERSION=8.1.*` | All PASS |
| `composer test:consumer` with `SILLBEAM_SYMFONY_VERSION=8.1.*` | PASS, 12 scenarios (six layouts × with/without Doctrine), both kernels, Symfony 8.1.12 |
| `composer test:release-package` with `SILLBEAM_SYMFONY_VERSION=8.1.*` | PASS after adding procedure/contribution links: 181 ZIP files, 116 byte-identical runtime files, 249 local documentation links; manual production installation and both kernels |
| Root and reference-app `composer audit --locked` | **FAIL**, seven advisories in four packages in each lock |
| Independent read-only CI review | No actionable findings; hosted execution remains unverified |

Initial unrestricted consumer execution also passed and resolved Symfony 8.2.0.
It is not counted as evidence for the requested 7.4/8.1 matrix; consumer checks were
therefore repeated explicitly on 8.1.12. Network-dependent tests used a temporary
Composer cache and temporary installations; they did not update repository locks.

The host supplies PHP 8.5.4 only. No PHP 8.4 runtime or usable Docker socket was
available in the sandbox. The full hosted four-cell matrix, a fresh root
compatibility resolution, main provenance against authenticated Actions APIs,
real PR retargeting/cancellation and repository protection enforcement have not
been executed. Local simulation establishes configuration behavior, not hosted CI success.
Actionlint and policy tests are offline; audit and installation tests needed network access.

## Security blocker retained

The existing root and reference-app locks each report:

| Package | Advisories |
| --- | --- |
| `symfony/doctrine-bridge` | CVE-2026-133759 |
| `symfony/framework-bundle` | CVE-2026-133762, CVE-2026-133747, CVE-2026-133745 |
| `symfony/http-kernel` | CVE-2026-133743 |
| `symfony/routing` | CVE-2026-133746, CVE-2026-133754 |

Both audits exited 1. This is a real existing dependency blocker, not a YAML
validation problem. Dependencies were deliberately not updated in this CI-only task.
The workflow leaves audits mandatory with no ignored advisories, tolerances or
`continue-on-error`. Dev and main full gates cannot pass this lock state. Fresh
compatibility updates cannot hide the committed-lock audit.

## Trigger and failure evidence

A. Feature PR → dev selected preflight, one PHP 8.4 / Symfony 7.4 cell.
B. Dev push selected integration, all four PHP/Symfony cells plus documentation.
C. Same-repository dev → main PR selected main, all four cells and release/provenance checks.
D. Main push selected the same final acceptance stage.
E. Injecting a failed matrix into the actual workflow gate command exited nonzero
in all three stages. Unit subcases cover every required job and failure/cancel/skip
or absent result; only documented stage-specific skips are accepted.
F. Tag push matched no workflow. Tag dispatch is rejected by policy.

The PR event list explicitly includes `edited`: retargeting a PR must trigger new
stage selection. A regression test failed before adding that event and passed after.
Required check name: `CI / Gate`, configured manually on both dev and main.

No release approval is implied. Before promotion, fix the dependency locks in a
separate reviewed change, configure/verify the documented protections, finish a
successful new dev push run, then finish the exact main push acceptance run.
