<?php

declare(strict_types=1);

namespace Sillbeam\Core\Architecture;

use Symfony\Component\Filesystem\Path;

/**
 * Shared representation for filesystem paths; namespace separators are unrelated.
 *
 * @internal
 */
final class FilesystemPath
{
    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        return '/' === $path || preg_match('/^[a-zA-Z]:\/$/D', $path) ? $path : rtrim($path, '/');
    }

    public static function directoryPrefix(string $path): string
    {
        return rtrim(self::normalize($path), '/').'/';
    }

    /** Resolves dot segments while preserving drive and UNC share boundaries. */
    public static function canonicalize(string $path): string
    {
        $path = self::normalize($path);
        if (preg_match('~^(//[^/]+/[^/]+|[a-zA-Z]:(?=/))(/.*)?$~D', $path, $parts)) {
            return self::normalize($parts[1].Path::canonicalize($parts[2] ?? '/'));
        }

        return Path::canonicalize($path);
    }
}
