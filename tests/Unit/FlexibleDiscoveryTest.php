<?php

declare(strict_types=1);

namespace Sillbeam\Core\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sillbeam\Core\Architecture\ArchitectureAnalyzer;
use Sillbeam\Core\Architecture\ArchitectureDiscovery;
use Sillbeam\Core\Architecture\ArchitectureReport;
use Sillbeam\Core\Architecture\DiscoveryOptions;
use Sillbeam\Core\Architecture\DiscoveryOptionsResolver;
use Sillbeam\Core\Architecture\DiscoveryRoot;
use Sillbeam\Core\Tests\Support\SourceWorkspace;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class FlexibleDiscoveryTest extends TestCase
{
    private SourceWorkspace $source;

    protected function setUp(): void
    {
        $this->source = new SourceWorkspace();
    }

    protected function tearDown(): void
    {
        $this->source->remove();
    }

    /** @param array<string, mixed> $config */
    private function discover(array $config = []): \Sillbeam\Core\Architecture\DiscoveryResult
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', $this->source->directory);

        return (new ArchitectureDiscovery())->discover((new DiscoveryOptionsResolver())->resolve($container, [$config]));
    }

    public function testAttributeDescriptorsHaveNoRequiredFilenameSuffix(): void
    {
        $module = $this->source->php('src/Module/Billing/Billing.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule(id: "billing")] final class Billing {}');
        self::assertArrayHasKey($module, $this->discover()->modules);
    }

    public function testOrdinaryModuleInterfaceDoesNotBecomeADescriptor(): void
    {
        $this->source->php('src/Contract/Module.php', 'interface Module {}');
        self::assertSame([], $this->discover()->modules);
    }

    public function testExcludedDefaultRootsAreNotScannedAgain(): void
    {
        $this->source->php('src/Module/Hidden/HiddenModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class HiddenModule {}');
        $this->source->php('src/Project/Hidden/HiddenProject.php', '#[\\Sillbeam\\Core\\Project\\Attribute\\SillbeamProject] final class HiddenProject {}');
        $result = $this->discover(['discovery' => ['excludes' => ['Module', 'Project']]]);
        self::assertSame([], $result->modules);
        self::assertSame([], $result->projects);
    }

    public function testNestedRootCannotReenterAnExcludedAncestor(): void
    {
        $this->source->php('src/Module/Hidden/HiddenModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class HiddenModule {}');
        $result = $this->discover(['discovery' => [
            'excludes' => ['Module'],
            'modules' => [['path' => 'src/Module/Hidden']],
        ]]);
        self::assertSame([], $result->modules);
    }

    public function testExcludedRootDoesNotParseMalformedSource(): void
    {
        $this->source->write('src/Module/Hidden/Broken.php', '<?php this is invalid PHP');
        self::assertSame([], $this->discover(['discovery' => ['excludes' => ['Module']]])->modules);
    }

    public function testRelativeExclusionsDoNotApplyAboveDiscoveryBoundaries(): void
    {
        $module = $this->source->php('src/Module/Hello/HelloModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class HelloModule {}');
        $ancestor = basename(\dirname($this->source->directory));
        $this->source->write('src/'.$ancestor.'/Broken.php', '<?php this is invalid PHP');
        self::assertArrayHasKey($module, $this->discover(['discovery' => ['excludes' => [$ancestor]]])->modules);
    }

    /**
     * @param list<string> $excludes
     * @param list<string> $moduleIds
     */
    #[DataProvider('globalExclusions')]
    public function testGlobalExclusionsRespectTheSourceRoot(array $excludes, array $moduleIds): void
    {
        $fixtureRoot = \dirname(__DIR__).'/Fixtures/Application/src';
        $this->source->php('src/Module/Billing/BillingModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule(id: "billing")] final class BillingModule {}');
        $this->source->php('src/Module/Identity/IdentityModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule(id: "identity")] final class IdentityModule {}');

        foreach ([$fixtureRoot => 'App\\', $this->source->directory.'/src' => $this->source->namespace.'\\'] as $root => $namespace) {
            $report = ArchitectureReport::fromAnalysis((new ArchitectureAnalyzer())->analyze(
                new DiscoveryOptions($root, $namespace, excludes: $excludes),
            ));

            self::assertSame($moduleIds, array_column($report->data['modules'], 'id'), $root);
            self::assertTrue($report->data['valid']);
            self::assertTrue($report->data['complete']);
            self::assertSame(0, $report->exitCode());
        }
    }

    /** @return iterable<string, array{list<string>, list<string>}> */
    public static function globalExclusions(): iterable
    {
        yield 'no exclusion' => [[], ['billing', 'identity']];
        yield 'unmatched directory' => [['**/Missing/**'], ['billing', 'identity']];
        yield 'source-relative directory' => [['Module/Billing/**'], ['identity']];
        yield 'recursive parent Fixtures' => [['**/Fixtures/**'], ['billing', 'identity']];
        yield 'recursive parent Application' => [['**/Application/**'], ['billing', 'identity']];
        yield 'absolute pattern unrelated to this root' => [['/Module/Billing/**'], ['billing', 'identity']];
    }

    public function testAbsoluteAndRealNestedExclusionsApplyToOverlappingRoots(): void
    {
        $root = $this->source->directory.'/src';
        $namespace = $this->source->namespace.'\\';
        $this->source->php('src/Module/Billing/BillingModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule] final class BillingModule {}');
        $this->source->php('src/Module/Fixtures/FixtureModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule] final class FixtureModule {}');
        $identity = $this->source->php('src/Module/Identity/IdentityModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule] final class IdentityModule {}');
        $discovery = (new ArchitectureDiscovery())->discover(new DiscoveryOptions(
            $root,
            $namespace,
            moduleRoots: [new DiscoveryRoot($root.'/Module', $namespace.'Module\\'), new DiscoveryRoot($root.'/Module/Fixtures', $namespace.'Module\\Fixtures\\')],
            excludes: [$root.'/Module/Bill*/**', '**/Fixtures/**'],
        ));

        self::assertSame([$identity], array_keys($discovery->modules));
    }

    public function testLocalWildcardCannotHideAMissingRequiredDiscoveryRoot(): void
    {
        $options = new DiscoveryOptions(
            $this->source->directory.'/src',
            $this->source->namespace.'\\',
            moduleRoots: [new DiscoveryRoot($this->source->directory.'/missing', $this->source->namespace.'\\Module\\', ['*'])],
        );
        $report = ArchitectureReport::fromAnalysis((new ArchitectureAnalyzer())->analyze($options));

        self::assertSame(2, $report->exitCode());
        self::assertSame('source.read', $report->data['findings'][0]['rule']);
    }

    public function testDescriptorCannotDeclareBothModuleAndProjectOwnership(): void
    {
        $this->source->php('src/Project/Shop/Shop.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] #[\\Sillbeam\\Core\\Project\\Attribute\\SillbeamProject] final class Shop {}');
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Multiple Sillbeam descriptor attributes');
        $this->discover();
    }

    public function testDescriptorAttributesFollowPhpCaseInsensitiveClassNames(): void
    {
        // Composer's filesystem lookup is case sensitive; PHP resolves loaded classes case insensitively.
        class_exists(\Sillbeam\Core\Module\Attribute\SillbeamModule::class);
        class_exists(\Sillbeam\Core\Project\Attribute\SillbeamProject::class);
        $module = $this->source->php('src/Module/Hello/Hello.php', '#[\\sillbeam\\core\\module\\attribute\\sillbeammodule(id: "hello")] final class Hello {}');
        $project = $this->source->php('src/Project/Shop/Shop.php', '#[\\sillbeam\\core\\project\\attribute\\sillbeamproject(id: "shop")] final class Shop {}');
        $discovery = $this->discover();
        self::assertArrayHasKey($module, $discovery->modules);
        self::assertArrayHasKey($project, $discovery->projects);
    }

    public function testOrphanPrivateModuleFailsInsteadOfBecomingShared(): void
    {
        $this->source->php('src/Project/Orphan/Module/Secret/SecretModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class SecretModule {}');
        $this->expectExceptionMessage('owning project');
        $this->discover();
    }

    public function testDuplicateModuleAreasAreRejected(): void
    {
        $this->source->php('src/Module/A/AModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class AModule {}');
        $this->source->php('src/Module/A/BModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class BModule {}');
        $this->expectExceptionMessage('overlapping module');
        $this->discover();
    }

    public function testMultipleRootsExcludesAndAlternativeIntegrationDirectories(): void
    {
        $billing = $this->source->php('src/Domain/Billing/BillingModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class BillingModule {}');
        $shipping = $this->source->php('src/Business/Shipping/ShippingModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class ShippingModule {}');
        $this->source->php('src/Domain/Ignored/IgnoredModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class IgnoredModule {}');
        $this->source->php('src/Domain/Billing/Http/Endpoint.php', 'final class Endpoint {}');
        $this->source->php('src/Domain/Billing/Model/Record.php', 'final class Record {}');
        $result = $this->discover([
            'discovery' => ['modules' => [
                ['path' => 'src/Domain', 'excludes' => ['Ignored/**']],
                ['path' => 'src/Business'],
            ]],
            'integrations' => ['controllers' => ['Http'], 'entities' => ['Model']],
        ]);
        self::assertCount(2, $result->modules);
        self::assertArrayHasKey($shipping, $result->modules);
        self::assertSame([$this->source->directory.'/src/Domain/Billing/Http'], $result->modules[$billing]->controllerDirectories);
        self::assertSame([$this->source->directory.'/src/Domain/Billing/Model'], $result->modules[$billing]->entityDirectories);
    }

    public function testDescriptorsOutsideConfiguredBoundariesFail(): void
    {
        $this->source->php('src/Domain/Billing/BillingModule.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class BillingModule {}');
        $this->expectExceptionMessage('outside the allowed');
        $this->discover();
    }

    public function testConflictingNamespacesForIdenticalRootsFailDeterministically(): void
    {
        $this->source->php('src/Domain/Billing/Billing.php', '#[\\Sillbeam\\Core\\Module\\Attribute\\SillbeamModule] final class Billing {}');
        $this->expectExceptionMessage('Conflicting discovery namespaces');
        $this->discover(['discovery' => ['modules' => [
            ['path' => 'src/Domain', 'namespace' => $this->source->namespace.'\\Domain'],
            ['path' => 'src/Domain', 'namespace' => 'Other\\Domain'],
        ]]]);
    }

    public function testProjectCannotBeNestedInsideAModuleArea(): void
    {
        $this->source->php('src/Module/Shared/SharedModule.php', '#[\Sillbeam\Core\Module\Attribute\SillbeamModule] final class SharedModule {}');
        $this->source->php('src/Module/Shared/Projects/Shop/ShopProject.php', '#[\Sillbeam\Core\Project\Attribute\SillbeamProject] final class ShopProject {}');
        $this->expectExceptionMessage('Project cannot be inside module area');
        $this->discover(['discovery' => ['projects' => [['path' => 'src/Module/Shared/Projects']]]]);
    }
}
