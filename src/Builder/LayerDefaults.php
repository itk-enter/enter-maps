<?php

declare(strict_types=1);

namespace App\Builder;

use App\Model\FieldDefinition;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The default values of a new layer in the map form, from the parameter
 * app.layer_defaults in config/packages/map_layer_defaults.yaml. The key of
 * an entry is the NGSI-LD type of a data set, or "_default" for the other
 * data sets. All data sets of a type have the same properties, so the same
 * fields apply to each of them.
 *
 * An entry gives the fields and their order. If the data set has a data
 * model on Enter, a field of the model gets its label, format and texts of
 * the codes from the model (see FieldSnapshot). A field that is not in the
 * model needs its own label in the entry.
 *
 * If the entry has no path for the title, the title is the field "name" of
 * the model, if the model has it. Else the editor selects the title.
 *
 * Example: with the entry "PublicToilet: {colour: '#6b3fa0'}",
 * forDataSet('merged-public-toilets', 'PublicToilet') gives the layer
 * {"colour": "#6b3fa0", "row": {"title": {"path": "name"}}}.
 */
final readonly class LayerDefaults
{
    public const string DEFAULT_KEY = '_default';

    /**
     * @param array<string, array<string, mixed>> $defaults the entry of each type, keyed by type
     */
    public function __construct(
        #[Autowire(param: 'app.layer_defaults')]
        private array $defaults,
        private FieldSnapshot $snapshot,
    ) {
    }

    /**
     * @param string|null $type     the NGSI-LD type of the data set, or null if Enter does not give it
     * @param string      $language the language of the texts of the model, e.g. "da"
     *
     * @return \stdClass a layer of the map configuration, without id, dataSet and label
     */
    public function forDataSet(string $dataSetId, ?string $type, string $language = 'da'): \stdClass
    {
        $entry = $this->defaults[$type ?? self::DEFAULT_KEY] ?? $this->defaults[self::DEFAULT_KEY] ?? [];
        /** @var \stdClass $layer */
        $layer = json_decode(json_encode((object) $entry, \JSON_THROW_ON_ERROR), false, 512, \JSON_THROW_ON_ERROR);

        $fields = $this->snapshot->fieldsOf($dataSetId, $language);
        $layer->row ??= new \stdClass();
        $layer->row->title ??= new \stdClass();
        if (!isset($layer->row->title->path) && FieldSnapshot::displayable($fields, 'name') instanceof FieldDefinition) {
            $layer->row->title->path = 'name';
        }

        $this->snapshot->completeLayer($layer, $fields);

        return $layer;
    }

    /**
     * @return array<string, array<string, mixed>> the entry of each type, keyed by type
     */
    public function all(): array
    {
        return $this->defaults;
    }
}
