<?php

declare(strict_types=1);

namespace App\Builder;

use App\Builder\Form\ConditionData;
use App\Model\FieldDefinition;
use App\Model\FieldKind;
use App\Model\ModelFields;

/**
 * The rules of a condition of a filter on a field of the data model. The
 * kind of the field gives the type of the value and the operators. The form
 * then does not ask the editor for the type.
 *
 * The stored filter does not change: it is the same CQL2-JSON as before. On
 * a field with a list of codes, "=" means "has the code" and "in" means "has
 * one of the codes", because the broker of Enter compares each item of the
 * list.
 *
 * Example: the field "material" of Bench has the kind Choice. Its condition
 * gets the type "text", and the operators "=", "<>", "in" and "isNull".
 */
final readonly class ModelConditions
{
    /**
     * The operators that a condition on each kind of field can use, with the kind as key.
     */
    private const array OPERATORS = [
        'choice' => ['=', '<>', 'in', 'isNull'],
        'multichoice' => ['=', 'in', 'isNull'],
        'boolean' => ['=', 'isNull'],
        'number' => ['=', '<>', '<', '<=', '>', '>=', 'isNull'],
        'text' => ['=', '<>', 'in', 'isNull'],
    ];

    /**
     * Gives the field of the model with a path, if a filter can use it.
     */
    public static function field(?ModelFields $fields, ?string $path): ?FieldDefinition
    {
        $field = null === $path || '' === $path ? null : $fields?->get($path);

        return $field instanceof FieldDefinition && $field->kind->isFilterable() ? $field : null;
    }

    /**
     * Gives the operators that a condition on the field can use.
     *
     * @return list<string> operators from ConditionData::OPERATORS
     */
    public static function operators(FieldDefinition $field): array
    {
        return self::OPERATORS[$field->kind->value] ?? [];
    }

    /**
     * Gives the type of the value of a condition on the field.
     *
     * @return string one of the TYPE_ constants of ConditionData
     */
    public static function type(FieldDefinition $field): string
    {
        return match ($field->kind) {
            FieldKind::Number => ConditionData::TYPE_NUMBER,
            FieldKind::Boolean => ConditionData::TYPE_BOOLEAN,
            default => ConditionData::TYPE_TEXT,
        };
    }

    /**
     * Updates the values of one condition in the map form. A condition on a
     * field of the model gets the type of the field, and an operator that the
     * field cannot use becomes "=". The check boxes of the codes give a list,
     * which becomes one code on each line, as the form keeps the values of "in".
     *
     * @param array<mixed> $condition the values of the condition in the form
     *
     * @return array<mixed>
     */
    public static function applyToFormValues(array $condition, ?ModelFields $fields): array
    {
        if (\is_array($condition['values'] ?? null)) {
            $condition['values'] = self::lines($condition['values']);
        }

        $field = self::field($fields, \is_string($condition['path'] ?? null) ? $condition['path'] : null);
        if (!$field instanceof FieldDefinition) {
            return $condition;
        }

        $condition['type'] = self::type($field);
        if (!\in_array($condition['operator'] ?? null, self::operators($field), true)) {
            $condition['operator'] = '=';
        }

        return $condition;
    }

    /**
     * Gives the checked codes as text, with one code on each line.
     *
     * @param array<mixed> $values the values of the check boxes
     */
    public static function lines(array $values): string
    {
        return implode("\n", array_filter($values, static fn (mixed $value): bool => \is_string($value) && '' !== $value));
    }
}
