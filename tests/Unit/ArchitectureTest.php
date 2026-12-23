<?php

declare(strict_types=1);

namespace Sillbeam\Core\Tests\Unit;

use App\Module\Billing\BillingModule;
use App\Module\Identity\IdentityModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sillbeam\Core\Architecture\ArchitectureCompiler;
use Sillbeam\Core\Architecture\ArchitectureDiscovery;
use Sillbeam\Core\Architecture\ArchitectureValidationException;
use Sillbeam\Core\Architecture\DiscoveryOptions;
use Sillbeam\Core\Architecture\DiscoveryResult;
use Sillbeam\Core\Module\ModuleDefinition;
use Sillbeam\Core\Project\ProjectDefinition;

final class ArchitectureTest extends TestCase
{
    #[DataProvider('invalidProjectHosts')]
    public function testProjectHostsRejectInvalidHostnameValues(mixed $host): void
    {
        $project = new ProjectDefinition('shop', TestShopProject::class, '', [], [], '/tmp/Shop', '/tmp/Shop.php', 'Test\\Shop', [], []);
        try {
            (new ArchitectureCompiler())->compile($this->discoveryResult([], [$project->class => $project]), ['projects' => ['shop' => ['hosts' => [$host]]]]);
            self::fail('The project host should have been rejected.');
        } catch (ArchitectureValidationException $error) {
            self::assertSame('project.host_invalid', $error->result->findings[0]->rule);
        }
    }

    /** @return iterable<string, array{string|int|bool}> */
    public static function invalidProjectHosts(): iterable
    {
        yield 'internal whitespace' => ['shop example.org'];
        yield 'empty label' => ['shop..example.org'];
        yield 'trailing empty label' => ['shop.example.org.'];
        yield 'query' => ['shop.example.org?typo'];
        yield 'fragment' => ['shop.example.org#typo'];
        yield 'leading hyphen' => ['-shop.example.org'];
        yield 'scheme' => ['https://shop.example.org'];
        yield 'non-text boolean' => [true];
        yield 'non-text integer' => [123];
    }

    public function testProjectHostsPreserveLiteralNumericLabelsAndNormalizeCase(): void
    {
        $project = new ProjectDefinition('shop', TestShopProject::class, '', [], [], '/tmp/Shop', '/tmp/Shop.php', 'Test\\Shop', [], []);
        $compiled = (new ArchitectureCompiler())->compile($this->discoveryResult([], [$project->class => $project]), [
            'projects' => ['shop' => ['hosts' => ['123', ' SHOP.Example.org ', 'xn--bcher-kva.example']]],
        ]);
        self::assertSame(['123', 'shop.example.org', 'xn--bcher-kva.example'], $compiled->projects[$project->class]->hosts);
    }

    public function testCompilerRejectsMalformedDependencyListsFromProgrammaticDefinitions(): void
    {
        $module = (new \ReflectionClass(ModuleDefinition::class))->newInstance('a', BillingModule::class, '', [1], true, '/tmp/A', '/tmp/A.php', 'Test\\A', [], []);

        try {
            (new ArchitectureCompiler())->compile($this->discoveryResult([$module->class => $module]), []);
            self::fail('The compiler accepted a malformed dependency list.');
        } catch (ArchitectureValidationException $error) {
            self::assertFalse($error->result->isComplete());
            self::assertSame('discovery.descriptor_metadata', $error->result->findings[0]->rule);
            self::assertSame($module->descriptorFile, $error->result->findings[0]->context['file']);
        }
    }

    public function testCompilerRejectsMalformedProjectSelectionsFromProgrammaticDefinitions(): void
    {
        $project = (new \ReflectionClass(ProjectDefinition::class))->newInstance('shop', TestShopProject::class, '', [null], [], '/tmp/Shop', '/tmp/Shop.php', 'Test\\Shop', [], []);

        try {
            (new ArchitectureCompiler())->compile($this->discoveryResult([], [$project->class => $project]), []);
            self::fail('The compiler accepted a malformed Project selection.');
        } catch (ArchitectureValidationException $error) {
            self::assertFalse($error->result->isComplete());
            self::assertSame('discovery.descriptor_metadata', $error->result->findings[0]->rule);
            self::assertSame($project->descriptorFile, $error->result->findings[0]->context['file']);
        }
    }

    public function testDiscoversParameterlessDescriptorsWithoutSymfonyServices(): void
    {
        $root = \dirname(__DIR__).'/Fixtures/Application/src';
        $result = (new ArchitectureDiscovery())->discover(new DiscoveryOptions($root, 'App\\'));

        self::assertSame('billing', $result->modules[BillingModule::class]->id);
        self::assertSame('identity', $result->modules[IdentityModule::class]->id);
        self::assertFalse($result->modules[BillingModule::class]->isPrivate());
        self::assertSame([], $result->projects);
    }

    public function testRejectsProjectDescriptorNestedInsideProject(): void
    {
        $root = \dirname(__DIR__).'/Fixtures/Invalid/NestedProject/src';

        $this->expectExceptionMessage('overlapping project');
        (new ArchitectureDiscovery())->discover(new DiscoveryOptions($root, 'InvalidNestedProject\\'));
    }

    public function testRejectsNestedModuleDescriptor(): void
    {
        $root = \dirname(__DIR__).'/Fixtures/Invalid/NestedModule/src';

        $this->expectExceptionMessage('overlapping module');
        (new ArchitectureDiscovery())->discover(new DiscoveryOptions($root, 'InvalidNestedModule\\'));
    }

    public function testApplicationModeActivatesEveryEnabledSharedModule(): void
    {
        $result = $this->discoveryResult([
            TestAModule::class => $this->module('a', TestAModule::class, [TestBModule::class]),
            TestBModule::class => $this->module('b', TestBModule::class),
        ]);
        $compiled = (new ArchitectureCompiler())->compile($result, ['modules' => [], 'projects' => []]);

        self::assertSame([TestBModule::class, TestAModule::class], $compiled->applicationModules);
        self::assertSame([], $compiled->projects);
    }

    public function testDisabledDependencyOnlyFailsWhenItsGraphIsActive(): void
    {
        $project = new ProjectDefinition('shop', TestShopProject::class, '', [], [], '/tmp/Shop', '/tmp/Shop.php', 'Test\\Shop', [], []);
        $unused = $this->module('unused', TestUnusedModule::class, [TestDisabledModule::class]);
        $result = $this->discoveryResult([
            TestUnusedModule::class => $unused,
            TestDisabledModule::class => $this->module('disabled', TestDisabledModule::class),
        ], [TestShopProject::class => $project]);

        $compiled = (new ArchitectureCompiler())->compile($result, [
            'modules' => ['disabled' => ['enabled' => false]],
            'projects' => ['shop' => ['hosts' => []]],
        ]);
        self::assertSame([], $compiled->projectModules[TestShopProject::class]);
    }

    public function testSharedModuleCannotDependOnPrivateModule(): void
    {
        $project = new ProjectDefinition('shop', TestShopProject::class, '', [], [], '/tmp/Shop', '/tmp/Shop.php', 'Test\\Shop', [], []);
        $result = $this->discoveryResult([
            TestSharedModule::class => $this->module('shared', TestSharedModule::class, [TestPrivateModule::class]),
            TestPrivateModule::class => $this->module('private', TestPrivateModule::class, project: TestShopProject::class),
        ], [TestShopProject::class => $project]);

        $this->expectExceptionMessage('cannot depend on private module');
        (new ArchitectureCompiler())->compile($result, ['modules' => [], 'projects' => ['shop' => ['hosts' => []]]]);
    }

    public function testDisabledTransitiveDependencyFailsForAnActiveProjectGraph(): void
    {
        $project = new ProjectDefinition('shop', TestShopProject::class, '', [TestAModule::class], [], '/tmp/Shop', '/tmp/Shop.php', 'Test\\Shop', [], []);
        $result = $this->discoveryResult([
            TestAModule::class => $this->module('a', TestAModule::class, [TestBModule::class]),
            TestBModule::class => $this->module('b', TestBModule::class),
        ], [TestShopProject::class => $project]);

        $this->expectExceptionMessage('requires disabled module "b"');
        (new ArchitectureCompiler())->compile($result, [
            'modules' => ['b' => ['enabled' => false]],
            'projects' => ['shop' => ['hosts' => []]],
        ]);
    }

    public function testDependencyCyclesAlwaysFail(): void
    {
        $result = $this->discoveryResult([
            TestAModule::class => $this->module('a', TestAModule::class, [TestBModule::class]),
            TestBModule::class => $this->module('b', TestBModule::class, [TestAModule::class]),
        ]);

        $this->expectExceptionMessage('Circular Sillbeam module dependency');
        (new ArchitectureCompiler())->compile($result, ['modules' => [], 'projects' => []]);
    }

    public function testProjectConfigurationWithoutDiscoveredProjectsFails(): void
    {
        $this->expectExceptionMessage('does not match a discovered project');
        (new ArchitectureCompiler())->compile($this->discoveryResult([]), ['projects' => ['missing' => ['hosts' => ['missing.test']]]]);
    }

    public function testDisabledPrivateModuleIsNotAnAutomaticActivationRoot(): void
    {
        $project = new ProjectDefinition('shop', TestShopProject::class, '', [], [], '/tmp/Shop', '/tmp/Shop.php', 'Test\\Shop', [], []);
        $result = $this->discoveryResult([
            TestPrivateModule::class => $this->module('private', TestPrivateModule::class, project: TestShopProject::class),
        ], [TestShopProject::class => $project]);
        $compiled = (new ArchitectureCompiler())->compile($result, ['modules' => ['project:shop:private' => ['enabled' => false]]]);
        self::assertSame([], $compiled->usedModules());
        self::assertFalse($compiled->modules[TestPrivateModule::class]->enabled);
    }

    public function testUnknownDeclaredDependencyFailsEvenForAnInactiveModule(): void
    {
        $result = $this->discoveryResult([
            TestAModule::class => $this->module('a', TestAModule::class, [TestBModule::class]),
        ]);
        $this->expectExceptionMessage('depends on unknown module class');
        (new ArchitectureCompiler())->compile($result, ['modules' => ['a' => ['enabled' => false]]]);
    }

    public function testProjectCannotActivateAnotherProjectsPrivateModule(): void
    {
        $shop = new ProjectDefinition('shop', TestShopProject::class, '', [TestPrivateModule::class], [], '/tmp/Shop', '/tmp/Shop.php', 'Test\\Shop', [], []);
        $other = new ProjectDefinition('other', TestOtherProject::class, '', [], [], '/tmp/Other', '/tmp/Other.php', 'Test\\Other', [], []);
        $result = $this->discoveryResult([
            TestPrivateModule::class => $this->module('private', TestPrivateModule::class, project: TestOtherProject::class),
        ], [TestShopProject::class => $shop, TestOtherProject::class => $other]);
        $this->expectExceptionMessage('Project cannot use private module');
        (new ArchitectureCompiler())->compile($result, ['projects' => ['shop' => ['hosts' => ['shop.test']], 'other' => ['hosts' => ['other.test']]]]);
    }

    /**
     * @param array<class-string, ModuleDefinition>  $modules
     * @param array<class-string, ProjectDefinition> $projects
     */
    private function discoveryResult(array $modules, array $projects = []): DiscoveryResult
    {
        return new DiscoveryResult('/tmp', 'Test\\', $modules, $projects, []);
    }

    /**
     * @param class-string       $class
     * @param list<class-string> $dependencies
     * @param class-string|null  $project
     */
    private function module(string $id, string $class, array $dependencies = [], ?string $project = null): ModuleDefinition
    {
        return new ModuleDefinition($id, $class, '', $dependencies, true, '/tmp/'.$id, '/tmp/'.$id.'.php', 'Test\\'.$id, [], [], $project);
    }
}

final class TestAModule
{
}
final class TestBModule
{
}
final class TestUnusedModule
{
}
final class TestDisabledModule
{
}
final class TestSharedModule
{
}
final class TestPrivateModule
{
}
final class TestShopProject
{
}

final class TestOtherProject
{
}
