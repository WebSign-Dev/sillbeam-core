<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

/**
 * Collects architecture evidence and diagnostics for a Core Data request.
 *
 * @api
 */
interface CoreDataProviderInterface
{
    /**
     * Collects one snapshot. Expected analysis failures are represented by an
     * unavailable or partial document with the evidence that could be collected.
     */
    public function collect(CoreDataRequest $request): CoreDataDocument;
}
