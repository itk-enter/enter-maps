<?php

declare(strict_types=1);

namespace App\Model;

/**
 * The fields of one data model in one version, in the order of the metadata.
 * MetadataInterpreter makes it, and ModelCatalog gives it for a data set.
 */
final readonly class ModelFields
{
    /**
     * @var array<string, FieldDefinition> the fields, with the path as key
     */
    private array $fields;

    /**
     * Keeps the fields of one model in the order of $fields, with the path as key.
     *
     * @param string                $model   the name of the model, e.g. "Bench"
     * @param string                $version the version of the model, e.g. "0.0.1"
     * @param list<FieldDefinition> $fields
     */
    public function __construct(
        public string $model,
        public string $version,
        array $fields,
    ) {
        $byPath = [];
        foreach ($fields as $field) {
            $byPath[$field->path] = $field;
        }
        $this->fields = $byPath;
    }

    /**
     * Gives the field with a path.
     *
     * @return FieldDefinition|null the field with the path, or null if the model has no such field
     */
    public function get(string $path): ?FieldDefinition
    {
        return $this->fields[$path] ?? null;
    }

    /**
     * Gives all the fields, in the order of the metadata.
     *
     * @return list<FieldDefinition> all the fields, also the hidden fields
     */
    public function all(): array
    {
        return array_values($this->fields);
    }

    /**
     * Gives the fields that the map can show.
     *
     * @return list<FieldDefinition> the fields that the builder offers for the list row and the detail view
     */
    public function displayable(): array
    {
        return $this->where(static fn (FieldKind $kind): bool => $kind->isDisplayable());
    }

    /**
     * Gives the fields that a filter can use.
     *
     * @return list<FieldDefinition> the fields that the builder offers in a filter
     */
    public function filterable(): array
    {
        return $this->where(static fn (FieldKind $kind): bool => $kind->isFilterable());
    }

    /**
     * Gives the fields that a contributor can fill in.
     *
     * @return list<FieldDefinition> the fields that the contribution form shows
     */
    public function editable(): array
    {
        return $this->where(static fn (FieldKind $kind): bool => $kind->isEditable());
    }

    /**
     * Gives the fields whose kind passes a test, in the order of the metadata.
     *
     * @param callable(FieldKind): bool $test
     *
     * @return list<FieldDefinition>
     */
    private function where(callable $test): array
    {
        return array_values(array_filter($this->fields, static fn (FieldDefinition $field): bool => $test($field->kind)));
    }
}
