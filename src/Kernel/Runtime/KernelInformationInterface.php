<?php

declare(strict_types=1);

namespace Sillbeam\Core\Kernel\Runtime;

/**
 * Provides scalar runtime metadata for the about command without exposing container internals.
 *
 * @api
 */
interface KernelInformationInterface
{
    /**
     * Returns application, environment, and version metadata.
     * The optional `modules` count is the discovered catalog size.
     * The legacy `modules_enabled` key counts modules active in the runtime graph.
     *
     * @return array<string, string|int>
     */
    public function all(): array;
}
