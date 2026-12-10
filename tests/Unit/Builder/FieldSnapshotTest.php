<?php

declare(strict_types=1);

namespace App\Tests\Unit\Builder;

use App\Builder\FieldSnapshot;
use App\Enter\EnterClient;
use App\Model\FieldDefinition;
use App\Model\FieldKind;
use App\Model\MetadataInterpreter;
use App\Model\ModelCatalog;
use App\Tests\Support\FakeEnter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

final class FieldSnapshotTest extends TestCase
{
    private const array MATERIALS = ['wood' => 'Træ', 'metal' => 'metal', 'steel' => 'steel', 'concrete' => 'concrete', 'stone' => 'stone', 'granite' => 'granite', 'plastic' => 'plastic'];

    private FieldSnapshot $snapshot;

    protected function setUp(): void
    {
        $enter = new FakeEnter();
        $enter->dataSets = [
            ['id' => 'osm-bench', 'title' => 'Bænke', 'model' => 'Bench', 'model_version' => '0.0.1', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
            ['id' => 'benches', 'title' => 'Bænke uden model'],
        ];
        $translator = new Translator('da');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'Bench.material.label' => 'Materiale',
            'Bench.material.values.wood' => 'Træ',
            'Bench.direction.label' => 'Retning',
            'Bench.direction.unit' => 'grader',
            'Bench.seats.label' => 'Siddepladser',
            '_common.name.label' => 'Navn',
        ], 'da', MetadataInterpreter::DOMAIN);
        $translator->addResource('array', ['Bench.material.label' => 'Material', 'Bench.material.values.wood' => 'Wood'], 'en', MetadataInterpreter::DOMAIN);
        $catalog = new ModelCatalog(new EnterClient($enter->client()), new MetadataInterpreter($translator), new ArrayAdapter(), new NullLogger());
        $this->snapshot = new FieldSnapshot($catalog);
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function locales(): iterable
    {
        yield 'Danish' => ['da-DK', 'da'];
        yield 'English' => ['en-GB', 'en'];
        yield 'another language' => ['de-DE', 'da'];
        yield 'no locale' => [null, 'da'];
    }

    #[DataProvider('locales')]
    public function testGivesTheLanguageOfTheTexts(?string $locale, string $language): void
    {
        $this->assertSame($language, FieldSnapshot::language($locale));
    }

    public function testAddsTheUnitToTheLabel(): void
    {
        $this->assertSame('Retning (grader)', FieldSnapshot::label(new FieldDefinition('direction', FieldKind::Number, 'Retning', unit: 'grader')));
        $this->assertSame('Navn', FieldSnapshot::label(new FieldDefinition('name', FieldKind::Text, 'Navn')));
    }

    public function testGivesTheFieldsOfADataSetOnlyWithAModel(): void
    {
        $this->assertSame('Bench', $this->snapshot->fieldsOf('osm-bench', 'da')?->model);
        $this->assertNull($this->snapshot->fieldsOf('benches', 'da'));
        $this->assertNull($this->snapshot->fieldsOf(null, 'da'));
        $this->assertNull($this->snapshot->fieldsOf('', 'da'));

        $fields = $this->snapshot->fieldsOf('osm-bench', 'da');
        $this->assertSame('material', FieldSnapshot::displayable($fields, 'material')?->path);
        $this->assertNull(FieldSnapshot::displayable($fields, 'location'), 'The map shows the location as the marker.');
        $this->assertNull(FieldSnapshot::displayable($fields, 'unknown'));
        $this->assertNull(FieldSnapshot::displayable($fields, null));
    }

    public function testWritesTheFormatsAndTheTextsOfTheModelIntoTheConfig(): void
    {
        $config = json_decode((string) json_encode([
            'locale' => 'da-DK',
            'layers' => [
                'not a layer',
                ['dataSet' => 'benches', 'row' => ['title' => ['path' => 'material']]],
                [
                    'dataSet' => 'osm-bench',
                    'row' => ['title' => ['path' => 'material'], 'subtitle' => ['path' => 'direction', 'label' => 'Retning', 'format' => 'list']],
                    'detail' => [
                        ['path' => 'name', 'format' => 'list', 'values' => ['a' => 'b']],
                        ['path' => 'material', 'label' => 'Bænkens materiale', 'values' => ['wood' => 'Egetræ']],
                        ['path' => 'leisure', 'label' => 'Fritid', 'values' => ['park' => 'Park']],
                    ],
                ],
            ],
        ]), false);
        \assert($config instanceof \stdClass);

        $this->snapshot->applyToConfig($config);

        $this->assertEquals(json_decode('{"dataSet": "benches", "row": {"title": {"path": "material"}}}'), $config->layers[1], 'A layer without a model does not change.');
        $layer = $config->layers[2];
        $this->assertEquals((object) ['name' => 'Bench', 'version' => '0.0.1'], $layer->model);
        $this->assertEquals((object) ['path' => 'material', 'values' => (object) self::MATERIALS], $layer->row->title);
        $this->assertEquals((object) ['path' => 'direction', 'label' => 'Retning', 'format' => 'number'], $layer->row->subtitle);
        // A text field has no format and no texts of codes.
        $this->assertEquals((object) ['path' => 'name'], $layer->detail[0]);
        // The label of the editor stays, but the texts come from the model again.
        $this->assertEquals((object) ['path' => 'material', 'label' => 'Bænkens materiale', 'values' => (object) self::MATERIALS], $layer->detail[1]);
        // A path outside the model does not change.
        $this->assertEquals((object) ['path' => 'leisure', 'label' => 'Fritid', 'values' => (object) ['park' => 'Park']], $layer->detail[2]);
    }

    public function testUsesTheLanguageOfTheMap(): void
    {
        $config = (object) ['locale' => 'en-GB', 'layers' => [(object) ['dataSet' => 'osm-bench', 'row' => (object) ['title' => (object) ['path' => 'material']]]]];

        $this->snapshot->applyToConfig($config);

        $this->assertSame('Wood', $config->layers[0]->row->title->values->wood);
    }

    public function testCompletesTheFieldsOfANewLayer(): void
    {
        $fields = $this->snapshot->fieldsOf('osm-bench', 'da');
        $layer = (object) ['detail' => [(object) ['path' => 'material'], (object) ['path' => 'seats', 'label' => 'Pladser']]];

        $this->snapshot->completeLayer($layer, $fields);

        // Without a title, the first field of the detail view also gets a label.
        $this->assertEquals((object) ['path' => 'material', 'label' => 'Materiale', 'values' => (object) self::MATERIALS], $layer->detail[0]);
        $this->assertEquals((object) ['path' => 'seats', 'label' => 'Pladser', 'format' => 'number'], $layer->detail[1]);

        $unchanged = (object) ['detail' => [(object) ['path' => 'material']]];
        $this->snapshot->completeLayer($unchanged, null);
        $this->assertEquals((object) ['detail' => [(object) ['path' => 'material']]], $unchanged);
    }

    public function testUpdatesTheValuesOfTheFormWhenTheEditorSelectsAPath(): void
    {
        $layer = [
            'dataSet' => 'osm-bench',
            'title' => ['path' => 'material', 'fallback' => '', 'extra' => '{}'],
            'subtitle' => ['path' => 'direction', 'label' => '', 'format' => 'text', 'fallback' => '', 'extra' => '{}'],
            'detail' => [
                ['path' => 'material', 'label' => 'Retning (grader)', 'format' => 'text', 'extra' => '{"other":1}'],
                ['path' => 'seats', 'label' => 'Mine pladser', 'format' => 'text', 'extra' => '{}'],
                ['path' => 'leisure', 'label' => 'Fritid', 'format' => 'text', 'extra' => (string) json_encode(['values' => self::MATERIALS])],
                ['path' => 'leisure', 'label' => 'Fritid', 'format' => 'text', 'extra' => '{"values":{"park":"Park"}}'],
                ['path' => 'name', 'label' => 'Navn', 'format' => 'list', 'extra' => 'not JSON'],
                'not a field',
            ],
        ];

        $values = $this->snapshot->applyToFormValues($layer, 'da');

        // The title has no label and no format in the form.
        $this->assertSame(['path' => 'material', 'fallback' => '', 'extra' => json_encode(['values' => self::MATERIALS], \JSON_UNESCAPED_UNICODE)], $values['title']);
        $this->assertSame('Retning (grader)', $values['subtitle']['label']);
        $this->assertSame('number', $values['subtitle']['format']);
        // The label of another field of the model was automatic, so it changes.
        $this->assertSame('Materiale', $values['detail'][0]['label']);
        $this->assertSame(['other' => 1, 'values' => self::MATERIALS], json_decode($values['detail'][0]['extra'], true));
        // A label that the editor typed stays.
        $this->assertSame('Mine pladser', $values['detail'][1]['label']);
        $this->assertSame('number', $values['detail'][1]['format']);
        // A path outside the model loses the texts of a field of the model, but keeps its own.
        $this->assertSame('{}', $values['detail'][2]['extra']);
        $this->assertSame('{"values":{"park":"Park"}}', $values['detail'][3]['extra']);
        $this->assertSame(['path' => 'name', 'label' => 'Navn', 'format' => 'text', 'extra' => '{}'], $values['detail'][4]);
        $this->assertSame('not a field', $values['detail'][5]);
    }

    public function testDoesNotChangeTheValuesOfALayerWithoutAModel(): void
    {
        $layer = ['dataSet' => 'benches', 'detail' => [['path' => 'material', 'label' => '', 'format' => 'text', 'extra' => '{}']]];

        $this->assertSame($layer, $this->snapshot->applyToFormValues($layer, 'da'));
        $this->assertSame(['dataSet' => ''], $this->snapshot->applyToFormValues(['dataSet' => ''], 'da'));
    }
}
