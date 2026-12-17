<?php

declare(strict_types=1);

namespace App\Builder\Form;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The data of one open filter of the map in the map form: a filter that the
 * user of the map can change. MapFormMapper makes "filters" of the config
 * from it.
 *
 * The filter reads one field in each of its layers. ModelFilters fills the
 * type, the layers, $values and $dataValues from the data model of the data
 * sets, so the editor selects only the field and the codes.
 *
 * Example: the field "material" of two layers of benches, with the codes
 * "wood" and "metal", gives $path "material", $codes "wood\nmetal",
 * $layers "0\n1" and $values {"wood": "Træ", "metal": "Metal"}.
 */
final class FilterData
{
    public const string TYPE_TOGGLE = 'toggle';
    public const string TYPE_SELECT = 'select';
    public const string TYPE_MULTISELECT = 'multiselect';

    public const array TYPES = [self::TYPE_TOGGLE, self::TYPE_SELECT, self::TYPE_MULTISELECT];

    #[Assert\NotBlank(message: 'builder.form.error.required')]
    #[Assert\Length(max: 200)]
    public ?string $label = null;

    #[Assert\Choice(choices: self::TYPES)]
    public string $type = self::TYPE_MULTISELECT;

    #[Assert\NotBlank(message: 'builder.form.error.required')]
    #[Assert\Regex(pattern: '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*$/', message: 'builder.form.error.path')]
    public ?string $path = null;

    /**
     * The codes that the filter offers, one on each line. The form shows them in a select with more than one choice.
     */
    public ?string $codes = null;

    /**
     * The keys of the layers of the filter in the form, one on each line. MapFormMapper changes them into the ids of the layers.
     */
    public ?string $layers = null;

    /**
     * The codes of the filter with their texts, as a JSON object: "values" of the filter in the config.
     */
    public string $values = '{}';

    /**
     * The value in the data for each code, as a JSON object, for example {"true": true}: "codes" of each layer in the config.
     */
    public string $dataValues = '{}';

    /**
     * @return list<string> the keys of the layers of the filter in the form
     */
    public function layerKeys(): array
    {
        return self::lines($this->layers);
    }

    /**
     * @return list<string> the lines of the text that are not empty
     */
    public static function lines(?string $text): array
    {
        return array_values(array_filter(array_map(trim(...), explode("\n", (string) $text)), static fn (string $line): bool => '' !== $line));
    }

    /**
     * The filter needs at least one code with a text.
     */
    #[Assert\Callback]
    public function validateValues(ExecutionContextInterface $context): void
    {
        $values = json_decode($this->values, true);
        if (!\is_array($values) || [] === $values) {
            $context->buildViolation('builder.form.error.filter_values')->atPath('codes')->addViolation();
        }
    }
}
