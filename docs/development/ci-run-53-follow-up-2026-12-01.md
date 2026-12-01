# CI run 53 follow-up — 2026-12-01

Investigated the actual jobs and logs of
[dev run 53](https://github.com/WebSign-Dev/sillbeam-core/actions/runs/46623797784)
for commit `37e33dd05e2f2508fb6cbd339c03622c0331805a`.
The user explicitly authorized a minimal Core correction and local security updates,
relaxing the original CI task's prohibition on runtime source edits for this fix.
No commit, push, tag, release, branch switch or repository-setting mutation is included.

## Root causes and corrections

1. Every compatibility job passed PHPUnit, then failed PHPStan. CI's fresh resolution
   upgraded PHPStan from locked/local 2.2.13 to 2.3.7. The newer analysis correctly
   detects two redundant `null !== $options` conditions in `SourceInventory::project()`.
   The loop iterates `$options?->roots() ?? []`, so its body cannot execute with null
   options. Removed only those two redundant conditions; nullable behavior and errors
   remain unchanged. No ignores, baseline entries or analysis downgrade were introduced.
2. The locked-dependency job installed successfully, then failed its required root
   audit on seven advisories in four Symfony packages, as recorded during the initial
   CI task. Updated the two locks with Composer's `--patch-only --minimal-changes`
   partial resolution. No dependency constraints or Composer manifests changed.
3. The workflow's Composer 2.9.5 pin triggered setup-php's GitHub-token warning.
   Replaced it with pinned Composer 2.11.3 in both jobs and updated the operations guide.
   See the [Composer advisory](https://github.com/composer/composer/security/advisories/GHSA-f9f8-rm49-7jv2)
   and [2.11.3 release](https://github.com/composer/composer/releases/tag/2.11.3).

The failed final `CI / Gate` was correct behavior: upstream failure did not produce
a successful gate. Dev provenance was correctly skipped on the dev push.

## Locked package changes

| Package | Root lock | Reference-app lock |
| --- | --- | --- |
| `symfony/doctrine-bridge` | 8.1.6 → 8.1.12 | 7.4.18 → 7.4.24 |
| `symfony/framework-bundle` | 8.1.11 → 8.1.12 | 7.4.23 → 7.4.24 |
| `symfony/http-kernel` | 8.1.11 → 8.1.13 | 7.4.23 → 7.4.25 |
| `symfony/http-foundation` | 8.1.11 → 8.1.13 | 7.4.23 → 7.4.25 |
| `symfony/routing` | 8.1.11 → 8.1.12 | 7.4.23 → 7.4.24 |
| `symfony/dependency-injection` | 8.1.11 → 8.1.13 | unchanged |

Composer 2.11 also records publication timestamps and its plugin API version.
The reference app's local path package metadata/reference was refreshed from the
current checkout; its simulated `0.3.0` version remains unchanged. No packages
were added/removed and no Symfony package crossed its previous minor line.
PHPStan's root lock remains 2.2.13; validation additionally uses the exact 2.3.7 PHAR
seen in hosted CI, rather than relying on the older locally installed analyzer.

## Validation

- Reproduced both PHPStan errors with official PHPStan 2.3.7 before the source fix.
- Checked the proposed two-condition change separately: PHPStan passed, and the 20
  Core Analysis integration tests passed (201 assertions).
- After applying the fix and installing patched dependencies: full PHPStan 2.3.7
  analysis passed, and PHPUnit passed 726 tests / 209160 assertions on PHP 8.5.4.
- Deptrac and coding standards passed. All ten CI policy tests, actionlint 1.7.12,
  both strict Composer validations and `git diff --check` passed.
- Both current Composer audits passed with no security vulnerability advisories.
- Release ZIP and production installation tests passed on Symfony 8.1: 181 files,
  116 byte-identical runtime files and 249 local documentation links.
- All 12 independent consumer scenarios passed on Symfony 8.1.12 with/without
  Doctrine and both kernels. All five Flex variants passed with Composer 2.11.3.
- Documentation build and platform requirements for both installed lock sets passed.

The official Composer/PHPStan PHAR downloads were verified against their GitHub
release asset SHA-256 digests. Fixture subprocesses use the new Composer through a
temporary PATH wrapper, so their validation does not silently fall back to the
host's older Composer 2.9.5. Repository lock updates were installed locally without
auto-scripts; the reference-app install additionally disabled plugins.

The hosted four-cell matrix and the complete dev → main provenance flow still
require a separately authorized push/integration and fresh GitHub CI execution.
Local success does not claim that a new hosted run already passed.
