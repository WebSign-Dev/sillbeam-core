# Test apps

Fixtures use the root autoloader and temporary kernel caches.

The six scenario manifests and the reference-app lock install the current
checkout as `websign-dev/sillbeam-core:0.4.x-dev` through a Composer path
repository. Use published Core 0.3.0 and 0.4.0 packages for historical Legacy
and stable Live acceptance, respectively.

`composer test:consumer` uses the same scenario sources as templates for fresh, independent Composer applications. Each scenario is tested without/with Doctrine and with both kernels. Their vendor autoloaders use no root development autoloads. Versions and results are in the [package compatibility evidence](package-compatibility-2026-10-10.md).

| App | Coverage |
|---|---|
| apps/symfony-only | ordinary Symfony app with Sillbeam and no descriptors |
| apps/modules-only | shared module graph, disabled module |
| apps/project-only | direct Project services/routes/entities |
| apps/single-project | single Project with a shared module and no host requirement |
| apps/multi-project | shared module assignments and separate host routes |
| apps/hybrid | native Symfony services/routes alongside Project/Module areas |

`tests/Fixtures/Application` checks shared native Doctrine persistence and module architecture. Dynamic temporary applications under `tests/Support` check flexible roots, exclusions, diagnostics and a kernel without Doctrine.

`apps/test-app/app` is a separate Symfony consumer project. Run `composer install` in that directory and configure your local database connection in the ignored `.env.dev.local`. Root tests do not start this application.

The local path lock is for repository development only and is not shipped as part of the Composer library. The example database credentials are public local test values, not production credentials. Never use them outside this isolated test environment. Set your own `APP_SECRET` in the ignored `app/.env.dev.local`, for example with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`; save only the output locally. Development values committed before release preparation remain in Git history; replace them elsewhere if they were ever reused.
