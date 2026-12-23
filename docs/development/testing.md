# Quality checks

```bash
composer install
composer test
composer analyse
composer architecture
composer cs:check
composer docs:build
composer validate --strict
composer audit --locked
composer audit --locked --working-dir=apps/test-app/app
composer test:flex-recipe
SILLBEAM_TEST_DOCTRINE=1 composer test:flex-recipe
SILLBEAM_TEST_EXISTING_ROUTE=1 composer test:flex-recipe
composer test:consumer
composer test:release-package
```

Unit tests validate declared graphs, flexible discovery, PSR-4 resolution, static references and native DI attributes/aliases. Integration checks boot standard Symfony kernels, six operating modes, native service overrides and a kernel without Doctrine. ORM tests validate active/private/excluded mappings alongside native mappings and persistence. Cache resources monitor added and removed source paths.

PHPStan runs with `--debug` so analysis also works in environments without local worker sockets. Analysis is configured with 512 MiB of PHP memory. The development tooling requires PHPStan 2.2.13 and PHP CS Fixer 3.95.25 or newer within their respective major lines. These are development requirements of this repository. Flex requires Composer network access and a local HTTP endpoint; the test installs the recipe in a temporary consumer project, boots without a package configuration file using both kernel variants, optionally with Doctrine, then removes the recipe and checks that user configuration is preserved.

`test:consumer` installs the six application scenarios without and with Doctrine in independent Composer projects and checks both kernels, HTTP/autowiring, CLI, mappings/persistence and dependency validation. The root test autoloader is not loaded there.

To keep the exact ZIP installed by `composer test:release-package`, set `SILLBEAM_TEST_PACKAGE_DIRECTORY` to an existing directory without a `sillbeam.zip` file. Record the reported SHA-256 with the checked-out revision. The test uses development package metadata for the ZIP.

The CI matrix covers PHP 8.4/8.5 with Symfony 7.4, 8.1 and 8.2, including matching transitive components. Use `tools/prepare-compatibility.php` in disposable copies. It changes their Composer requirements for the selected Symfony line. The [package compatibility evidence](package-compatibility-2026-10-10.md) records earlier runs and reproduction commands.

On 2026-12-23, the project compatibility check used the `8.0.*` constraint in an isolated copy using Composer 2.11.3 with a fresh cache. Composer exited with code 2 before installation. It blocked all versions it found through 8.0.15 for required components including Config, FrameworkBundle, HttpFoundation, HttpKernel, Routing and YAML. For example, Config was blocked by `PKSA-9myg-zzdn-22rg`. Symfony 8.0 has reached end of support and remains outside the verified matrix. The package's existing Composer version constraints are independent of that matrix. [Symfony 8.0 release status](https://symfony.com/releases/8.0)

EventDispatcher Contracts 2.5.0–2.5.2 and 3.0–3.4 emit a PHP deprecation when the interface is loaded. CLI consumers can receive it on a machine-readable stream, depending on the PHP configuration. Core excludes those dependency ranges. The corrected 2.x and 3.x releases remain available to Composer.

Run the focused Doctor path checks with
`php vendor/bin/phpunit --configuration=phpunit.xml.dist --group doctor-paths --fail-on-empty-test-suite --fail-on-skipped --fail-on-incomplete tests/Integration/DoctorTest.php`.
On native Windows the temporary fixture uses a real drive-letter directory for
the service import and its exclusions. The [Windows Doctor CI job](../operations/ci-release-workflow.md#trigger-and-job-matrix)
also verifies the PHP platform before running the group.

`SymfonySkeletonTest` checks the normal namespace service import with and without area exclusions, native overrides, interface aliases and DI attributes in development/production with warm containers. `tests/bootstrap.php` registers Symfony's exception handler before PHPUnit's test snapshots; `failOnRisky` prevents successful exit codes when handlers are left behind, including under Symfony 7.4/8.0.

Reproducible performance comparison: `php tools/benchmark-architecture.php > benchmark.jsonl`. It pairs Sillbeam and native Symfony applications with 10/50/100 logical areas in development/production. Both expose identical routes and use 20 chained services per area; every response is checked. Three alternating paired repetitions measure cold and cached `cache:warmup`, warm container boot, first HTTP and 150 subsequent HTTP samples per variant/environment/size with p50/p95 and allocated PHP peak memory. Each build/boot/HTTP batch gets a separate PHP process; HTTP uses `Kernel::handle`, not a network server. `--smoke` is exercised by the full PHPUnit suite; `--phases` retains the original standalone architecture-phase diagnostic. It is separate from the fair paired application measurements because it preparses sources. See [methodology/results](core-benchmark-2026-10-23.md) and [RC verification](core-rc-2026-10-23.md).

Use `COMPOSER_PROCESS_TIMEOUT=900` (or 0 for an intentionally unbounded local run) for slower consumer installations. `COMPOSER_DISABLE_NETWORK=1 COMPOSER_CACHE_DIR=/path/to/populated/cache` supports offline consumer and archive tests. Flex requires access to the local recipe HTTP endpoint. CI runs on pushes and pull requests targeting `dev` or `main`, and supports manual dispatch. The `v0.4.x` development branch integrates through a PR to `dev`. See the [CI stages](../operations/ci-release-workflow.md#stages-and-existing-checks) for the locked audits and production ZIP checks.

For the technical v0.2.0 migration, see the [Core rename verification](core-rename-2026-10-23.md) for its historical checks. Those counts remain historical; see the [initial 0.3.0 acceptance record](release-0.3.0-acceptance/README.md) for its original snapshot and dated current-policy correction.

The Flex test now runs controlled auto-scripts to assert the actual instructions
compiled from `post-install.txt`, and compares pre-existing services, console,
routing and package files after install/removal. `SILLBEAM_TEST_EXISTING_ROUTE=1`
also checks non-overwrite of an existing recipe destination and the standard Flex
ownership boundary at uninstall. See the [historical recipe verification record](flex-recipe-verification.md)
for the original checker results and the [published Contrib 0.3 recipe](https://github.com/symfony/recipes-contrib/tree/main/websign-dev/sillbeam-core/0.3)
for the current installation source.

## Installation and onboarding (0.3.0)

The [2026-10-29 verification](installation-onboarding-2026-10-29.md) records the
Composer/Flex matrix for fresh and existing Symfony 7.4/8.1 consumers, each with
and without Doctrine, including broken installation, manual repair, read-only
Doctor checks and the documented first HTTP module. `composer test:flex-recipe`
now defaults to installing/booting Symfony before adding Core; use
`SILLBEAM_TEST_FRESH=1` for a single fresh installation. The report lists exact
versions, reproduction commands and scope limits.

## Doctor JSON v1

The [Doctor JSON verification](doctor-json-2026-10-29.md) records schema/status
coverage, real native/Core CLI stream and option tests, text regression comparison
and Composer/Flex consumers. See the [contract](../reference/doctor-json.md) and
[schema](../reference/doctor-report.schema.json) for the machine interface.

## Targeted module inspection

The [module-inspection verification](module-inspection-2026-10-29.md) records
module-only/shared/private/Multi-Project coverage, ambiguity, disabled/unassigned
modules, cycles and partial analyses, plus real CLI and compiled-consumer checks.
The [reference](../reference/module-inspection.md) defines selection and state
semantics; inspection uses existing analysis/report evidence only.

## Mermaid graph export

The [graph verification report](mermaid-graph-2026-10-29.md) records deterministic
source, evidence/state boundaries, label escaping and both CLI entry points.
The [graph reference](../reference/mermaid-graph.md) defines the export contract.

## English PHPDoc JSON export

`composer docs:export-json` manually writes the English public API artifact.
See the [contract](../reference/phpdoc-json.md) and
[verification record](phpdoc-json-export-2026-10-29.md). Export integration tests
use temporary projects so ordinary test runs do not update the website artifact.

## Architecture graph UX

`vendor/bin/phpunit tests/Integration/GraphCommandTest.php tests/Integration/GraphSvgTest.php`
checks the common Mermaid/SVG view, direct filters, Project boundaries, collisions,
status evidence, both CLI entries, actual SVG/XML generation and filesystem failures.
SVG tests require no external renderer and run with an empty PATH and disabled
process functions. Missing nested output directories, overwrite protection and
concurrent creation are covered. See the
[native SVG verification report](native-svg-2026-10-30.md). The earlier
[Graphviz UX report](architecture-graph-ux-2026-10-30.md) records the superseded
external-renderer implementation.

## Module inspection UX

`vendor/bin/phpunit tests/Integration/InspectModuleTest.php` verifies compact and
verbose views, direct relationship classification with source-specific completeness,
short collision-aware identities, Project/global states, blockers, original context,
relative/external paths, both CLI entries, quiet/help and unchanged report JSON.
See the [verification record](module-inspection-ux-2026-10-30.md).
