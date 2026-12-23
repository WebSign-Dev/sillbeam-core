<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

/**
 * Encodes Core Data as readable UTF-8 JSON.
 *
 * @api
 */
final readonly class CoreDataJsonSerializer implements CoreDataSerializerInterface
{
    /** @throws \JsonException if the document cannot be encoded */
    public function serialize(CoreDataDocument $document): string
    {
        return json_encode($document, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
