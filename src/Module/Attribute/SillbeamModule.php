<?php

declare(strict_types=1);

namespace Sillbeam\Core\Module\Attribute;

use Sillbeam\Core\Architecture\DescriptorClassList;
use Sillbeam\Core\I18n\CoreError;

/**
 * Declares a module descriptor and its direct module dependencies.
 *
 * The attribute carries metadata only; discovery and compilation determine ownership and activation.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class SillbeamModule
{
    /**
     * Creates descriptor metadata; does not load or activate referenced classes.
     *
     * @param list<class-string> $dependencies Direct dependencies declared as module descriptor class names. Empty means no direct dependencies.
     * @param string|null        $id           explicit lowercase ID matching [a-z][a-z0-9-]*, or null to derive it from the descriptor class
     * @param string             $description  Optional human-readable catalog description. Defaults to an empty string.
     *
     * @throws \InvalidArgumentException if the ID or dependency list is malformed
     */
    public function __construct(
        public ?string $id = null,
        public string $description = '',
        public array $dependencies = [],
    ) {
        if (null !== $id && !preg_match('/^[a-z][a-z0-9-]*$/D', $id)) {
            throw CoreError::create(\InvalidArgumentException::class, 'error.discovery.module_id', ['id' => $id]);
        }
        DescriptorClassList::validate($dependencies, 'dependencies');
    }
}
