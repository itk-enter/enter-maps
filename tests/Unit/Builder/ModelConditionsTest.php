<?php

declare(strict_types=1);

namespace App\Tests\Unit\Builder;

use App\Builder\Form\ConditionData;
use App\Builder\ModelConditions;
use App\Model\FieldDefinition;
use App\Model\FieldKind;
use App\Model\ModelFields;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModelConditionsTest extends TestCase
{
    private ModelFields $fields;

    protected function setUp(): void
    {
        $this->fields = new ModelFields('Bench', '0.0.1', [
            new FieldDefinition('material', FieldKind::Choice, 'Materiale', ['wood' => 'Træ']),
            new FieldDefinition('hostileArchitecture', FieldKind::MultiChoice, 'Afvisende design', ['spikes' => 'Pigge']),
            new FieldDefinition('backrest', FieldKind::Boolean, 'Ryglæn'),
            new FieldDefinition('seats', FieldKind::Number, 'Siddepladser', integer: true, minimum: 1),
            new FieldDefinition('name', FieldKind::Text, 'Navn'),
            new FieldDefinition('checkDate', FieldKind::Date, 'Senest kontrolleret'),
        ]);
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function kinds(): iterable
    {
        yield 'choice' => ['material', ['=', '<>', 'in', 'isNull'], ConditionData::TYPE_TEXT];
        yield 'multichoice' => ['hostileArchitecture', ['=', 'in', 'isNull'], ConditionData::TYPE_TEXT];
        yield 'boolean' => ['backrest', ['=', 'isNull'], ConditionData::TYPE_BOOLEAN];
        yield 'number' => ['seats', ['=', '<>', '<', '<=', '>', '>=', 'isNull'], ConditionData::TYPE_NUMBER];
        yield 'text' => ['name', ['=', '<>', 'in', 'isNull'], ConditionData::TYPE_TEXT];
    }

    /**
     * @param list<string> $operators
     */
    #[DataProvider('kinds')]
    public function testGivesTheOperatorsAndTheTypeOfEachKind(string $path, array $operators, string $type): void
    {
        $field = ModelConditions::field($this->fields, $path);

        $this->assertNotNull($field);
        $this->assertSame($operators, ModelConditions::operators($field));
        $this->assertSame($type, ModelConditions::type($field));
        $this->assertSame([], array_diff(ModelConditions::operators($field), ConditionData::OPERATORS));
    }

    public function testGivesOnlyAFieldThatAFilterCanUse(): void
    {
        $this->assertNull(ModelConditions::field($this->fields, 'checkDate'));
        $this->assertNull(ModelConditions::field($this->fields, 'unknown'));
        $this->assertNull(ModelConditions::field($this->fields, ''));
        $this->assertNull(ModelConditions::field($this->fields, null));
        $this->assertNull(ModelConditions::field(null, 'material'));
        $this->assertSame([], ModelConditions::operators(new FieldDefinition('checkDate', FieldKind::Date, 'Dato')));
    }

    public function testGivesAConditionOnAFieldOfTheModelItsTypeAndAnOperatorThatFits(): void
    {
        $condition = ModelConditions::applyToFormValues(['path' => 'seats', 'operator' => '>=', 'type' => ConditionData::TYPE_TEXT], $this->fields);
        $this->assertSame(['path' => 'seats', 'operator' => '>=', 'type' => ConditionData::TYPE_NUMBER], $condition);

        $condition = ModelConditions::applyToFormValues(['path' => 'material', 'operator' => '<', 'type' => ConditionData::TYPE_NUMBER], $this->fields);
        $this->assertSame(['path' => 'material', 'operator' => '=', 'type' => ConditionData::TYPE_TEXT], $condition);
    }

    public function testKeepsOneCodeOnEachLineFromTheCheckBoxes(): void
    {
        $condition = ModelConditions::applyToFormValues(['path' => 'material', 'operator' => 'in', 'values' => ['wood', '', 'metal', 3]], $this->fields);

        $this->assertSame("wood\nmetal", $condition['values']);
        $this->assertSame("wood\nmetal", ModelConditions::lines(['wood', 'metal']));
    }

    public function testDoesNotChangeAConditionOutsideTheModel(): void
    {
        $condition = ['path' => 'leisure', 'operator' => '<', 'type' => ConditionData::TYPE_NUMBER, 'values' => ['a', 'b']];

        $this->assertSame(['path' => 'leisure', 'operator' => '<', 'type' => ConditionData::TYPE_NUMBER, 'values' => "a\nb"], ModelConditions::applyToFormValues($condition, $this->fields));
        $this->assertSame(['path' => 'material', 'operator' => '<'], ModelConditions::applyToFormValues(['path' => 'material', 'operator' => '<'], null));
    }
}
