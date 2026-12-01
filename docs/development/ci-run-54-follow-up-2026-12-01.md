# CI run 54: transient dependency downloads

Correction: the claim below that only the documentation job needs phpDocumentor
was incorrect; two existing PHPUnit integration tests require it in every matrix
cell. See the [run 55 root-cause analysis](ci-run-55-root-cause-2026-12-01.md).

Inspected the job steps and logs of
[dev run 54](https://github.com/WebSign-Dev/sillbeam-core/actions/runs/46625609351)
for commit `681cac3`.

## Evidence

- PHP 8.5 / Symfony 8.1 completed its complete integration matrix cell successfully.
- Locked dependencies, both audits and the documentation build passed.
- Both PHP 8.4 cells failed downloading PHPStan 2.3.7 from GitHub codeload:
  `HTTP/2 429`, Composer exit 100, during dependency installation.
- PHP 8.5 / Symfony 7.4 failed when the phpDocumentor shim's plugin downloaded
  `phpDocumentor.phar.asc`: `HTTP/1.1 618 jwt:expired`, Composer exit 1.
- Those three cells did not reach their tests. The final gate correctly failed.

These are installation/download failures. The failed jobs provide no evidence
of new runtime/test failures; they also do not establish compatibility success.

## Changes

The compatibility step resolves its selected Symfony dependencies once with
`composer update --no-install --no-plugins --no-scripts`. A separate installation
uses that lock, with scripts and plugins disabled. The root's sole allow-listed
plugin is phpDocumentor, needed only for the documentation build. Every existing
matrix test and audit remains in place.

The documentation job installs its committed dependencies the same way, then
explicitly runs `composer reinstall phpdocumentor/shim` with the plugin enabled.
This reruns the shim's signed PHAR installation hook, even after an interrupted
prior installation. Successful signature verification must be confirmed in the
command output. GPG remains required; no verification bypass or PHAR cache is added.

A small Bash helper runs only these two fixed operations. It retries recognized
transient HTTP/transport failures at most three times, with 15/30-second delays.
Each attempt's output remains visible. Persistent errors preserve the failed
Composer exit code. Dependency, authorization and signature verification failures
stop immediately; a preceding transient warning cannot mask a later signature
failure. Neither dependency resolution nor tests are repeated or tolerated.

Matrix concurrency is limited to two cells, and Composer's parallel HTTP downloads
to four per process, reducing simultaneous requests. No additional actions,
repository settings or shared dependency caches were introduced. See
[Composer CLI documentation](https://getcomposer.org/doc/03-cli.md) for
`--no-install`, `--no-plugins`, `reinstall` and `COMPOSER_MAX_PARALLEL_HTTP`.

## Verification

- Six new subprocess-based installer tests plus the ten existing policy tests
  pass (16 tests total). Fake Composer/sleep executables inject 429 and expired
  URLs, exhausted retries, dependency/security errors and missing verification.
  They verify exit codes, exact operation reuse and bounded retry delays.
- The new retry tests failed before implementation, then passed. A separate mixed
  transient/signature failure regression also failed before its guard was added.
- `bash -n`, actionlint 1.7.12 and `git diff --check` pass.
- Real installation from the root lock passes with plugins disabled.
- A clean temporary Symfony 7.4 resolution and plugin-free installation passes,
  including strict Composer validation and platform requirements. The installation
  preserves the resolved lock hash and does not download the documentation PHAR.
- Real phpDocumentor reinstallation passes and reports
  `PHAR signature successfully verified`; the subsequent documentation build passes.

The local host uses PHP 8.5.4. No runtime source, Composer manifest or lockfile was
changed by this follow-up. Hosted shared-IP rate limits and expired GitHub redirects
cannot be reproduced deterministically locally. Bounded retries reduce transient
failures; a sustained service failure still blocks CI, as intended. A fresh hosted
matrix remains necessary. No commit, push, merge, tag, release or workflow rerun
was performed for this follow-up.
