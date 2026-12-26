<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

/**
 * Serialize the existing document according to its request's schema version.
 *
 * @api
 */
interface CoreDataSerializerInterface
{
    /**
     * Encodes the supplied snapshot as one UTF-8 JSON document.
     *
     * @throws \JsonException if the document cannot be encoded
     */
    public function serialize(CoreDataDocument $document): string;
}
