<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

/**
 * Defines which domains a Core Data consumer receives.
 *
 * @api
 */
enum CoreDataProfile: string
{
    /** Collects architecture, diagnostics and references in one selected locale. */
    case Live = 'live';
    /** Adds the graph, source inventory and Doctor checks, with all available locales. */
    case Analysis = 'analysis';

    /** Live reports one locale. Analysis includes all available locales. */
    public function supportsLocaleSelection(): bool
    {
        return self::Live === $this;
    }

    /**
     * Lists the domains whose collection status is reported in the profile's completeness section.
     *
     * @return list<string> schema keys for the Core Data domains
     */
    public function domains(): array
    {
        $common = ['architecture', 'diagnostics', 'references'];

        return self::Live === $this ? $common : [...$common, 'graph', 'source_inventory', 'doctor'];
    }
}
