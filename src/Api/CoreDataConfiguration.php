<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

use Sillbeam\Core\Architecture\DiscoveryOptions;

/**
 * Resolved application configuration for one Core analysis.
 *
 * @api
 */
final readonly class CoreDataConfiguration
{
    /**
     * Supplies resolved source mappings and configuration for a snapshot.
     *
     * @param string               $projectDir absolute application directory used for relative export paths
     * @param array<string, mixed> $config     processed Sillbeam project and module configuration
     */
    public function __construct(public DiscoveryOptions $options, public string $projectDir, public array $config = [])
    {
    }
}
