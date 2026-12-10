<?php

declare(strict_types=1);

namespace App\Builder;

use App\Model\FieldDefinition;
use App\Model\ModelCatalog;
use App\Model\ModelFields;

/**
 * Copies the format, the texts of the codes and the label of a field from the
 * data model of the data set into the map configuration. The map then shows
 * the value without the metadata of Enter. This copy is the snapshot.
 *
 * The builder uses the class in three places:
 *
 * - applyToFormValues(): when the editor selects a path in the form.
 * - applyToConfig(): when the builder saves or previews a map. A save thus
 *   gives an old map the texts of the model again.
 * - completeLayer(): for the fields of the presets of a new layer.
 *
 * Only a field of the model that the map can show gets the snapshot. Other
 * paths keep the format and texts that the editor gave.
 *
 * The label of a field changes only if it is empty, or if it is the label of
 * a field of the model. A label that the editor typed stays.
 *
 * Example: the path "material" of a Bench gives "format" text, the label
 * "Materiale" and the values {"wood": "Træ", …}. The path "direction" gives
 * the label "Retning (grader)".
 */
final readonly class FieldSnapshot
{
    /**
     * The languages of the texts of the models. A map in another language gets the Danish texts.
     */
    private const array LANGUAGES = ['da', 'en'];

    public function __construct(
        private ModelCatalog $catalog,
    ) {
    }

    /**
     * @param string|null $locale the locale of the map, e.g. "da-DK"
     *
     * @return string the language of the texts, e.g. "da"
     */
    public static function language(?string $locale): string
    {
        $language = strtolower(substr((string) $locale, 0, 2));

        return \in_array($language, self::LANGUAGES, true) ? $language : self::LANGUAGES[0];
    }

    /**
     * @return string the label of the field, with the unit, e.g. "Retning (grader)"
     */
    public static function label(FieldDefinition $field): string
    {
        return null === $field->unit ? $field->label : $field->label.' ('.$field->unit.')';
    }

    /**
     * @return ModelFields|null the fields of the model of the data set, or null if the data set has no metadata
     */
    public function fieldsOf(?string $dataSetId, string $language): ?ModelFields
    {
        return null === $dataSetId || '' === $dataSetId ? null : $this->catalog->forDataSet($dataSetId, $language);
    }

    /**
     * @return FieldDefinition|null the field of the model with the path, if the map can show it
     */
    public static function displayable(?ModelFields $fields, ?string $path): ?FieldDefinition
    {
        $field = null === $path || '' === $path ? null : $fields?->get($path);

        return null !== $field && $field->kind->isDisplayable() ? $field : null;
    }

    /**
     * Gives each layer with a model the name and the version of the model,
     * and each of its fields the format and the texts of the codes. The
     * labels do not change.
     *
     * @param \stdClass $config a map configuration from MapFormMapper
     */
    public function applyToConfig(\stdClass $config): void
    {
        $language = self::language(\is_string($config->locale ?? null) ? $config->locale : null);
        foreach (\is_array($config->layers ?? null) ? $config->layers : [] as $layer) {
            if (!$layer instanceof \stdClass) {
                continue;
            }
            $fields = $this->fieldsOf(\is_string($layer->dataSet ?? null) ? $layer->dataSet : null, $language);
            if (!$fields instanceof ModelFields) {
                continue;
            }
            $layer->model = (object) ['name' => $fields->model, 'version' => $fields->version];
            foreach ($this->fieldObjects($layer) as $field) {
                $this->applyToField($field, $fields, false);
            }
        }
    }

    /**
     * Completes a new layer from the presets: each field of the model gets
     * the format, the texts of the codes, and a label if it has none.
     *
     * @param \stdClass $layer a layer from LayerDefaults
     */
    public function completeLayer(\stdClass $layer, ?ModelFields $fields): void
    {
        if (!$fields instanceof ModelFields) {
            return;
        }
        foreach ($this->fieldObjects($layer) as $index => $field) {
            // The title of a row has no label.
            $this->applyToField($field, $fields, 0 !== $index);
        }
    }

    /**
     * Updates the values of one layer of the map form after a change: the
     * title, the subtitle and the fields of the detail view.
     *
     * @param array<string, mixed> $layer the values of the layer in the form
     *
     * @return array<string, mixed> the values with the format, the texts of the codes and the labels of the model
     */
    public function applyToFormValues(array $layer, string $language): array
    {
        $fields = $this->fieldsOf(\is_string($layer['dataSet'] ?? null) ? $layer['dataSet'] : null, $language);
        if (!$fields instanceof ModelFields) {
            return $layer;
        }

        foreach (['title', 'subtitle'] as $name) {
            if (\is_array($layer[$name] ?? null)) {
                $layer[$name] = $this->applyToFieldValues($layer[$name], $fields);
            }
        }
        if (\is_array($layer['detail'] ?? null)) {
            foreach ($layer['detail'] as $key => $field) {
                if (\is_array($field)) {
                    $layer['detail'][$key] = $this->applyToFieldValues($field, $fields);
                }
            }
        }

        return $layer;
    }

    /**
     * @param array<mixed> $values the values of one field in the form: path, label, format, fallback and extra
     *
     * @return array<mixed>
     */
    private function applyToFieldValues(array $values, ModelFields $fields): array
    {
        $extra = json_decode(\is_string($values['extra'] ?? null) ? $values['extra'] : '{}', true);
        $extra = \is_array($extra) ? $extra : [];
        $field = self::displayable($fields, \is_string($values['path'] ?? null) ? $values['path'] : null);

        if (!$field instanceof FieldDefinition) {
            // A path outside the model must not keep the texts of a field of the model.
            if (isset($extra['values']) && $this->isTextsOfAField($extra['values'], $fields)) {
                unset($extra['values']);
                $values['extra'] = $this->encode($extra);
            }

            return $values;
        }

        if (\array_key_exists('format', $values)) {
            $values['format'] = $field->kind->format();
        }
        if (\array_key_exists('label', $values)) {
            $label = \is_string($values['label']) ? $values['label'] : '';
            if ('' === trim($label) || $this->isLabelOfAField($label, $fields)) {
                $values['label'] = self::label($field);
            }
        }
        if ([] === $field->options) {
            unset($extra['values']);
        } else {
            $extra['values'] = $field->options;
        }
        $values['extra'] = $this->encode($extra);

        return $values;
    }

    private function applyToField(\stdClass $field, ModelFields $fields, bool $addLabel): void
    {
        $definition = self::displayable($fields, \is_string($field->path ?? null) ? $field->path : null);
        if (!$definition instanceof FieldDefinition) {
            return;
        }

        if ($addLabel && (!\is_string($field->label ?? null) || '' === trim($field->label))) {
            $field->label = self::label($definition);
        }
        $format = $definition->kind->format();
        if ('text' === $format) {
            unset($field->format);
        } else {
            $field->format = $format;
        }
        if ([] === $definition->options) {
            unset($field->values);
        } else {
            $field->values = (object) $definition->options;
        }
    }

    /**
     * @return list<\stdClass> the title, the subtitle and the fields of the detail view, in this order. The title is first.
     */
    private function fieldObjects(\stdClass $layer): array
    {
        $row = $layer->row ?? null;
        $objects = [
            $row instanceof \stdClass ? ($row->title ?? null) : null,
            $row instanceof \stdClass ? ($row->subtitle ?? null) : null,
            ...(\is_array($layer->detail ?? null) ? $layer->detail : []),
        ];
        if (!$objects[0] instanceof \stdClass) {
            // Without a title, the subtitle must not count as the title.
            $objects[0] = new \stdClass();
        }

        return array_values(array_filter($objects, static fn (mixed $field): bool => $field instanceof \stdClass));
    }

    private function isLabelOfAField(string $label, ModelFields $fields): bool
    {
        foreach ($fields->displayable() as $field) {
            if ($label === $field->label || $label === self::label($field)) {
                return true;
            }
        }

        return false;
    }

    private function isTextsOfAField(mixed $values, ModelFields $fields): bool
    {
        foreach ($fields->displayable() as $field) {
            if ([] !== $field->options && $values == $field->options) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<mixed> $extra
     */
    private function encode(array $extra): string
    {
        return json_encode((object) $extra, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }
}
