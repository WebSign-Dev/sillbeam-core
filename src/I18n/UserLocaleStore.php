<?php

declare(strict_types=1);

namespace Sillbeam\Core\I18n;

use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/** Stores one locale in the current user's local configuration directory. */
final readonly class UserLocaleStore
{
    /**
     * Configures the preference file without reading or creating it.
     *
     * @param string|null $path preference file path, or null when no user configuration location is available
     */
    public function __construct(private ?string $path, private Filesystem $filesystem = new Filesystem())
    {
    }

    /**
     * Selects the user's platform-specific configuration path without opening a file.
     *
     * @param (\Closure(string): (string|false))|null $environment Environment lookup. Null uses the process environment.
     *
     * @return self a store without a file path if no suitable absolute configuration directory is available
     */
    public static function fromEnvironment(string $platform = \PHP_OS_FAMILY, ?\Closure $environment = null): self
    {
        $environment ??= getenv(...);
        $home = self::absoluteDirectory($environment('HOME'));
        $directory = match ($platform) {
            'Windows' => self::absoluteDirectory($environment('APPDATA'))
                ?? self::absoluteDirectory($environment('LOCALAPPDATA')),
            'Darwin' => null === $home ? null : Path::join($home, 'Library', 'Application Support'),
            default => self::absoluteDirectory($environment('XDG_CONFIG_HOME'))
                ?? (null === $home ? null : Path::join($home, '.config')),
        };

        return new self(null === $directory ? null : Path::join($directory, 'sillbeam', 'locale'));
    }

    /**
     * Reads the stored locale code, removing trailing line endings.
     *
     * @return string|null null when the preference file or configuration location is absent
     *
     * @throws \RuntimeException if the saved value is unsupported or the preference cannot be read
     */
    public function read(): ?string
    {
        if (null === $this->path || (!$this->filesystem->exists($this->path) && !is_link($this->path))) {
            return null;
        }
        if (!is_file($this->path)) {
            throw CoreError::create(\RuntimeException::class, 'locale.preference_read', ['path' => $this->path]);
        }
        try {
            $locale = rtrim($this->filesystem->readFile($this->path), "\r\n");
        } catch (IOException $error) {
            throw CoreError::create(\RuntimeException::class, 'locale.preference_read', ['path' => $this->path], $error);
        }
        if (!\in_array($locale, CoreTranslator::locales(), true)) {
            throw CoreError::create(\RuntimeException::class, 'locale.preference_invalid', ['path' => $this->path]);
        }

        return $locale;
    }

    /**
     * Writes the supported locale code followed by a newline, replacing the saved preference.
     *
     * @throws \InvalidArgumentException if the locale is unsupported
     * @throws \RuntimeException         if no configuration location is available
     * @throws IOException               if the file cannot be written
     */
    public function set(string $locale): void
    {
        LocaleResolver::requireSupported($locale);
        if (null === $this->path) {
            throw CoreError::create(\RuntimeException::class, 'locale.directory_unavailable');
        }
        $this->filesystem->dumpFile($this->path, $locale."\n");
    }

    /**
     * Removes the preference file or link if present. Does nothing when the preference is absent.
     *
     * @throws \RuntimeException if removal fails or the preference path is a directory
     */
    public function reset(): void
    {
        if (null === $this->path || (!$this->filesystem->exists($this->path) && !is_link($this->path))) {
            return;
        }
        if ((!is_link($this->path) && is_dir($this->path)) || !@unlink($this->path)) {
            throw CoreError::create(\RuntimeException::class, 'locale.preference_reset', ['path' => $this->path]);
        }
    }

    private static function absoluteDirectory(string|false $path): ?string
    {
        return false !== $path && !str_contains($path, '://') && Path::isAbsolute($path) ? $path : null;
    }
}
