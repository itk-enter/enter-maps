<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form;

use App\Builder\Form\FilterData;
use App\Form\FilterType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Forms;

final class FilterTypeTest extends TestCase
{
    public function testKeepsTheCheckedItemsAsOneItemOnEachLine(): void
    {
        // The check boxes of the codes and of the layers send lists.
        $data = $this->submit(['path' => 'material', 'label' => 'Materiale', 'type' => 'select', 'codes' => ['wood', '', 'metal'], 'layers' => ['0', '2'], 'values' => '{"wood":"Træ"}']);

        $this->assertSame(['material', 'Materiale', FilterData::TYPE_SELECT], [$data->path, $data->label, $data->type]);
        $this->assertSame("wood\nmetal", $data->codes);
        $this->assertSame("0\n2", $data->layers);
        $this->assertSame(['0', '2'], $data->layerKeys());
        $this->assertSame('{"wood":"Træ"}', $data->values);
        $this->assertSame('{}', $data->dataValues);
    }

    public function testKeepsTheLinesOfTheHiddenFields(): void
    {
        $data = $this->submit(['path' => 'backrest', 'type' => 'toggle', 'codes' => '', 'layers' => "0\n 1 \n"]);

        $this->assertSame(['0', '1'], $data->layerKeys());
        $this->assertSame([], FilterData::lines($data->codes));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function submit(array $values): FilterData
    {
        $form = Forms::createFormFactory()->create(FilterType::class);
        $form->submit($values);

        $this->assertTrue($form->isSynchronized());
        $data = $form->getData();
        $this->assertInstanceOf(FilterData::class, $data);

        return $data;
    }
}
