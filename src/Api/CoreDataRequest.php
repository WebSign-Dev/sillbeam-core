<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

use Sillbeam\Core\I18n\CoreError;
use Sillbeam\Core\I18n\CoreTranslator;

/**
 * Selects a profile and schema version before a Core Data collection.
 *
 * @api
 */
final readonly class CoreDataRequest
{
    /** Core Data document schema version accepted by this request. */
    public const int SCHEMA_VERSION = 1;
    /** Selected Live locale after defaulting to English, or null when Analysis includes all locales. */
    public ?string $locale;

    /**
     * Selects the Live locale or lets Analysis include all available locales.
     *
     * @param CoreDataProfile $profile       selects the collection scope and whether a single locale can be requested
     * @param string|null     $locale        Live locale code, defaulting to English. Analysis requires null.
     * @param int             $schemaVersion requested document schema version, currently 1
     *
     * @throws \InvalidArgumentException if the schema version or locale is unsupported, or Analysis is given a locale
     */
    public function __construct(public CoreDataProfile $profile, ?string $locale = null, public int $schemaVersion = self::SCHEMA_VERSION)
    {
        if (self::SCHEMA_VERSION !== $schemaVersion) {
            throw CoreError::create(\InvalidArgumentException::class, 'api.unsupported_schema', ['version' => $schemaVersion]);
        }
        if (null !== $locale && !$profile->supportsLocaleSelection()) {
            throw CoreError::create(\InvalidArgumentException::class, 'api.locale_not_selectable', ['profile' => $profile->value]);
        }
        if (null !== $locale && !\in_array($locale, CoreTranslator::locales(), true)) {
            throw CoreError::create(\InvalidArgumentException::class, 'api.unsupported_locale', ['locale' => $locale]);
        }

        $this->locale = $profile->supportsLocaleSelection() ? ($locale ?? CoreTranslator::DEFAULT_LOCALE) : null;
    }

    /**
     * Creates a request from the case-sensitive profile name `live` or `analysis`.
     *
     * @see CoreDataRequest::__construct() for locale and schema version requirements
     *
     * @throws \InvalidArgumentException if the profile, locale or schema version is unsupported, or Analysis is given a locale
     */
    public static function fromProfile(string $profile, ?string $locale = null, int $schemaVersion = self::SCHEMA_VERSION): self
    {
        $knownProfile = CoreDataProfile::tryFrom($profile)
            ?? throw CoreError::create(\InvalidArgumentException::class, 'api.unsupported_profile', ['profile' => $profile]);

        return new self($knownProfile, $locale, $schemaVersion);
    }
}
