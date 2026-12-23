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
    case Live = 'live';
    case Analysis = 'analysis';

    /** Live reports one locale. Analysis includes all available locales. */
    public function supportsLocaleSelection(): bool
    {
        return self::Live === $this;
    }

    /** @return list<string> the mandatory completeness domains for this profile */
    public function domains(): array
    {
        $common = ['architecture', 'diagnostics', 'references'];

        return self::Live === $this ? $common : [...$common, 'graph', 'source_inventory', 'doctor'];
    }
}
