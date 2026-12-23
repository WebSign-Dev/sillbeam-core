<?php

declare(strict_types=1);

namespace Sillbeam\Core\Module;

/**
 * Immutable module catalog entry with declared dependencies and observed source evidence.
 *
 * Enabled modules are not necessarily active: registry graph membership determines activity.
 * Observed dependencies never activate modules or replace explicit dependency declarations.
 *
 * @api
 */
final readonly class ModuleDefinition
{
    /**
     * Creates a catalog snapshot; does not validate or activate dependencies.
     *
     * @param class-string                                                              $class                 module descriptor class used as the registry key
     * @param list<class-string>                                                        $dependencies          Direct module dependencies declared by descriptor class. Transitive activation is compiled separately.
     * @param list<string>                                                              $entityDirectories     Normalized entity directories discovered inside the module. May be empty.
     * @param list<string>                                                              $controllerDirectories Normalized controller directories discovered inside the module. May be empty.
     * @param list<class-string>                                                        $observedDependencies  Unique target module classes from static source references. An empty list supplies no observed targets.
     * @param list<array{module: class-string, class: string, file: string, line: int}> $dependencyReferences  evidence for observed module references, with target module and class, source file and one-based source line
     * @param list<string>                                                              $activationReasons     recorded reasons for graph membership, such as application use, Project selection or dependency
     * @param string                                                                    $id                    module ID scoped to the shared catalog or owning Project
     * @param string                                                                    $description           Human-readable descriptor description. May be empty.
     * @param bool                                                                      $enabled               Configured availability. An enabled module may still be inactive.
     * @param string                                                                    $directory             normalized module directory used as the ownership boundary
     * @param string                                                                    $descriptorFile        PHP source path of the module descriptor
     * @param string                                                                    $namespace             module namespace without a trailing separator
     * @param class-string|null                                                         $projectClass          owning Project's descriptor class, or null for a shared module
     */
    public function __construct(
        public string $id,
        public string $class,
        public string $description,
        public array $dependencies,
        public bool $enabled,
        public string $directory,
        public string $descriptorFile,
        public string $namespace,
        public array $entityDirectories,
        public array $controllerDirectories,
        public ?string $projectClass = null,
        public array $observedDependencies = [],
        public array $dependencyReferences = [],
        public array $activationReasons = [],
    ) {
    }

    /**
     * Returns the scoped configuration key: `shared:<id>` or `project:<projectId>:<id>`.
     *
     * The caller must supply the owning Project ID for a private module. The method
     * does not infer or validate ownership and does not throw for a missing ID.
     *
     * @param string|null $projectId owning Project ID; ignored for shared modules
     */
    public function key(?string $projectId = null): string
    {
        return null === $this->projectClass ? 'shared:'.$this->id : 'project:'.$projectId.':'.$this->id;
    }

    /** Reports whether the module belongs to a Project rather than the shared catalog. */
    public function isPrivate(): bool
    {
        return null !== $this->projectClass;
    }
}
