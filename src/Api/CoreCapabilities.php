<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

use Sillbeam\Core\I18n\CoreTranslator;

/**
 * Describes available operations, profiles and schema versions for installed Core.
 *
 * @api
 */
final readonly class CoreCapabilities implements \JsonSerializable
{
    /** Schema version of the capabilities document, independent of the selected data profile. */
    public const int SCHEMA_VERSION = 1;

    /**
     * Builds capabilities from the caller's Core version metadata.
     *
     * @param string $coreVersion installed Core version or the provider's development or unknown marker
     */
    public function __construct(public string $coreVersion)
    {
    }

    /**
     * Exposes supported operations, profiles and locales without inspecting an application.
     *
     * @return array<string, mixed> capabilities document with the capabilities schema version
     */
    public function jsonSerialize(): array
    {
        $profiles = [];
        foreach (CoreDataProvider::supportedProfiles() as $profile) {
            $profiles[$profile->value] = [
                'schema_versions' => [CoreDataRequest::SCHEMA_VERSION],
                'default_schema_version' => CoreDataRequest::SCHEMA_VERSION,
                'supports_locale_selection' => $profile->supportsLocaleSelection(),
                'domains' => $profile->domains(),
            ];
        }

        return [
            'document_type' => 'sillbeam_core_capabilities',
            'schema_version' => self::SCHEMA_VERSION,
            'core_version' => $this->coreVersion,
            'default_locale' => CoreTranslator::DEFAULT_LOCALE,
            'available_locales' => CoreTranslator::locales(),
            'profiles' => $profiles,
            'operations' => ['architecture', 'doctor', 'graph', 'inspect_module', 'inspect_sources'],
        ];
    }
}
