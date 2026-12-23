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
     * @param DiscoveryOptions     $options    resolved discovery roots, namespaces and exclusions used by the analyzer
     * @param string               $projectDir absolute application directory used as the base for relative export paths
     * @param array<string, mixed> $config     processed Sillbeam configuration, including module overrides and Project hosts when present
     */
    public function __construct(public DiscoveryOptions $options, public string $projectDir, public array $config = [])
    {
    }
}
