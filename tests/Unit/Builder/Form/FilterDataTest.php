<?php

declare(strict_types=1);

namespace App\Tests\Unit\Builder\Form;

use App\Builder\Form\FilterData;
use App\Builder\Form\LayerData;
use App\Builder\Form\MapData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validation;

final class FilterDataTest extends TestCase
{
    /**
     * @param array<string, string|null> $values
     * @param array<string, string>      $errors the message of each error, with the property path as key
     */
    #[DataProvider('filters')]
    public function testValidatesTheFilterAndItsLayers(array $values, array $errors): void
    {
        $filter = new FilterData();
        $filter->label = 'Materiale';
        $filter->path = 'material';
        $filter->layers = "0\n2";
        $filter->values = '{"wood":"Træ"}';
        foreach ($values as $property => $value) {
            $filter->{$property} = $value;
        }
        $map = new MapData();
        $map->title = 'Bænke';
        $map->layers = [0 => $this->layer(), 2 => $this->layer()];
        $map->filters = [$filter];

        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($map);

        $actual = [];
        foreach ($violations as $violation) {
            /* @var ConstraintViolationInterface $violation */
            $actual[$violation->getPropertyPath()] = $violation->getMessageTemplate();
        }
        $this->assertSame($errors, $actual);
    }

    /**
     * @return iterable<string, array{array<string, string|null>, array<string, string>}>
     */
    public static function filters(): iterable
    {
        yield 'a filter' => [[], []];
        yield 'no label' => [['label' => ''], ['filters[0].label' => 'builder.form.error.required']];
        yield 'no field' => [['path' => null], ['filters[0].path' => 'builder.form.error.required']];
        yield 'no codes' => [['values' => '{}'], ['filters[0].codes' => 'builder.form.error.filter_values']];
        yield 'no layer' => [['layers' => ''], ['filters[0].layers' => 'builder.form.error.filter_layers']];
        yield 'a layer that the form does not have' => [['layers' => "0\n1"], ['filters[0].layers' => 'builder.form.error.filter_layers']];
    }

    private function layer(): LayerData
    {
        $layer = new LayerData();
        $layer->dataSet = 'benches';
        $layer->label = 'Bænke';
        $layer->title->path = 'name';

        return $layer;
    }
}
