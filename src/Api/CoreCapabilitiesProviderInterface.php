<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

/**
 * Contract metadata is independent of application analysis.
 *
 * @api
 */
interface CoreCapabilitiesProviderInterface
{
    /** Returns supported operations and profiles without collecting application evidence. */
    public function capabilities(): CoreCapabilities;
}
