# CI run 55: dependency removal regression and validation gap

## Why repeated runs failed

The failures came from different layers, and the previous local validation did not
consistently reproduce a complete fresh CI job:

| Run | Evidence | Assessment |
| --- | --- | --- |
| [53](https://github.com/WebSign-Dev/sillbeam-core/actions/runs/46623797784) | Fresh resolution changed PHPStan 2.2.13 → 2.3.7; two redundant null checks failed. Existing locks also had seven advisories. | The older installed analyzer did not establish fresh-resolution compatibility. Composer 2.9.5 was also an unsuitable pin and was corrected. |
| [54](https://github.com/WebSign-Dev/sillbeam-core/actions/runs/46625609351) | Three installation failures: GitHub codeload HTTP 429 and a phpDocumentor signature download with HTTP 618. One complete matrix cell and locked documentation/audits passed. | External downloads failed; the subsequent change also removed a needed test dependency. |
| [55](https://github.com/WebSign-Dev/sillbeam-core/actions/runs/46627444938) | Every cell installed successfully, then failed the same two PHPUnit tests because `vendor/bin/phpdoc` was absent. Locked documentation/audits passed. | Regression introduced by `06170cb`, not a new Core/runtime defect. |

`tests/Integration/PhpDocJsonExportTest.php:24` links the real PHAR into an isolated
consumer; line 60 invokes it directly. The PHAR is therefore a dependency of the
existing PHPUnit suite in every cell, including preflight, independently of the
separate HTML documentation job.

The previous statement that phpDocumentor was needed only by the documentation
job was wrong. Local vendor already contained the PHAR from earlier runs. The
clean installation check in the run 54 follow-up only verified installation,
platform requirements and PHAR absence; it did not subsequently execute PHPUnit.
That check could not establish that the dependency removal preserved the tests.

## Correction and regression evidence

- Provision the signed PHAR with the existing bounded retry helper in every matrix
  cell, after install and before PHPUnit. Preserve the full suite and the independent
  documentation job. No tests are skipped and no gate condition is weakened.
- A workflow-order regression test failed before restoring that step and passed
  after it. It requires installation → signed PHAR provisioning → PHPUnit.
- A clean Symfony 7.4 checkout reproduced the actual two JSON-export failures
  before provisioning, matching hosted logs.
- The clean test also reproduced a download failure where Composer line wrapping
  renders `HTTP` as `HT` + newline/indentation + `TP`. The old HTTP regex missed it.
  The retry matcher now additionally recognizes the specific `jwt:expired` marker.
  A test using that exact wrapped output failed before the change and passed after.
- PHAR signature verification remains mandatory. Permanent dependency/signature
  errors and exhausted transport retries still return nonzero.

## Validation approach

Two separate local clones start without vendor directories, generated docs or
application caches. A local driver reads the actual compatibility job `run` blocks
from the revised YAML and executes them on PHP 8.5.4 with Symfony 7.4 and 8.1,
including the main-only ZIP acceptance command. It uses Composer 2.11.3, the same
HTTP parallelism settings, separate download caches and fresh dependency resolution.
The 7.4 run was resumed from its reproduced PHAR transport failure after correcting
the matcher, preserving its already resolved lock rather than resolving again.

This scope includes PHPUnit, PHPStan, Deptrac, coding standards, resolved audits,
all five Flex scenarios, independent consumers and release package acceptance.
The test count is not reduced and no benchmark round is performed.

PHP 8.4 is not installed locally; a read-only Docker inventory attempt confirmed
that its daemon is unavailable. The two PHP 8.4 cells and hosted Actions behavior
therefore remain unverified locally. Local results must not be presented as a
successful new four-cell hosted CI run.

No Core source, Composer manifest, lockfile, required check or repository setting
is changed by this correction. No commit, push, merge, tag, release or workflow
rerun is performed without separate authorization.

## Completed local results

Both fresh PHP 8.5.4 compatibility/release runs completed successfully:

| Check | Symfony 7.4 | Symfony 8.1 |
| --- | --- | --- |
| Fresh resolution, install, signed PHAR, Composer/platform validation | PASS | PASS |
| Full PHPUnit suite | 726 tests, 209164 assertions | 726 tests, 209024 assertions |
| Freshly resolved PHPStan 2.3.7, Deptrac, coding standards | PASS | PASS |
| Resolved dependency audit | PASS | PASS |
| All five Flex variants | PASS | PASS |
| Twelve consumer scenarios, both kernels | PASS | PASS |
| Release ZIP / isolated production installation | PASS | PASS |

Each ZIP check verified 181 files, 116 identical runtime files and 249 local
links. Both executions used PHP 8.5.4.
All 18 local CI tooling tests, YAML/actionlint, Bash syntax and diff checks pass.

An independent read-only review found no other missing prerequisite. It identified
one additional real signature-error wording (`Unable to verify ...`) missing from
the permanent-error matcher; a mixed transport/signature regression failed before
the guard correction and passed afterward. Verification always remained blocking.

Local logs: `/tmp/sillbeam-ci55-sf74.log`, `/tmp/sillbeam-ci55-sf81.log`.
Step exit summaries: `/tmp/sillbeam-ci55-results-74.json`,
`/tmp/sillbeam-ci55-results-81.json`. A supplementary strict validation also passed
for each final resolved lock. No fresh hosted success is claimed.
