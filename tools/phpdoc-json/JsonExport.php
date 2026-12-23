<?php

declare(strict_types=1);

namespace Sillbeam\Documentation;

/**
 * Development-only projection of phpDocumentor's Twig output into the public JSON contract.
 *
 * @internal
 */
final class JsonExport
{
    /**
     * @param array<string, mixed> $data intermediate phpDocumentor data, including retained source and byte spans
     *
     * @throws \RuntimeException if required source/span evidence is missing or identities are duplicated
     * @throws \JsonException    if documentation cannot be encoded losslessly as UTF-8 JSON
     */
    public function encode(array $data, string $package, string $version): string
    {
        if (!isset($data['elements'], $data['files']) || !\is_array($data['elements']) || !\is_array($data['files'])) {
            throw new \RuntimeException('Missing phpDocumentor descriptor collections.');
        }
        $elements = [];
        $promotedDescriptions = [];
        foreach ($data['elements'] as $element) {
            $id = $element['id'];
            if (!\is_string($id) || '' === $id || isset($elements[$id])) {
                throw new \RuntimeException('Missing or duplicate phpDocumentor element identity.');
            }
            if (\in_array($element['kind'], ['method', 'function'], true)) {
                $span = $element['_source'];
                $source = $data['files'][$span['file']] ?? null;
                if (!\is_string($source) || !\is_int($span['start']) || !\is_int($span['end']) || $span['start'] < 0 || $span['end'] < $span['start'] || $span['end'] >= \strlen($source)) {
                    throw new \RuntimeException('Missing original declaration source/span for '.$id.'. Rebuild the phpDocumentor export cache.');
                }
                $declaration = substr($source, $span['start'], $span['end'] - $span['start'] + 1);
                $signature = $this->signature($declaration, 'method' === $element['kind'] && '__construct' === strtolower($element['name']));
                $element['signature'] = $signature['text'];
                if ([] !== $signature['promoted']) {
                    $descriptions = array_column($element['parameters'], 'description', 'name');
                    foreach ($signature['promoted'] as $name) {
                        $promotedDescriptions[$element['container'].'::$'.$name] = $descriptions[$name] ?? '';
                    }
                }
                foreach ($element['parameters'] as &$parameter) {
                    if (isset($parameter['default'])) {
                        $parameter['default'] = preg_replace('/^\\\\(self|parent|static)::/i', '$1::', $parameter['default']) ?? $parameter['default'];
                    }
                }
                unset($parameter);
            }
            unset($element['_source']);
            $elements[$id] = $element;
        }
        foreach ($promotedDescriptions as $id => $description) {
            if (isset($elements[$id]) && '' === $elements[$id]['summary'] && '' === $elements[$id]['description']) {
                $elements[$id]['summary'] = $description;
            }
        }
        ksort($elements, \SORT_STRING);

        return json_encode([
            'schema_version' => 1,
            'package' => $package,
            'version' => $version,
            'language' => 'en',
            'elements' => array_values($elements),
        ], \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)."\n";
    }

    /**
     * Keeps original bytes from a known phpDocumentor declaration span and identifies
     * constructor-promoted parameters so their documentation can describe the exported property.
     *
     * @return array{text: string, promoted: list<string>}
     */
    private function signature(string $declaration, bool $isConstructor): array
    {
        $tokens = token_get_all('<?php '.$declaration);
        array_shift($tokens);
        $text = '';
        $parentheses = 0;
        $promoted = [];
        $hasPromotionVisibility = false;
        foreach ($tokens as $token) {
            if (\is_string($token)) {
                if ('{' === $token && 0 === $parentheses) {
                    break;
                }
                if ('(' === $token) {
                    ++$parentheses;
                } elseif (')' === $token) {
                    --$parentheses;
                }
            } elseif ($isConstructor && 1 === $parentheses) {
                if (\in_array($token[0], [\T_PUBLIC, \T_PROTECTED, \T_PRIVATE], true)) {
                    $hasPromotionVisibility = true;
                } elseif (\T_VARIABLE === $token[0] && $hasPromotionVisibility) {
                    $promoted[] = substr($token[1], 1);
                    $hasPromotionVisibility = false;
                }
            }
            $text .= \is_array($token) ? $token[1] : $token;
        }

        return ['text' => rtrim($text), 'promoted' => $promoted];
    }
}
