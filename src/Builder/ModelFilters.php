<?php

declare(strict_types=1);

namespace App\Builder;

use App\Builder\Form\FilterData;
use App\Model\FieldDefinition;
use App\Model\FieldKind;
use App\Model\ModelFields;

/**
 * The open filters of the map from the data models of the layers. An open
 * filter reads a field with codes or a yes-no field. The kind of the field
 * gives the type of the filter, and the model gives the codes and texts.
 *
 * - Choice and MultiChoice: "multiselect", with the codes of the field. The
 *   map shows a check box for each code. For a list of codes, the map
 *   compares each item of the list. A filter of the type "select" from the
 *   JSON step stays "select".
 * - Boolean: "toggle", with the one code "true" for the value true.
 *
 * A filter applies to all the layers whose data model has the field. The
 * editor can remove codes. If no code is selected, the filter gets all of
 * them.
 *
 * Example: two layers of benches and the field "backrest" give a filter of
 * the type "toggle", the values {"true": "Ryglæn"}, the values in the data
 * {"true": true}, and the layers "0\n1".
 */
final readonly class ModelFilters
{
    private const array KINDS = [FieldKind::Choice, FieldKind::MultiChoice, FieldKind::Boolean];

    public function __construct(
        private FieldSnapshot $snapshot,
    ) {
    }

    /**
     * Gives the fields that an open filter can read, from the models of all
     * the layers. A path that is in more than one model is in the list one time.
     *
     * @param array<int|string, array<string, mixed>> $layers the values of the layers in the form, with the key of each layer
     *
     * @return list<array{path: string, label: string}>
     */
    public function choices(array $layers, string $language): array
    {
        $choices = [];
        foreach ($layers as $layer) {
            foreach ($this->fieldsOf($layer, $language)?->all() ?? [] as $field) {
                if (\in_array($field->kind, self::KINDS, true) && !isset($choices[$field->path])) {
                    $choices[$field->path] = ['path' => $field->path, 'label' => FieldSnapshot::label($field)];
                }
            }
        }

        return array_values($choices);
    }

    /**
     * Gives the field of a filter and the layers that have it. The field
     * comes from the first layer that has it. A layer whose field has another
     * kind is not in the list, because the filter cannot read it the same way.
     *
     * @param array<int|string, array<string, mixed>> $layers the values of the layers in the form, with the key of each layer
     *
     * @return array{field: FieldDefinition, layers: array<string, string>}|null the layers as key to label, or null if no layer has the field
     */
    public function target(array $layers, ?string $path, string $language): ?array
    {
        if (null === $path || '' === $path) {
            return null;
        }

        $field = null;
        $targets = [];
        foreach ($layers as $key => $layer) {
            $candidate = $this->fieldsOf($layer, $language)?->get($path);
            if (!$candidate instanceof FieldDefinition || !\in_array($candidate->kind, self::KINDS, true)) {
                continue;
            }
            $field ??= $candidate;
            if ($candidate->kind === $field->kind) {
                $targets[(string) $key] = \is_string($layer['label'] ?? null) && '' !== $layer['label'] ? $layer['label'] : (string) $key;
            }
        }

        return $field instanceof FieldDefinition ? ['field' => $field, 'layers' => $targets] : null;
    }

    /**
     * Updates the values of one filter in the map form from the data model:
     * the type, the label, the codes with their texts, the values in the data
     * and the layers. The layers are always all the layers with the field. A
     * filter on a field outside the models does not change.
     *
     * @param array<string, mixed>                    $filter the values of the filter in the form
     * @param array<int|string, array<string, mixed>> $layers the values of the layers in the form, with the key of each layer
     *
     * @return array<string, mixed>
     */
    public function applyToFormValues(array $filter, array $layers, string $language): array
    {
        $target = $this->target($layers, \is_string($filter['path'] ?? null) ? $filter['path'] : null, $language);
        if (null === $target) {
            return $filter;
        }
        $field = $target['field'];

        $filter['layers'] = implode("\n", array_keys($target['layers']));
        $label = trim(\is_string($filter['label'] ?? null) ? $filter['label'] : '');
        $filter['label'] = '' === $label ? FieldSnapshot::label($field) : $label;

        if (FieldKind::Boolean === $field->kind) {
            $filter['type'] = FilterData::TYPE_TOGGLE;
            $filter['codes'] = '';
            $filter['values'] = $this->json(['true' => $filter['label']]);
            $filter['dataValues'] = $this->json(['true' => true]);

            return $filter;
        }

        $type = $filter['type'] ?? null;
        $filter['type'] = FieldKind::Choice === $field->kind && FilterData::TYPE_SELECT === $type ? FilterData::TYPE_SELECT : FilterData::TYPE_MULTISELECT;
        $codes = $this->selected($filter['codes'] ?? null, array_map(strval(...), array_keys($field->options)));
        $filter['codes'] = implode("\n", $codes);
        $filter['values'] = $this->json(array_combine($codes, array_map(static fn (string $code): string => $field->options[$code], $codes)));
        $filter['dataValues'] = '{}';

        return $filter;
    }

    /**
     * Gives the selected items that are in $all, in the order of $all. If no
     * item is selected, all items are.
     *
     * @param mixed        $selected the items as text with one item on each line, or as the list of the select
     * @param list<string> $all
     *
     * @return list<string>
     */
    private function selected(mixed $selected, array $all): array
    {
        $items = match (true) {
            \is_string($selected) => FilterData::lines($selected),
            \is_array($selected) => array_map(strval(...), array_filter($selected, \is_scalar(...))),
            default => [],
        };
        $kept = array_values(array_intersect($all, $items));

        return [] === $kept ? $all : $kept;
    }

    /**
     * @param array<string, mixed> $layer the values of a layer in the form
     */
    private function fieldsOf(array $layer, string $language): ?ModelFields
    {
        return $this->snapshot->fieldsOf(\is_string($layer['dataSet'] ?? null) ? $layer['dataSet'] : null, $language);
    }

    /**
     * @param array<string, mixed> $object
     */
    private function json(array $object): string
    {
        return json_encode((object) $object, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }
}
