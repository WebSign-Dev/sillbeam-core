<?php

declare(strict_types=1);

namespace Sillbeam\Core\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Sillbeam\Core\Console\Doctor\DoctorCommand;
use Sillbeam\Core\Console\Doctor\InstallationInspector;
use Sillbeam\Core\Tests\Support\SourceWorkspace;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

final class DoctorTest extends TestCase
{
    private SourceWorkspace $source;

    protected function setUp(): void
    {
        $this->source = new SourceWorkspace();
        $this->source->write('src/Kernel.php', '<?php namespace App; final class Kernel extends \Symfony\Component\HttpKernel\Kernel { use \Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait; }');
        $this->source->write('config/bundles.php', '<?php return [Sillbeam\Core\SillbeamCoreBundle::class => ["all" => true]];');
        $this->source->write('bin/console', '<?php use Sillbeam\Core\Console\Application; $app = new Application($kernel); $app->run();');
        $this->source->write('config/routes.yaml', "sillbeam:\n    resource: .\n    type: sillbeam\n");
        $this->source->write('config/services.yaml', "services:\n    App\\:\n        resource: '../src/'\n        exclude: ['../src/Module/', '../src/Project/']\n");
    }

    protected function tearDown(): void
    {
        $this->source->remove();
    }

    public function testStaticEvidenceAndReadOnlyExecution(): void
    {
        $before = $this->snapshot();
        $tester = $this->runDoctor();
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame($before, $this->snapshot());
    }

    public function testConfigurationRoleUsesItsProjectRelativePath(): void
    {
        $parent = new SourceWorkspace();
        try {
            $projectDir = $parent->directory.'/config/routes/application';
            $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/'}\n");
            (new Filesystem())->mirror($this->source->directory, $projectDir);

            $tester = new CommandTester(new DoctorCommand($projectDir, 'test'));
            self::assertSame(1, $tester->execute(['--format' => 'json']), $tester->getDisplay());
            $report = json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
            $statuses = array_column($report['checks'], 'status', 'id');
            self::assertSame('verified', $statuses['routing.import']);
            self::assertSame('verified', $statuses['discovery.configuration']);
            self::assertSame('action required', $statuses['services.imports']);
        } finally {
            $parent->remove();
        }
    }

    public function testLiteralBundleRegistrationAndWebsiteRoutingAreVerified(): void
    {
        $this->source->write('config/bundles.php', '<?php declare(strict_types=1); use Sillbeam\Core\SillbeamCoreBundle as CoreBundle; return [CoreBundle::class => ["all" => true]];');
        $this->source->write('config/routes.yaml', "controllers:\n    resource: routing.controllers\nsillbeam:\n    resource: .\n    type: sillbeam\n");
        $this->source->write('config/routes/framework.yaml', "when@test:\n    _errors:\n        resource: '@FrameworkBundle/Resources/config/routing/errors.php'\n        prefix: /_error\n");
        $tester = $this->runDoctor();
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }

    public function testExampleApplicationsAndReferenceBundleRegistrationAreVerified(): void
    {
        $inspector = new InstallationInspector();
        $apps = \dirname(__DIR__, 2).'/apps';
        foreach (['hybrid', 'modules-only', 'multi-project', 'project-only', 'single-project', 'symfony-only', 'test-app/app'] as $name) {
            $checks = array_column($inspector->inspect($apps.'/'.$name, 'dev'), 'status', 'id');
            self::assertSame('verified', $checks['bundle.registration'], $name);
        }
    }

    public function testDynamicBundleRegistrationIsNeverEvaluated(): void
    {
        $this->source->write('config/bundles.php', '<?php declare(strict_types=1); file_put_contents(__DIR__."/executed", "bad"); return [Sillbeam\Core\SillbeamCoreBundle::class => ["all" => true]];');
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
        self::assertFileDoesNotExist($this->source->directory.'/config/executed');
    }

    public function testUnknownRouteImportRemainsUnverified(): void
    {
        $this->source->write('config/routes.yaml', "controllers:\n    resource: routing.dynamic\nsillbeam: {resource: ., type: sillbeam}\n");
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
        $checks = array_column((new InstallationInspector())->inspect($this->source->directory, 'test'), 'status', 'id');
        self::assertSame('not verified', $checks['routing.import']);
    }

    public function testSelectedRouteOverlayCountsASecondSillbeamImport(): void
    {
        $this->source->write('config/routes/framework.yaml', "when@test:\n    sillbeam_duplicate: {resource: ., type: sillbeam}\n");
        $tester = $this->runDoctor();
        self::assertSame(1, $tester->getStatusCode());
        $checks = array_column((new InstallationInspector())->inspect($this->source->directory, 'test'), 'status', 'id');
        self::assertSame('action required', $checks['routing.import']);
    }

    public function testMissingAdapterHasConcreteInstructions(): void
    {
        $this->source->write('bin/console', '<?php use Symfony\Bundle\FrameworkBundle\Console\Application; $app = new Application($kernel); $app->run();');
        $tester = $this->runDoctor();
        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('use Sillbeam\\Core\\Console\\Application;', $tester->getDisplay());
        self::assertStringContainsString('existing bootstrap', $tester->getDisplay());
    }

    public function testMissingRoutesAndServiceOverlap(): void
    {
        $this->source->write('config/routes.yaml', '{}');
        $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/'}\n");
        $tester = $this->runDoctor();
        self::assertStringContainsString('config/routes.yaml', $tester->getDisplay());
        self::assertStringContainsString('bypass activation', $tester->getDisplay());
    }

    public function testDynamicConfigurationIsNeverExecuted(): void
    {
        $this->source->write('config/packages/dynamic.php', '<?php file_put_contents(__DIR__."/executed", "bad");');
        $before = $this->snapshot();
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('not verified', $tester->getDisplay());
        self::assertSame($before, $this->snapshot());
    }

    public function testAdapterDoesNotBootKernelAndSupportsHelpAndQuiet(): void
    {
        $kernel = new class('test', true) extends \Symfony\Component\HttpKernel\Kernel {
            public function registerBundles(): iterable
            {
                throw new \LogicException('Must not initialize');
            }

            public function registerContainerConfiguration(\Symfony\Component\Config\Loader\LoaderInterface $loader): void
            {
                throw new \LogicException('Must not configure');
            }
        };
        $app = new \Sillbeam\Core\Console\Application($kernel);
        $output = new \Symfony\Component\Console\Output\BufferedOutput();
        self::assertSame(2, $app->doRun(new \Symfony\Component\Console\Input\ArrayInput(['command' => 'sillbeam:doctor']), $output));
        self::assertStringContainsString('not verified', $output->fetch());
        self::assertSame(0, $app->doRun(new \Symfony\Component\Console\Input\ArrayInput(['command' => 'sillbeam:doctor', '--help' => true]), $output));
        self::assertStringContainsString('No files are written', $output->fetch());
    }

    public function testCommentsDoNotProveAdapterInDynamicCallback(): void
    {
        $this->source->write('bin/console', '<?php /* new \\Sillbeam\\Core\\Console\\Application($kernel); */ return function () { if (getenv("OTHER")) { return getOtherApplication(); } return new \\Sillbeam\\Core\\Console\\Application($kernel); };');
        self::assertSame(2, $this->runDoctor()->getStatusCode());
    }

    public function testRegularSymfonyRegistrationAndCommandDoNotWriteFilesAfterBoot(): void
    {
        $this->source->write('config/packages/framework.yaml', 'framework: {secret: doctor-test, test: true}');
        $kernel = new \Sillbeam\Core\Tests\Support\TestApplicationKernel($this->source);
        try {
            $kernel->boot();
            $app = new \Symfony\Bundle\FrameworkBundle\Console\Application($kernel);
            $command = $app->find('sillbeam:doctor');
            self::assertSame('sillbeam:doctor', $command->getName());
            $before = $this->snapshot();
            $tester = new CommandTester($command);
            self::assertSame(2, $tester->execute([]), $tester->getDisplay());
            self::assertStringContainsString('Configuration loading convention: not verified', $tester->getDisplay());
            self::assertSame($before, $this->snapshot());
        } finally {
            $kernel->shutdown();
        }
    }

    public function testMissingBundleAndAmbiguousServiceGlob(): void
    {
        $this->source->write('config/bundles.php', '<?php return [];');
        self::assertSame(1, $this->runDoctor()->getStatusCode());
        $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/*'}\n");
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('Service imports: not verified', $tester->getDisplay());
    }

    public function testUnresolvedImportsAndDiscoveryParametersRequireManualReview(): void
    {
        $this->source->write('config/packages/sillbeam.yaml', "sillbeam:\n    discovery: {root: '%custom_root%'}\n");
        self::assertSame(2, $this->runDoctor()->getStatusCode());
        $this->source->write('config/packages/sillbeam.yaml', "imports: [{resource: external.yaml}]\n");
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('Discovery configuration: not verified', $tester->getDisplay());
    }

    public function testSelectedEnvironmentCanDisableBundle(): void
    {
        $this->source->write('config/bundles.php', '<?php return [Sillbeam\\Core\\SillbeamCoreBundle::class => ["all" => true, "test" => false]];');
        $tester = $this->runDoctor();
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Bundle registration: action required', $tester->getDisplay());
    }

    public function testConsoleAssignmentDoesNotProveExecutedApplication(): void
    {
        $this->source->write('bin/console', '<?php $app = new \\Sillbeam\\Core\\Console\\Application($kernel); $app = getOtherApplication(); $app->run();');
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
    }

    public function testUnloadedFilesAndOtherEnvironmentsCannotAffectEvidence(): void
    {
        $this->source->write('config/services_prod.yaml', "services:\n    App\\: {resource: '../src/'}\n");
        $this->source->write('config/unused.yaml', "services:\n    App\\: {resource: '../src/'}\n");
        $this->source->write('config/packages/prod/dynamic.php', '<?php throw new \\Exception();');
        $this->source->write('config/routes/unused/deep.yaml', "bogus: {resource: external.yaml}\n");
        $tester = $this->runDoctor();
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }

    public function testRealBinConsoleWorksWithInvalidArchitectureWithoutWrites(): void
    {
        $kernelClass = $this->source->php('src/Kernel.php', <<<'PHP'
final class Kernel extends \Symfony\Component\HttpKernel\Kernel {
    public function getProjectDir(): string { return \dirname(__DIR__); }
    public function registerBundles(): iterable { throw new \LogicException('Boot forbidden'); }
    public function registerContainerConfiguration(\Symfony\Component\Config\Loader\LoaderInterface $loader): void { throw new \LogicException('Configuration execution forbidden'); }
}
PHP);
        $this->source->php('src/Module/Broken/BrokenModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule(dependencies: [\\Missing\\Module::class])] final class BrokenModule {}');
        $autoload = var_export(\dirname(__DIR__, 2).'/vendor/autoload.php', true);
        $this->source->write('bin/console', '<?php require '.$autoload.'; require \dirname(__DIR__)."/src/Kernel.php"; $app = new \\Sillbeam\\Core\\Console\\Application(new \\'.$kernelClass.'("test", true)); $app->run();');
        $before = $this->snapshot();
        foreach ([['sillbeam:doctor', '--no-ansi'], ['sillbeam:doctor', '--help'], ['sillbeam:doctor', '--quiet']] as $arguments) {
            $process = proc_open([\PHP_BINARY, $this->source->directory.'/bin/console', ...$arguments], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($process);
            self::assertSame('', $error);
            self::assertSame(\in_array('--help', $arguments, true) ? 0 : 2, $code, $output);
            if (\in_array('--quiet', $arguments, true)) {
                self::assertSame('', $output);
            } else {
                self::assertStringContainsString(\in_array('--help', $arguments, true) ? 'Usage:' : 'not verified', $output);
            }
        }
        self::assertSame($before, $this->snapshot());
    }

    public function testFilesystemRootResourceCannotClaimSafeImports(): void
    {
        $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '/'}\n");
        self::assertSame(1, $this->runDoctor()->getStatusCode());
    }

    public function testDiscoveryConfiguredInServicesFileUsesCustomRoots(): void
    {
        $this->source->write('src/Custom/placeholder', '');
        $this->source->write('config/services.yaml', "sillbeam:\n    discovery:\n        modules: [{path: '%kernel.project_dir%/src/Custom'}]\nservices:\n    App\\:\n        resource: '../src/'\n        exclude: ['../src/Module/', '../src/Project/']\n");
        $tester = $this->runDoctor();
        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    }

    public function testRuntimeBootstrapResolvesReturnedApplicationOnly(): void
    {
        $cases = [
            ['use Sillbeam\\Core\\Console\\Application;', 'return new Application($kernel);', 0],
            ['use Sillbeam\\Core\\Console\\Application as Cli;', 'return new Cli($kernel);', 0],
            ['', 'return new \\Sillbeam\\Core\\Console\\Application($kernel);', 0],
            ['use Symfony\\Bundle\\FrameworkBundle\\Console\\Application;', 'return new Application($kernel);', 1],
            ['use Symfony\\Bundle\\FrameworkBundle\\Console\\Application as Cli;', 'return new Cli($kernel);', 1],
            ['', 'return new \\Symfony\\Bundle\\FrameworkBundle\\Console\\Application($kernel);', 1],
            ['use Sillbeam\\Core\\Console\\Application;', '$app = new Application($kernel); return $app;', 0],
            ['use Sillbeam\\Core\\Console\\Application;', '$app = new Application($kernel); $app = new \\Symfony\\Bundle\\FrameworkBundle\\Console\\Application($kernel); return $app;', 1],
            ['use Sillbeam\\Core\\Console\\Application;', '$app = new Application($kernel); $app = getOtherApplication(); return $app;', 2],
            ['use Sillbeam\\Core\\Console\\Application;', '$unused = new Application($kernel); return getOtherApplication();', 2],
            ['use Sillbeam\\Core\\Console\\Application;', '$app = new Application($kernel); $unused = new Other($app = new \\Symfony\\Bundle\\FrameworkBundle\\Console\\Application($kernel)); return $app;', 2],
            ['use Sillbeam\\Core\\Console\\Application;', '$app = new Application($kernel); $unused = new Other($app); return $app;', 2],
            ['use Sillbeam\\Core\\Console\\Application;', '/* return new Application($kernel); */ return getOtherApplication();', 2],
            ['use Sillbeam\\Core\\Console\\Application;', 'if ($context["OTHER"]) { return getOtherApplication(); } return new Application($kernel);', 2],
        ];
        foreach ($cases as [$imports, $body, $exit]) {
            $this->source->write('bin/console', "#!/usr/bin/env php\n<?php ".$imports.' if (!is_dir(dirname(__DIR__)."/vendor")) { throw new LogicException("Dependencies missing"); } if (!is_file(dirname(__DIR__)."/vendor/autoload_runtime.php")) { throw new LogicException("Runtime missing"); } require_once dirname(__DIR__)."/vendor/autoload_runtime.php"; return function (array $context) { $kernel = new App\\Kernel($context["APP_ENV"], (bool) $context["APP_DEBUG"]); '.$body.' };');
            $before = $this->snapshot();
            $tester = $this->runDoctor();
            self::assertSame($exit, $tester->getStatusCode(), $tester->getDisplay().$body);
            self::assertSame($before, $this->snapshot());
            if (1 === $exit) {
                self::assertStringContainsString('Console adapter: action required', $tester->getDisplay());
                self::assertStringContainsString('bin/console', $tester->getDisplay());
                self::assertStringContainsString('use Sillbeam\\Core\\Console\\Application;', $tester->getDisplay());
                self::assertStringContainsString('existing bootstrap', $tester->getDisplay());
                self::assertStringContainsString('and Kernel', $tester->getDisplay());
            }
        }
    }

    public function testRuntimeGuardCannotHideAnotherApplication(): void
    {
        $this->source->write('bin/console', '<?php if (getenv("OTHER")) { return new \\Symfony\\Bundle\\FrameworkBundle\\Console\\Application($kernel); } return function (array $context) { return new \\Sillbeam\\Core\\Console\\Application($kernel); };');
        self::assertSame(2, $this->runDoctor()->getStatusCode());
    }

    public function testStandardAndCustomKernelConventions(): void
    {
        $cases = [
            ['\\Symfony\\Component\\HttpKernel\\Kernel', 'use \\Symfony\\Bundle\\FrameworkBundle\\Kernel\\MicroKernelTrait;', 0],
            ['\\Symfony\\Component\\HttpKernel\\Kernel', 'use \\Symfony\\Bundle\\FrameworkBundle\\Kernel\\MicroKernelTrait; private function getAllowedEnvs(): array { return ["prod", "dev", "test"]; }', 0],
            ['\\Sillbeam\\Core\\Kernel\\SillbeamKernel', '', 0],
            ['\\Symfony\\Component\\HttpKernel\\Kernel', 'use \\Symfony\\Bundle\\FrameworkBundle\\Kernel\\MicroKernelTrait; private function getAllowedEnvs(): array { return loadEnvs(); }', 2],
            ['\\Symfony\\Component\\HttpKernel\\Kernel', 'use \\Symfony\\Bundle\\FrameworkBundle\\Kernel\\MicroKernelTrait; protected function configureContainer($container): void {}', 2],
            ['\\Sillbeam\\Core\\Kernel\\SillbeamKernel', 'protected function configureRoutes($routes): void {}', 2],
            ['\\App\\CustomKernel', '', 2],
        ];
        foreach ($cases as [$base, $body, $exit]) {
            $this->source->write('src/Kernel.php', '<?php namespace App; final class Kernel extends '.$base.' { '.$body.' }');
            $tester = $this->runDoctor();
            self::assertSame($exit, $tester->getStatusCode(), $tester->getDisplay().$body);
            if (2 === $exit) {
                self::assertStringContainsString('Discovery configuration: not verified', $tester->getDisplay());
                self::assertStringContainsString('Service imports: not verified', $tester->getDisplay());
            }
        }
    }

    public function testRoutingUncertaintyCannotHideServiceConflict(): void
    {
        $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/'}\n");
        foreach ([
            "when@test:\n    custom: {resource: external.yaml}\n",
            "custom: {resource: external.yaml}\n",
            "broken: [\n",
        ] as $routing) {
            $this->source->write('config/routes/framework.yaml', $routing);
            $tester = $this->runDoctor();
            self::assertSame(2, $tester->getStatusCode());
            self::assertStringContainsString('Route import: not verified', $tester->getDisplay());
            self::assertStringContainsString('Discovery configuration: verified', $tester->getDisplay());
            self::assertStringContainsString('Service imports: action required', $tester->getDisplay());
            self::assertStringContainsString('config/services.yaml: App\\', $tester->getDisplay());
            self::assertStringContainsString('Exclude complete module', $tester->getDisplay());
        }
    }

    public function testServiceConflictAndUnknownServiceDetailsAreBothVisible(): void
    {
        $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/'}\n    Other\\: {resource: '%unknown%'}\n");
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('Service imports: action required', $tester->getDisplay());
        self::assertStringContainsString('Service imports: not verified', $tester->getDisplay());
        self::assertStringContainsString('config/services.yaml: App\\', $tester->getDisplay());
    }

    public function testContainerImportsMayAlsoChangeDiscovery(): void
    {
        $this->source->write('config/services.yaml', "imports: [{resource: dynamic.php}]\nservices:\n    App\\: {resource: '../src/'}\n");
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('Discovery configuration: not verified', $tester->getDisplay());
        self::assertStringContainsString('Service imports: not verified', $tester->getDisplay());
        self::assertStringNotContainsString('Service imports: action required', $tester->getDisplay());
    }

    public function testDuplicateServiceIdsRequireOverrideReview(): void
    {
        $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/'}\n");
        $this->source->write('config/services_test.yaml', "services:\n    App\\: {resource: '../src/', exclude: ['../src/Module/', '../src/Project/']}\n");
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
        self::assertStringNotContainsString('Service imports: action required', $tester->getDisplay());
    }

    public function testUnknownExclusionCannotProveServiceConflict(): void
    {
        $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/', exclude: '%custom_exclude%'}\n");
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode());
        self::assertStringNotContainsString('Service imports: action required', $tester->getDisplay());
    }

    #[Group('doctor-paths')]
    public function testConventionalBraceExclusionsCanBeVerifiedWithoutExistingModuleDirectories(): void
    {
        $this->source->write('config/services.yaml', "services:\n    App\\:\n        resource: '../src/'\n        exclude: '../src/{DependencyInjection,Entity,Kernel.php,Module,Project}'\n");
        $before = $this->snapshot();
        $tester = $this->runDoctor();
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Service imports: verified', $tester->getDisplay());
        self::assertSame($before, $this->snapshot());
    }

    public function testBraceExclusionsDoNotHideMissingAreaAndExplainRepair(): void
    {
        $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/', exclude: '../src/{Entity,Kernel.php,Module}'}\n");
        $tester = $this->runDoctor();
        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('config/services.yaml: App\\', $tester->getDisplay());
        self::assertStringContainsString('%kernel.project_dir%/src/Project/', $tester->getDisplay());
        self::assertStringContainsString('existing exclude', $tester->getDisplay());
        self::assertStringContainsString('Preserve', $tester->getDisplay());
    }

    public function testUnsupportedExclusionPatternsRemainUnverified(): void
    {
        foreach (['../src/{Module,Project}/**', '../src/{Module,{Project,Entity}}', '../src/{Module,}', '../src/{Module}', '%custom_exclude%', '../src/Mod*', '../src/{Module,Project', '../src/{Module,Project}/[A-Z]'] as $exclude) {
            $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/', exclude: '".$exclude."'}\n");
            $before = $this->snapshot();
            $tester = $this->runDoctor();
            self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
            self::assertStringContainsString('Service imports: not verified', $tester->getDisplay());
            self::assertStringNotContainsString('Service imports: action required', $tester->getDisplay());
            self::assertSame($before, $this->snapshot());
        }
    }

    public function testCharacterClassServiceResourcesRemainUnverified(): void
    {
        $this->source->write('config/services.yaml', "services:\n    App\\: {resource: '../src/[MP]odule'}\n");
        $tester = $this->runDoctor();
        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Service imports: not verified', $tester->getDisplay());
    }

    public function testDuplicateSillbeamImportsReportBothFilesAndCanBeRepairedManually(): void
    {
        $this->source->write('config/routes/sillbeam.yaml', "sillbeam_modules: {resource: ., type: sillbeam}\n");
        $before = $this->snapshot();
        $tester = $this->runDoctor();
        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('exactly one', $tester->getDisplay());
        self::assertStringContainsString('config/routes.yaml', $tester->getDisplay());
        self::assertStringContainsString('config/routes/sillbeam.yaml', $tester->getDisplay());
        self::assertSame($before, $this->snapshot());
        $this->source->write('config/routes.yaml', '{}');
        self::assertSame(0, $this->runDoctor()->getStatusCode());
    }

    public function testInstallationProblemsHaveExplicitManualRepairSteps(): void
    {
        $this->source->write('config/bundles.php', '<?php return [];');
        $this->source->write('config/routes.yaml', '{}');
        $this->source->write('bin/console', '<?php use Symfony\\Bundle\\FrameworkBundle\\Console\\Application; $app = new Application($kernel); $app->run();');
        $before = $this->snapshot();
        $tester = $this->runDoctor();
        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        foreach (["['all' => true]", 'existing bundle', 'config/routes/sillbeam.yaml', 'resource: .', 'type: sillbeam', 'exactly one', 'use Sillbeam\\Core\\Console\\Application;', 'existing bootstrap', 'php bin/console sillbeam:doctor'] as $instruction) {
            self::assertStringContainsString($instruction, $tester->getDisplay());
        }
        self::assertSame($before, $this->snapshot());
        $this->source->write('config/bundles.php', '<?php return [Sillbeam\\Core\\SillbeamCoreBundle::class => ["all" => true]];');
        $this->source->write('bin/console', '<?php use Sillbeam\\Core\\Console\\Application; $app = new Application($kernel); $app->run();');
        $this->source->write('config/routes/sillbeam.yaml', "sillbeam: {resource: ., type: sillbeam}\n");
        $repaired = $this->snapshot();
        self::assertSame(0, $this->runDoctor()->getStatusCode());
        self::assertSame($repaired, $this->snapshot());
    }

    #[Group('doctor-paths')]
    public function testCustomRootOverlapNamesTheConfiguredExclusion(): void
    {
        $this->source->write('features/.gitkeep', '');
        $this->source->write('config/packages/sillbeam.yaml', "sillbeam:\n    discovery:\n        modules: [{path: '%kernel.project_dir%/features', namespace: 'Features\\'}]\n");
        $this->source->write('config/services.yaml', "services:\n    Features\\: {resource: '../features/'}\n");
        foreach ([$this->source->directory, $this->source->directory.'/src/..'] as $projectDir) {
            $tester = new CommandTester(new DoctorCommand($projectDir, 'test'));
            self::assertSame(1, $tester->execute([]), $tester->getDisplay());
            self::assertStringContainsString('%kernel.project_dir%/features/', $tester->getDisplay());
            self::assertStringNotContainsString('%kernel.project_dir%/src/Module/', $tester->getDisplay());
        }
    }

    #[Group('doctor-paths')]
    public function testAbsoluteServiceImportRequiresAnExclusionOfTheCustomDiscoveryRoot(): void
    {
        $this->source->write('features/Module/.gitkeep', '');
        $this->source->write('features/Other/.gitkeep', '');
        $features = realpath($this->source->directory.'/features');
        self::assertIsString($features);
        if ('Windows' === \PHP_OS_FAMILY) {
            self::assertMatchesRegularExpression('~^[A-Za-z]:/~', str_replace('\\', '/', $features));
        }
        $this->source->write('config/packages/sillbeam.yaml', "sillbeam:\n    discovery:\n        modules: [{path: '%kernel.project_dir%/features/Module', namespace: 'Features\\Module\\'}]\n");

        foreach (['Other' => 1, 'Module' => 0] as $excludedDirectory => $expectedExit) {
            $exclude = realpath($features.'/'.$excludedDirectory);
            self::assertIsString($exclude);
            $this->source->write('config/services.yaml', Yaml::dump([
                'services' => ['Features\\' => ['resource' => $features, 'exclude' => [$exclude]]],
            ]));

            $tester = new CommandTester(new DoctorCommand($this->source->directory, 'test'));
            self::assertSame($expectedExit, $tester->execute(['--format' => 'json']), $tester->getDisplay());
            $report = json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
            self::assertSame($expectedExit, $report['exit_code']);
            $check = array_column($report['checks'], null, 'id')['services.imports'];
            if (1 === $expectedExit) {
                self::assertSame('action required', $check['status']);
                self::assertStringContainsString('config/services.yaml: Features\\', $check['detail']);
                self::assertStringContainsString('%kernel.project_dir%/features/Module/', $check['detail']);
            } else {
                self::assertSame('verified', $check['status']);
                self::assertSame('', $check['detail']);
            }
        }
    }

    private function runDoctor(): CommandTester
    {
        $tester = new CommandTester(new DoctorCommand($this->source->directory, 'test'));
        $tester->execute([]);

        return $tester;
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->source->directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) {
                $hash = hash_file('sha256', $file->getPathname());
                self::assertIsString($hash);
                $files[$file->getPathname()] = $hash;
            }
        }
        ksort($files);

        return $files;
    }
}
