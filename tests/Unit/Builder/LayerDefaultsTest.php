<?php

declare(strict_types=1);

namespace App\Tests\Unit\Builder;

use App\Builder\DataSetFields;
use App\Builder\FieldSnapshot;
use App\Builder\LayerDefaults;
use App\Enter\EnterClient;
use App\Model\MetadataInterpreter;
use App\Model\ModelCatalog;
use App\Tests\Support\FakeEnter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

final class LayerDefaultsTest extends TestCase
{
    private FakeEnter $enter;

    private LayerDefaults $defaults;

    protected function setUp(): void
    {
        $this->enter = new FakeEnter();
        $this->enter->dataSets = [
            ['id' => 'toilets', 'title' => 'Toiletter'],
            ['id' => 'benches', 'title' => 'Bænke'],
            ['id' => 'osm-bench', 'title' => 'Bænke fra OSM', 'model' => 'Bench', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
        ];
        $client = new EnterClient($this->enter->client());
        $translator = new Translator('da');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['_common.description.label' => 'Beskrivelse', 'Bench.material.label' => 'Materiale', 'Bench.material.values.wood' => 'Træ', 'Bench.direction.label' => 'Retning', 'Bench.direction.unit' => 'grader'], 'da', MetadataInterpreter::DOMAIN);
        $catalog = new ModelCatalog($client, new MetadataInterpreter($translator), new ArrayAdapter(), new NullLogger());

        $this->defaults = new LayerDefaults([
            LayerDefaults::DEFAULT_KEY => ['colour' => '#3661d8'],
            'PublicToilet' => ['colour' => '#6b3fa0', 'icon' => ['name' => 'toilet'], 'row' => ['title' => ['path' => 'name', 'fallback' => 'Toilet']], 'detail' => [['path' => 'description']]],
            'Bench' => ['row' => ['title' => ['path' => 'material'], 'subtitle' => ['path' => 'direction']], 'detail' => [['path' => 'material'], ['path' => 'description', 'label' => 'Om bænken'], ['path' => 'dataProvider', 'label' => 'Dataudbyder']]],
        ], new DataSetFields($client, new ArrayAdapter()), new FieldSnapshot($catalog));
    }

    public function testGivesTheEntryOfTheType(): void
    {
        $layer = $this->defaults->forDataSet('toilets', 'PublicToilet');

        $this->assertEquals((object) [
            'colour' => '#6b3fa0',
            'icon' => (object) ['name' => 'toilet'],
            'row' => (object) ['title' => (object) ['path' => 'name', 'fallback' => 'Toilet']],
            'detail' => [(object) ['path' => 'description']],
        ], $layer);
        // The entry has a title, so the entities of the data set are not read.
        $this->assertSame([], array_filter($this->enter->requests, static fn (string $url): bool => str_contains($url, '/ngsi-ld/')));
    }

    public function testTakesTheLabelsFormatsAndTextsOfTheFieldsFromTheModel(): void
    {
        $layer = $this->defaults->forDataSet('osm-bench', 'Bench');

        // The title of a row has no label, but it gets the texts of the codes.
        $this->assertEquals((object) ['path' => 'material', 'values' => (object) ['wood' => 'Træ', 'metal' => 'metal', 'steel' => 'steel', 'concrete' => 'concrete', 'stone' => 'stone', 'granite' => 'granite', 'plastic' => 'plastic']], $layer->row->title);
        $this->assertEquals((object) ['path' => 'direction', 'label' => 'Retning (grader)', 'format' => 'number'], $layer->row->subtitle);
        $this->assertSame('Materiale', $layer->detail[0]->label);
        // A label in the entry stays, and a field outside the model keeps its own label.
        $this->assertEquals((object) ['path' => 'description', 'label' => 'Om bænken'], $layer->detail[1]);
        $this->assertEquals((object) ['path' => 'dataProvider', 'label' => 'Dataudbyder'], $layer->detail[2]);
    }

    public function testGivesTheDefaultEntryForAnotherTypeWithNameAsTitle(): void
    {
        $this->enter->features['benches'] = [FakeEnter::feature('urn:1', ['material' => 'Træ', 'name' => 'Bænk'])];

        foreach (['ParkingSpot', null] as $type) {
            $layer = $this->defaults->forDataSet('benches', $type);

            $this->assertEquals((object) ['colour' => '#3661d8', 'row' => (object) ['title' => (object) ['path' => 'name']]], $layer);
        }
    }

    public function testUsesTheFirstPropertyAsTitleWithoutName(): void
    {
        $this->enter->features['benches'] = [FakeEnter::feature('urn:1', ['seats' => 2, 'material' => 'Træ'])];

        $this->assertSame('material', $this->defaults->forDataSet('benches', null)->row->title->path);
    }

    public function testGivesNoTitleWithoutProperties(): void
    {
        $this->assertEquals((object) ['colour' => '#3661d8', 'row' => (object) ['title' => new \stdClass()]], $this->defaults->forDataSet('benches', null));
    }

    public function testGivesAllTheEntries(): void
    {
        $this->assertSame([LayerDefaults::DEFAULT_KEY, 'PublicToilet', 'Bench'], array_keys($this->defaults->all()));
    }
}
