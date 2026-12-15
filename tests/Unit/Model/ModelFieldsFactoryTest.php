<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Model\FieldDefinition;
use App\Model\FieldKind;
use App\Model\ModelFieldsFactory;
use App\Model\ModelFields;
use App\Tests\Support\FakeEnter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

/**
 * The tests read the committed metadata files in tests/Fixtures/models/v1,
 * which are copies of the files on staging.
 */
final class ModelFieldsFactoryTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, FieldKind}>
     */
    public static function kinds(): iterable
    {
        yield 'enum' => ['Bench', 'material', FieldKind::Choice];
        yield 'array with enum' => ['Bench', 'hostileArchitecture', FieldKind::MultiChoice];
        yield 'boolean' => ['Bench', 'backrest', FieldKind::Boolean];
        yield 'integer' => ['Bench', 'seats', FieldKind::Number];
        yield 'number' => ['Bench', 'direction', FieldKind::Number];
        yield 'date' => ['Bench', 'checkDate', FieldKind::Date];
        yield 'date and time' => ['OffStreetParking', 'observationDateTime', FieldKind::Date];
        yield 'uri' => ['Bench', 'image', FieldKind::Link];
        yield 'text' => ['Bench', 'name', FieldKind::Text];
        yield 'property of an object' => ['Bench', 'address.streetAddress', FieldKind::Text];
        yield 'array of texts' => ['Bench', 'annotations', FieldKind::List];
        yield 'geo property' => ['Bench', 'location', FieldKind::Location];
        yield 'relationship' => ['ParkingSpot', 'refParkingSite', FieldKind::Hidden];
        yield 'attribute of Enter' => ['Bench', 'sourceId', FieldKind::Hidden];
        yield 'object of Enter' => ['Bench', 'additionalInformation', FieldKind::Hidden];
        yield 'attribute of the broker' => ['Bench', 'dateModified', FieldKind::Hidden];
        yield 'any of' => ['Bench', 'seeAlso', FieldKind::Hidden];
        yield 'array of objects' => ['PublicToilet', 'openingHoursSpecification', FieldKind::Hidden];
    }

    #[DataProvider('kinds')]
    public function testGivesEachAttributeAKind(string $model, string $path, FieldKind $kind): void
    {
        $this->assertSame($kind, $this->field($this->modelFields($model), $path)->kind);
    }

    public function testMakesOneFieldForEachPropertyOfAnObject(): void
    {
        $fields = $this->modelFields('Bench');

        $this->assertNull($fields->get('address'));
        $this->assertSame('Street address', $this->field($fields, 'address.streetAddress')->label);
        $this->assertSame('0.0.1', $fields->version);
    }

    public function testReadsTheCodesTheLimitsAndTheRequiredAttributes(): void
    {
        $bench = $this->modelFields('Bench');

        $this->assertSame(['wood' => 'wood', 'metal' => 'metal', 'steel' => 'steel', 'concrete' => 'concrete', 'stone' => 'stone', 'granite' => 'granite', 'plastic' => 'plastic'], $this->field($bench, 'material')->options);
        $this->assertSame(['slanted', 'separatedSeats', 'spikes', 'other'], array_keys($this->field($bench, 'hostileArchitecture')->options));

        $seats = $this->field($bench, 'seats');
        $this->assertTrue($seats->integer);
        $this->assertSame(1.0, $seats->minimum);
        $direction = $this->field($bench, 'direction');
        $this->assertFalse($direction->integer);
        $this->assertSame(0.0, $direction->minimum);
        $this->assertSame(360.0, $direction->exclusiveMaximum);
        $this->assertNull($direction->maximum);
        $this->assertStringContainsString('degrees clockwise from north', (string) $direction->description);

        $this->assertSame(0.0, $this->field($this->modelFields('OffStreetParking'), 'maximumAllowedHeight')->exclusiveMinimum);
        $this->assertSame(1.0, $this->field($this->modelFields('OffStreetParking'), 'occupancy')->maximum);

        $spot = $this->modelFields('ParkingSpot');
        $this->assertTrue($this->field($spot, 'status')->required);
        $this->assertFalse($this->field($spot, 'name')->required);
    }

    public function testTakesTheTextsOfTheModelThenOfCommonThenFromTheName(): void
    {
        $translator = new Translator('da');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'Bench.material.label' => 'Materiale',
            'Bench.material.values.wood' => 'Træ',
            'Bench.direction.unit' => 'grader',
            '_common.name.label' => 'Navn',
            '_common.material.label' => 'Not used, the model has a text',
            '_common.address.streetAddress.label' => 'Adresse',
        ], 'da', ModelFieldsFactory::DOMAIN);

        $bench = $this->modelFields('Bench', $translator);

        $material = $this->field($bench, 'material');
        $this->assertSame('Materiale', $material->label);
        $this->assertSame('Træ', $material->options['wood']);
        $this->assertSame('metal', $material->options['metal']);
        $this->assertSame('grader', $this->field($bench, 'direction')->unit);
        $this->assertNull($this->field($bench, 'seats')->unit);
        $this->assertSame('Navn', $this->field($bench, 'name')->label);
        $this->assertSame('Adresse', $this->field($bench, 'address.streetAddress')->label);
        $this->assertSame('Hostile architecture', $this->field($bench, 'hostileArchitecture')->label);
    }

    public function testDoesNotUseTheTextsOfTheFallbackLanguage(): void
    {
        $translator = new Translator('en');
        $translator->setFallbackLocales(['da']);
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['Bench.material.label' => 'Materiale'], 'da', ModelFieldsFactory::DOMAIN);

        $this->assertSame('Material', $this->field($this->modelFields('Bench', $translator, 'en'), 'material')->label);
    }

    public function testSkipsAttributesAndCodesThatAreNotValid(): void
    {
        $fields = new ModelFieldsFactory(new Translator('da'))->fromMetadata([
            'model' => 'Test',
            'attributes' => [
                'kind' => ['type' => 'string', 'enum' => ['a', ['not', 'a', 'code'], 2]],
                'empty' => ['type' => 'object', 'properties' => []],
                'odd' => ['type' => 'whatever'],
                'notAnObject' => 'text',
                3 => ['type' => 'string'],
                'contact' => ['type' => 'object', 'properties' => ['email' => ['type' => 'string'], 'broken' => 'text']],
            ],
        ], 'da');

        $this->assertSame('', $fields->version);
        $this->assertSame(['a' => 'a', '2' => '2'], $this->field($fields, 'kind')->options);
        $this->assertSame(FieldKind::Hidden, $this->field($fields, 'empty')->kind);
        $this->assertSame(FieldKind::Hidden, $this->field($fields, 'odd')->kind);
        $this->assertSame(['kind', 'empty', 'odd', 'contact.email'], array_map(static fn (FieldDefinition $field): string => $field->path, $fields->all()));
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function metadataThatIsNotValid(): iterable
    {
        yield 'no model' => [['attributes' => []]];
        yield 'empty model' => [['model' => '', 'attributes' => []]];
        yield 'no attributes' => [['model' => 'Bench']];
    }

    /**
     * @param array<mixed> $metadata
     */
    #[DataProvider('metadataThatIsNotValid')]
    public function testRefusesMetadataWithoutAModelOrAttributes(array $metadata): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ModelFieldsFactory(new Translator('da'))->fromMetadata($metadata, 'da');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function names(): iterable
    {
        yield 'camel case' => ['hostileArchitecture', 'Hostile architecture'];
        yield 'dot path' => ['address.postalCode', 'Postal code'];
        yield 'one word' => ['name', 'Name'];
        yield 'capitals' => ['maximumURLLength', 'Maximum url length'];
        yield 'digits' => ['guard24hours', 'Guard24hours'];
    }

    #[DataProvider('names')]
    public function testMakesATextFromTheName(string $path, string $text): void
    {
        $this->assertSame($text, ModelFieldsFactory::humanize($path));
    }

    private function modelFields(string $model, ?Translator $translator = null, string $locale = 'da'): ModelFields
    {
        $metadata = json_decode((string) file_get_contents(FakeEnter::METADATA_DIR.'/'.$model.'.json'), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($metadata));

        return new ModelFieldsFactory($translator ?? new Translator($locale))->fromMetadata($metadata, $locale);
    }

    private function field(ModelFields $fields, string $path): FieldDefinition
    {
        $field = $fields->get($path);
        $this->assertNotNull($field, $path);

        return $field;
    }
}
