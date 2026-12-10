<?php

declare(strict_types=1);

namespace App\Model;

/**
 * One field of a data model, from the metadata of Enter and the texts of
 * Enter Maps. MetadataInterpreter makes it.
 *
 * Example: the attribute "material" of Bench gives the path "material", the
 * kind Choice, the label "Materiale" and the options ["wood" => "Træ", …].
 */
final readonly class FieldDefinition
{
    /**
     * Keeps the facts of one field. MetadataInterpreter makes it from one attribute.
     *
     * @param string                $path             the dot path in the properties of an entity, e.g. "address.streetAddress"
     * @param string                $label            the text of the field, in the language of the interpretation
     * @param array<string, string> $options          the text of each code, in the order of the metadata. Empty if the field has no codes.
     * @param bool                  $required         whether the model needs the attribute
     * @param string|null           $description      the description in the metadata, in English
     * @param string|null           $unit             the unit of a number, e.g. "grader"
     * @param bool                  $integer          whether a number must be an integer
     * @param float|null            $minimum          the smallest value of a number
     * @param float|null            $maximum          the largest value of a number
     * @param float|null            $exclusiveMinimum a number must be larger than this value
     * @param float|null            $exclusiveMaximum a number must be smaller than this value
     */
    public function __construct(
        public string $path,
        public FieldKind $kind,
        public string $label,
        public array $options = [],
        public bool $required = false,
        public ?string $description = null,
        public ?string $unit = null,
        public bool $integer = false,
        public ?float $minimum = null,
        public ?float $maximum = null,
        public ?float $exclusiveMinimum = null,
        public ?float $exclusiveMaximum = null,
    ) {
    }
}
