<?php

declare(strict_types=1);

namespace Sillbeam\Core\Architecture;

use Sillbeam\Core\I18n\CoreError;

/**
 * Immutable input paths, PSR-4 namespaces and exclusion patterns for architecture analysis.
 *
 * Paths are normalized without filesystem writes. Null module/Project roots select
 * conventional directories; empty lists explicitly disable those discovery areas.
 *
 * @api
 */
final readonly class DiscoveryOptions
{
    /** Normalized application source root from which relative exclusions are evaluated. */
    public string $root;

    /** @var array<string, true> */
    private array $requiredRoots;

    /** @var list<string> */
    private array $absoluteExcludes;
    /** @var list<string> */
    private array $relativeExcludes;

    /**
     * Resolved shared-module roots. An empty list disables shared-module discovery roots.
     *
     * @var list<DiscoveryRoot>
     */
    public array $moduleRoots;
    /**
     * Resolved Project roots. An empty list disables Project discovery roots.
     *
     * @var list<DiscoveryRoot>
     */
    public array $projectRoots;

    /**
     * Normalizes roots and rejects conflicting namespaces for the same path.
     *
     * @param list<DiscoveryRoot>|null $moduleRoots            explicit module roots; null selects the application root plus /Module, an empty list disables shared-module roots
     * @param list<DiscoveryRoot>|null $projectRoots           explicit Project roots; null selects the application root plus /Project, an empty list disables Project roots
     * @param list<string>             $excludes               global exclusions expressed as absolute or application-source-root-relative patterns
     * @param list<string>             $controllerPatterns     module- or Project-relative patterns for collecting controller directories
     * @param list<string>             $entityPatterns         module- or Project-relative patterns for collecting entity directories
     * @param list<DiscoveryRoot>      $applicationRoots       additional Composer path and namespace mappings used only to classify referenced application classes
     * @param list<string>             $serviceExcludes        module- or Project-relative patterns excluded from automatic service registration
     * @param string                   $root                   application source root
     * @param string                   $namespace              PSR-4 namespace prefix paired with the application source root
     * @param bool                     $requireApplicationRoot whether architecture requires the application source root
     *
     * @throws \LogicException if the same discovery path has conflicting namespace mappings
     */
    public function __construct(
        string $root,
        public string $namespace,
        ?array $moduleRoots = null,
        ?array $projectRoots = null,
        public array $excludes = [],
        public array $controllerPatterns = ['Controller', '**/Controller'],
        public array $entityPatterns = ['Entity', '**/Entity'],
        public array $serviceExcludes = ['Entity/**', '**/Entity/**', 'Dto/**', '**/Dto/**', 'Tests/**', '**/Tests/**', 'Fixtures/**', '**/Fixtures/**', 'Migrations/**', '**/Migrations/**'],
        public array $applicationRoots = [],
        private bool $requireApplicationRoot = true,
    ) {
        $root = $this->root = FilesystemPath::normalize($root);
        $absoluteExcludes = $relativeExcludes = [];
        foreach ($excludes as $pattern) {
            $pattern = str_replace('\\', '/', $pattern);
            if (str_starts_with($pattern, '/') || preg_match('/^[a-zA-Z]:\//', $pattern)) {
                $absoluteExcludes[] = $pattern;
            } else {
                $relativeExcludes[] = $pattern;
            }
        }
        $this->absoluteExcludes = $absoluteExcludes;
        $this->relativeExcludes = $relativeExcludes;
        $this->moduleRoots = $moduleRoots ?? [new DiscoveryRoot(FilesystemPath::directoryPrefix($root).'Module', $namespace.'Module\\')];
        $this->projectRoots = $projectRoots ?? [new DiscoveryRoot(FilesystemPath::directoryPrefix($root).'Project', $namespace.'Project\\')];
        $this->requiredRoots = array_fill_keys([...array_column($moduleRoots ?? [], 'path'), ...array_column($projectRoots ?? [], 'path')], true);
        $namespaces = [];
        foreach ($this->roots() as $discoveryRoot) {
            if (isset($namespaces[$discoveryRoot->path]) && $namespaces[$discoveryRoot->path] !== $discoveryRoot->namespace) {
                throw CoreError::create(\LogicException::class, 'error.discovery.conflict', ['path' => $discoveryRoot->path]);
            }
            $namespaces[$discoveryRoot->path] = $discoveryRoot->namespace;
        }
    }

    /**
     * Returns the application source root followed by module and Project roots.
     *
     * Additional applicationRoots classify referenced application types; they are not scan roots.
     *
     * @return list<DiscoveryRoot>
     */
    public function roots(): array
    {
        return [new DiscoveryRoot($this->root, $this->namespace), ...$this->moduleRoots, ...$this->projectRoots];
    }

    /** @internal Conventional module and Project directories are optional. */
    public function requiresRoot(string $path): bool
    {
        return $path === $this->root || isset($this->requiredRoots[$path]);
    }

    /** @internal Symfony's implicit application root may be absent in a Symfony-only application. */
    public function requiresArchitectureRoot(string $path): bool
    {
        return ($this->requireApplicationRoot && $path === $this->root) || isset($this->requiredRoots[$path]);
    }

    /**
     * Tests normalized absolute or application-relative paths and root-local exclusion patterns.
     */
    public function excluded(string $file): bool
    {
        $file = FilesystemPath::normalize($file);
        $prefix = FilesystemPath::directoryPrefix($this->root);
        if (PathMatcher::matches($file, $this->absoluteExcludes)
            || ($file !== $this->root && str_starts_with($file, $prefix) && PathMatcher::matches(substr($file, \strlen($prefix)), $this->relativeExcludes))) {
            return true;
        }
        foreach ([...$this->moduleRoots, ...$this->projectRoots] as $root) {
            if ($file !== $root->path && $root->contains($file) && PathMatcher::matches(substr($file, \strlen(FilesystemPath::directoryPrefix($root->path))), $root->excludes)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Derives a namespace using the longest configured containing root.
     *
     * @throws \LogicException if no configured root contains the directory
     */
    public function namespaceForDirectory(string $directory): string
    {
        $directory = FilesystemPath::normalize($directory);
        $roots = $this->roots();
        usort($roots, static fn (DiscoveryRoot $a, DiscoveryRoot $b): int => \strlen($b->path) <=> \strlen($a->path));
        foreach ($roots as $root) {
            if ($root->contains($directory)) {
                $relative = trim(substr($directory, \strlen($root->path)), '/');

                return rtrim($root->namespace.('' === $relative ? '' : str_replace('/', '\\', $relative)), '\\');
            }
        }
        throw CoreError::create(\LogicException::class, 'error.discovery.no_namespace', ['path' => $directory]);
    }
}
