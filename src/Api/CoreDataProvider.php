<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

use Sillbeam\Core\Architecture\ArchitectureAnalysisResult;
use Sillbeam\Core\Architecture\ArchitectureAnalyzer;
use Sillbeam\Core\Architecture\ArchitectureDiscovery;
use Sillbeam\Core\Architecture\PersistentSourceIndex;
use Sillbeam\Core\Architecture\SourceInspector;
use Sillbeam\Core\Architecture\SourceInventoryEvidence;

/**
 * Collects a document from a single run of Core's existing analyzer.
 *
 * @api
 */
final readonly class CoreDataProvider implements CoreDataProviderInterface
{
    /**
     * Configures collection for one application without resolving it or running analysis.
     *
     * @param CoreDataConfiguration|\Closure(): CoreDataConfiguration $configuration resolved input or a callback used when collecting or inspecting sources
     * @param string|\Closure(): string|null                          $projectDir    Optional early application directory for Analysis evidence. Null uses the resolved configuration when available.
     * @param string                                                  $environment   application environment used for Analysis Doctor checks
     * @param string|null                                             $kernelFile    optional kernel source path for Analysis evidence and Doctor
     */
    public function __construct(
        private CoreDataConfiguration|\Closure $configuration,
        private string|\Closure|null $projectDir = null,
        private string $environment = 'prod',
        private ?string $kernelFile = null,
    ) {
    }

    /**
     * Lists the profiles supported by the installed provider.
     *
     * @return list<CoreDataProfile>
     */
    public static function supportedProfiles(): array
    {
        return CoreDataProfile::cases();
    }

    public function collect(CoreDataRequest $request): CoreDataDocument
    {
        $analysis = CoreDataProfile::Analysis === $request->profile;
        $inventory = $analysis ? new SourceInventoryEvidence() : null;
        $projectDir = null;
        $inputs = null;
        $input = null;
        $started = null;
        $failure = null;
        try {
            if ($analysis) {
                $projectDir = $this->projectDir instanceof \Closure ? ($this->projectDir)() : $this->projectDir;
                $projectDir ??= $this->configuration instanceof CoreDataConfiguration ? $this->configuration->projectDir : null;
                $inputs = null === $projectDir ? null : new SnapshotInputs($projectDir, $this->kernelFile);
            }
            $input = $this->resolveConfiguration();
            if ($analysis && null === $inputs) {
                $inputs = new SnapshotInputs($input->projectDir, $this->kernelFile);
            }
            $started = hrtime(true);
            $result = (new ArchitectureAnalyzer(new SourceInspector(inventory: $inventory, persistent: new PersistentSourceIndex($input->projectDir))))->analyze($input->options, $input->config);
        } catch (\Throwable $error) {
            $failure = $error::class;
            $result = new ArchitectureAnalysisResult();
        }
        $duration = null === $started ? 0 : (int) ((hrtime(true) - $started) / 1_000_000);
        $analyzedAt = gmdate('Y-m-d\TH:i:s\Z');

        $projectDir ??= $input?->projectDir;

        return (new CoreDataAssembler($request, $projectDir))->assemble($result, $input, $duration, $analyzedAt, $failure, $inventory, $inputs, $this->environment, $this->kernelFile);
    }

    /**
     * Inspects PHP source inventory without running architecture rules or evaluating descriptor attributes.
     *
     * @return array{data: CoreDataObject, status: string, errors: list<array{code: string, path: ?string}>}
     */
    public function inspectSources(): array
    {
        $evidence = new SourceInventoryEvidence();
        try {
            $input = $this->resolveConfiguration();
        } catch (\Throwable) {
            return (new SourceInventory(static fn (string $path): ?string => null))->project(null, null, $evidence);
        }
        $inspector = new SourceInspector(inventory: $evidence, inventoryOnly: true, persistent: new PersistentSourceIndex($input->projectDir));
        $discovery = null;
        try {
            $discovery = (new ArchitectureDiscovery($inspector))->discover($input->options);
        } catch (\Throwable) {
            $evidence->failures[$input->options->root] = 'inventory.discovery';
        }
        foreach ($evidence->changed() as $path) {
            $evidence->failures[$path] = 'export.input_changed';
        }

        return (new SourceInventory((new SnapshotPaths($input->projectDir))->relative(...)))
            ->project($input->options, $discovery, $evidence);
    }

    private function resolveConfiguration(): CoreDataConfiguration
    {
        return $this->configuration instanceof \Closure ? ($this->configuration)() : $this->configuration;
    }
}
