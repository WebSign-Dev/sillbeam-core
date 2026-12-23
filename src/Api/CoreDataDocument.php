<?php

declare(strict_types=1);

namespace Sillbeam\Core\Api;

use Sillbeam\Core\I18n\CoreError;

/**
 * Snapshot assembled by a provider. Section contents follow the normative v1 schemas.
 *
 * @api
 */
final readonly class CoreDataDocument implements \JsonSerializable
{
    /**
     * Technical collection and export problems. Empty when none are recorded.
     *
     * @var list<CoreDataObject>
     */
    public array $errors;

    /**
     * Stores a snapshot with the sections required by its profile.
     *
     * @param CoreDataRequest      $request         profile, schema version and locale selection for the snapshot
     * @param CoreDataObject       $metadata        Run identity, tool versions, UTC analysis timestamp and fingerprint when available. Duration measures the base analysis in milliseconds and excludes export work.
     * @param CoreDataObject       $i18n            default, available and included locales, the requested locale and any translation fallbacks
     * @param CoreDataObject       $analysis        architecture verdict and analysis completeness, independent of export completeness
     * @param CoreDataObject       $export          overall availability of the document's required evidence
     * @param CoreDataObject       $completeness    per-domain status for the selected profile: complete, partial, unavailable or not_collected for an intentionally skipped domain
     * @param CoreDataObject       $summary         Counts of emitted catalog entries, findings, diagnoses and source references. Incomplete domains have no overall inventory total here.
     * @param CoreDataObject       $architecture    available module and Project catalogs, with unknown activation represented explicitly
     * @param CoreDataObject       $diagnostics     findings and their grouped diagnoses, limited to available evidence
     * @param CoreDataObject       $references      observed source references to modules and to application classes
     * @param list<CoreDataObject> $errors          technical collection or export problems, separate from architecture findings
     * @param CoreDataObject       $extensions      Reserved map for document extensions. The provider emits an empty object.
     * @param CoreDataObject|null  $graph           Analysis graph with validation_state set to validated, evidence_only or unavailable. Null for Live.
     * @param CoreDataObject|null  $sourceInventory Analysis source directories, files and symbols collected within scope. Null for Live.
     * @param CoreDataObject|null  $doctor          Analysis installation checks and their outcome. Null for Live.
     *
     * @throws \InvalidArgumentException if the Analysis-only sections do not match the request's profile
     */
    public function __construct(
        public CoreDataRequest $request,
        public CoreDataObject $metadata,
        public CoreDataObject $i18n,
        public CoreDataObject $analysis,
        public CoreDataObject $export,
        public CoreDataObject $completeness,
        public CoreDataObject $summary,
        public CoreDataObject $architecture,
        public CoreDataObject $diagnostics,
        public CoreDataObject $references,
        array $errors,
        public CoreDataObject $extensions,
        public ?CoreDataObject $graph = null,
        public ?CoreDataObject $sourceInventory = null,
        public ?CoreDataObject $doctor = null,
    ) {
        $extraSections = array_filter([$graph, $sourceInventory, $doctor]);
        $expected = CoreDataProfile::Analysis === $request->profile ? 3 : 0;
        if ($expected !== \count($extraSections)) {
            throw CoreError::create(\InvalidArgumentException::class, 'api.profile_sections', ['profile' => $request->profile->value]);
        }
        $this->errors = array_map(static fn (CoreDataObject $error): CoreDataObject => $error, array_values($errors));
    }

    /**
     * Emits the snapshot with the selected schema version and only the sections defined for its profile.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $data = [
            'document_type' => 'sillbeam_core_data',
            'schema_version' => $this->request->schemaVersion,
            'profile' => $this->request->profile->value,
            'metadata' => $this->metadata,
            'i18n' => $this->i18n,
            'analysis' => $this->analysis,
            'export' => $this->export,
            'completeness' => $this->completeness,
            'summary' => $this->summary,
            'architecture' => $this->architecture,
            'diagnostics' => $this->diagnostics,
            'references' => $this->references,
            'errors' => $this->errors,
            'extensions' => $this->extensions,
        ];
        if (CoreDataProfile::Analysis === $this->request->profile) {
            $data['graph'] = $this->graph;
            $data['source_inventory'] = $this->sourceInventory;
            $data['doctor'] = $this->doctor;
        }

        return $data;
    }
}
