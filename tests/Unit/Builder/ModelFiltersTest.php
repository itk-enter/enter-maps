<?php

declare(strict_types=1);

namespace App\Tests\Unit\Builder;

use App\Builder\FieldSnapshot;
use App\Builder\Form\FilterData;
use App\Builder\ModelFilters;
use App\Enter\EnterClient;
use App\Model\ModelCatalog;
use App\Model\ModelFieldsFactory;
use App\Tests\Support\FakeEnter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

final class ModelFiltersTest extends TestCase
{
    /**
     * Two layers of benches, a layer of toilets and a layer without a model.
     */
    private const array LAYERS = [
        0 => ['dataSet' => 'osm-bench', 'label' => 'Bænke'],
        2 => ['dataSet' => 'park-bench', 'label' => ''],
        3 => ['dataSet' => 'toilets', 'label' => 'Toiletter'],
        4 => ['dataSet' => 'benches', 'label' => 'Uden model'],
    ];

    private ModelFilters $filters;

    protected function setUp(): void
    {
        $enter = new FakeEnter();
        $enter->dataSets = [
            ['id' => 'osm-bench', 'title' => 'Bænke', 'model' => 'Bench', 'model_version' => '0.0.1', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
            ['id' => 'park-bench', 'title' => 'Parkbænke', 'model' => 'Bench', 'model_version' => '0.0.1', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
            ['id' => 'toilets', 'title' => 'Toiletter', 'model' => 'PublicToilet', 'model_version' => '0.0.1', 'metadata_url' => 'https://enter.example.org/models/v1/PublicToilet.json'],
            ['id' => 'benches', 'title' => 'Bænke uden model'],
        ];
        $translator = new Translator('da');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'Bench.material.label' => 'Materiale',
            'Bench.material.values.wood' => 'Træ',
            'Bench.backrest.label' => 'Ryglæn',
        ], 'da', ModelFieldsFactory::DOMAIN);
        $catalog = new ModelCatalog(new EnterClient($enter->client()), new ModelFieldsFactory($translator), new ArrayAdapter(), new NullLogger());
        $this->filters = new ModelFilters(new FieldSnapshot($catalog));
    }

    public function testOffersTheFieldsWithCodesAndTheYesNoFieldsOfAllModels(): void
    {
        $paths = array_column($this->filters->choices(self::LAYERS, 'da'), 'label', 'path');

        $this->assertSame('Materiale', $paths['material']);
        $this->assertSame('Ryglæn', $paths['backrest']);
        $this->assertArrayHasKey('hostileArchitecture', $paths);
        $this->assertArrayHasKey('genderCategory', $paths);
        // No numbers, texts or dates.
        $this->assertArrayNotHasKey('seats', $paths);
        $this->assertArrayNotHasKey('name', $paths);
        $this->assertArrayNotHasKey('checkDate', $paths);
        $this->assertSame([], $this->filters->choices([4 => self::LAYERS[4]], 'da'));
    }

    public function testGivesTheLayersThatHaveTheField(): void
    {
        // A layer without a label shows its key.
        $target = $this->filters->target(self::LAYERS, 'material', 'da');
        $this->assertNotNull($target);
        $this->assertSame('material', $target['field']->path);
        $this->assertSame([0 => 'Bænke', 2 => '2'], $target['layers']);

        $target = $this->filters->target(self::LAYERS, 'genderCategory', 'da');
        $this->assertNotNull($target);
        $this->assertSame([3 => 'Toiletter'], $target['layers']);

        $this->assertNull($this->filters->target(self::LAYERS, 'seats', 'da'));
        $this->assertNull($this->filters->target(self::LAYERS, 'unknown', 'da'));
        $this->assertNull($this->filters->target(self::LAYERS, '', 'da'));
        $this->assertNull($this->filters->target(self::LAYERS, null, 'da'));
    }

    public function testFillsAFilterOnAFieldWithCodes(): void
    {
        $filter = $this->filters->applyToFormValues(['path' => 'material', 'type' => FilterData::TYPE_SELECT, 'codes' => "wood\nunknown\nmetal", 'layers' => ['2', '9']], self::LAYERS, 'da');

        // A filter of the type "select" from the JSON step stays "select".
        $this->assertSame(FilterData::TYPE_SELECT, $filter['type']);
        $this->assertSame('Materiale', $filter['label']);
        $this->assertSame("wood\nmetal", $filter['codes']);
        $this->assertSame('{"wood":"Træ","metal":"metal"}', $filter['values']);
        $this->assertSame('{}', $filter['dataValues']);
        // The filter applies to all the layers with the field.
        $this->assertSame("0\n2", $filter['layers']);
    }

    public function testSelectsAllCodesIfNoneIsSelected(): void
    {
        $filter = $this->filters->applyToFormValues(['path' => 'material', 'label' => 'Materialet', 'type' => FilterData::TYPE_TOGGLE, 'codes' => [], 'layers' => ''], self::LAYERS, 'da');

        $this->assertSame(FilterData::TYPE_MULTISELECT, $filter['type'], 'A field with codes cannot be a toggle.');
        $this->assertSame('Materialet', $filter['label'], 'A label that the editor typed stays.');
        $this->assertSame(['wood', 'metal', 'steel', 'concrete', 'stone', 'granite', 'plastic'], FilterData::lines($filter['codes']));
        $this->assertSame("0\n2", $filter['layers']);
    }

    public function testGivesAListOfCodesTheTypeMultiselect(): void
    {
        $filter = $this->filters->applyToFormValues(['path' => 'hostileArchitecture', 'type' => FilterData::TYPE_SELECT], self::LAYERS, 'da');

        $this->assertSame(FilterData::TYPE_MULTISELECT, $filter['type']);
    }

    public function testFillsAFilterOnAYesNoField(): void
    {
        $filter = $this->filters->applyToFormValues(['path' => 'backrest', 'type' => FilterData::TYPE_MULTISELECT, 'codes' => 'wood'], self::LAYERS, 'da');

        $this->assertSame(FilterData::TYPE_TOGGLE, $filter['type']);
        $this->assertSame('', $filter['codes']);
        $this->assertSame('{"true":"Ryglæn"}', $filter['values']);
        $this->assertSame('{"true":true}', $filter['dataValues']);
        $this->assertSame("0\n2", $filter['layers']);
    }

    public function testDoesNotChangeAFilterOutsideTheModels(): void
    {
        $filter = ['path' => 'fee', 'type' => FilterData::TYPE_SELECT, 'values' => '{"no":"Gratis"}', 'layers' => '4'];

        $this->assertSame($filter, $this->filters->applyToFormValues($filter, self::LAYERS, 'da'));
    }
}
