<?php

declare(strict_types=1);

namespace App\Model;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Makes the fields of a data model from its metadata on Enter and the texts
 * of Enter Maps. The metadata is the decoded JSON of a metadata file on
 * Enter: "model", "modelVersion", "required" and "attributes", where each
 * attribute is JSON Schema with "x-ngsi".
 *
 * Each attribute gets one FieldKind. An object with "properties" gives one
 * field for each property, with a dot path, e.g. "address.streetAddress".
 *
 * The texts are in the translation domain "models", e.g. in
 * translations/models.da.yaml. The keys are "{Model}.{path}.label",
 * "{Model}.{path}.unit" and "{Model}.{path}.values.{code}". A text that the
 * model does not have comes from "_common.{path}…", the texts that all models
 * share. Only the texts of the language itself count, not the texts of the
 * fallback language. A field without a label gets a text from its attribute
 * name, e.g. "Hostile architecture". A code without a text keeps the code.
 *
 * The class reads no files and sends no requests, so it is easy to test.
 */
final readonly class ModelFieldsFactory
{
    public const string DOMAIN = 'models';

    /**
     * The section of the texts that all models share.
     */
    public const string COMMON = '_common';

    /**
     * The attributes that the broker or Enter sets. The builder and the form do not offer them.
     */
    private const array SYSTEM_ATTRIBUTES = ['id', 'type', 'source', 'seeAlso', 'dataProvider', 'dateCreated', 'dateModified'];

    /**
     * The translator has the texts of the domain "models". The class reads them from its catalogues.
     */
    public function __construct(
        #[Autowire(service: 'translator')]
        private TranslatorBagInterface $translator,
    ) {
    }

    /**
     * Makes the fields of one model from its metadata, with the texts of one language.
     *
     * @param array<mixed> $metadata the decoded metadata of one model
     * @param string       $locale   the language of the texts, e.g. "da"
     *
     * @throws \InvalidArgumentException if the metadata has no "model" or no "attributes"
     */
    public function fromMetadata(array $metadata, string $locale): ModelFields
    {
        $model = $metadata['model'] ?? null;
        $attributes = $metadata['attributes'] ?? null;
        if (!\is_string($model) || '' === $model || !\is_array($attributes)) {
            throw new \InvalidArgumentException('The metadata has no "model" or no "attributes".');
        }

        $required = \is_array($metadata['required'] ?? null) ? $metadata['required'] : [];
        $texts = [$this->translator->getCatalogue($locale), $model];

        $fields = [];
        foreach ($attributes as $name => $schema) {
            if (\is_string($name) && \is_array($schema)) {
                $this->add($fields, $texts, $name, $schema, \in_array($name, $required, true), true);
            }
        }

        $version = $metadata['modelVersion'] ?? null;

        return new ModelFields($model, \is_string($version) ? $version : '', $fields);
    }

    /**
     * Adds the field of one attribute, or the fields of the properties of an object.
     *
     * @param list<FieldDefinition>                    $fields
     * @param array{MessageCatalogueInterface, string} $texts  the texts of the language, and the name of the model
     * @param array<mixed>                             $schema
     */
    private function add(array &$fields, array $texts, string $path, array $schema, bool $required, bool $topLevel): void
    {
        $kind = $this->kind($path, $schema, $topLevel);

        if (!$kind instanceof FieldKind) {
            foreach ($schema['properties'] as $name => $property) {
                if (\is_string($name) && \is_array($property)) {
                    $this->add($fields, $texts, $path.'.'.$name, $property, false, false);
                }
            }

            return;
        }

        $codes = match ($kind) {
            FieldKind::Choice => $schema['enum'],
            FieldKind::MultiChoice => $schema['items']['enum'],
            default => [],
        };

        $options = [];
        foreach ($codes as $code) {
            if (\is_scalar($code)) {
                $options[(string) $code] = $this->text($texts, $path, 'values.'.$code) ?? (string) $code;
            }
        }

        $fields[] = new FieldDefinition(
            path: $path,
            kind: $kind,
            label: $this->text($texts, $path, 'label') ?? self::humanize($path),
            options: $options,
            required: $required,
            description: \is_string($schema['description'] ?? null) ? $schema['description'] : null,
            unit: $this->text($texts, $path, 'unit'),
            integer: 'integer' === ($schema['type'] ?? null),
            minimum: $this->number($schema['minimum'] ?? null),
            maximum: $this->number($schema['maximum'] ?? null),
            exclusiveMinimum: $this->number($schema['exclusiveMinimum'] ?? null),
            exclusiveMaximum: $this->number($schema['exclusiveMaximum'] ?? null),
        );
    }

    /**
     * Gives the kind of an attribute from its JSON Schema and its "x-ngsi".
     *
     * @param array<mixed> $schema
     *
     * @return FieldKind|null the kind, or null for an object whose properties are the fields
     */
    private function kind(string $path, array $schema, bool $topLevel): ?FieldKind
    {
        $ngsiType = \is_array($schema['x-ngsi'] ?? null) ? ($schema['x-ngsi']['type'] ?? null) : null;
        $type = $schema['type'] ?? null;
        $format = $schema['format'] ?? null;
        $items = \is_array($schema['items'] ?? null) ? $schema['items'] : [];

        if (($topLevel && \in_array($path, self::SYSTEM_ATTRIBUTES, true))
            || 'enter' === ($schema['origin'] ?? null)
            || 'Relationship' === $ngsiType) {
            return FieldKind::Hidden;
        }

        if ('GeoProperty' === $ngsiType) {
            return FieldKind::Location;
        }

        return match (true) {
            'object' === $type && \is_array($schema['properties'] ?? null) && [] !== $schema['properties'] => null,
            'boolean' === $type => FieldKind::Boolean,
            'number' === $type, 'integer' === $type => FieldKind::Number,
            'string' === $type && \is_array($schema['enum'] ?? null) => FieldKind::Choice,
            'string' === $type && \in_array($format, ['date', 'date-time'], true) => FieldKind::Date,
            'string' === $type && 'uri' === $format => FieldKind::Link,
            'string' === $type => FieldKind::Text,
            'array' === $type && \is_array($items['enum'] ?? null) => FieldKind::MultiChoice,
            'array' === $type && \in_array($items['type'] ?? null, ['string', 'number', 'integer'], true) => FieldKind::List,
            default => FieldKind::Hidden,
        };
    }

    /**
     * Makes a text from the last part of a path: "hostileArchitecture" gives "Hostile architecture".
     */
    public static function humanize(string $path): string
    {
        $name = substr((string) strrchr('.'.$path, '.'), 1);
        $words = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', ' ', $name);

        return ucfirst(strtolower($words));
    }

    /**
     * Gives a text of a field: the text of the model, else the text of "_common".
     *
     * @param array{MessageCatalogueInterface, string} $texts the texts of the language, and the name of the model
     * @param string                                   $key   "label", "unit" or "values.{code}"
     *
     * @return string|null the text of the model, else of "_common", else null
     */
    private function text(array $texts, string $path, string $key): ?string
    {
        [$catalogue, $model] = $texts;
        foreach ([$model, self::COMMON] as $section) {
            $id = $section.'.'.$path.'.'.$key;
            if ($catalogue->defines($id, self::DOMAIN)) {
                return $catalogue->get($id, self::DOMAIN);
            }
        }

        return null;
    }

    /**
     * Gives a limit of a number from the metadata as a float, or null if the metadata has no number.
     */
    private function number(mixed $value): ?float
    {
        return \is_int($value) || \is_float($value) ? (float) $value : null;
    }
}
