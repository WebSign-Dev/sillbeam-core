<?php

declare(strict_types=1);

namespace Sillbeam\Core\Project;

/**
 * Immutable Project catalog entry with declared selections and its compiled module graph.
 *
 * Hosts are normalized exact hostnames; controller/entity directories describe discovery results.
 *
 * @api
 */
final readonly class ProjectDefinition
{
    /**
     * Creates a catalog snapshot without validating selections, paths or hosts.
     *
     * @param class-string       $class                 project descriptor class used as the catalog key
     * @param list<class-string> $declaredModules       descriptor classes of shared modules explicitly selected by the Project attribute
     * @param list<class-string> $modules               Active module classes in the compiled Project graph, including private modules and transitive dependencies. Empty before compilation or if no modules are active.
     * @param list<string>       $hosts                 Normalized exact hostnames in configured order. In a validated graph an empty list denotes an unrestricted single Project.
     * @param list<string>       $controllerDirectories Project-owned controller directories outside private-module directories. May be empty.
     * @param list<string>       $entityDirectories     Project-owned entity directories outside private-module directories. May be empty.
     * @param string             $id                    project ID, unique across the application in a validated catalog
     * @param string             $description           Human-readable descriptor description. May be empty.
     * @param string             $directory             normalized Project directory used as the ownership boundary
     * @param string             $descriptorFile        PHP source path of the Project descriptor
     * @param string             $namespace             project namespace without a trailing separator
     */
    public function __construct(
        public string $id,
        public string $class,
        public string $description,
        public array $declaredModules,
        public array $modules,
        public string $directory,
        public string $descriptorFile,
        public string $namespace,
        public array $hosts,
        public array $controllerDirectories,
        public array $entityDirectories = [],
    ) {
    }

    /**
     * Returns the first configured exact hostname, or null for a hostless Project.
     */
    public function canonicalHost(): ?string
    {
        return $this->hosts[0] ?? null;
    }
}
