<?php

declare(strict_types=1);

namespace Sillbeam\Core\Architecture;

use Sillbeam\Core\I18n\CoreError;

/** @internal The catalog resolves the class references after checking their representation. */
final class DescriptorClassList
{
    /** @param array<array-key, mixed> $classes */
    public static function validate(array $classes, string $argument): void
    {
        if (!array_is_list($classes)) {
            throw CoreError::create(\InvalidArgumentException::class, 'error.discovery.descriptor_list', ['argument' => $argument]);
        }
        foreach ($classes as $index => $class) {
            if (!\is_string($class) || '' === trim($class)) {
                throw CoreError::create(\InvalidArgumentException::class, 'error.discovery.descriptor_list_element', ['argument' => $argument, 'index' => $index]);
            }
        }
    }
}
