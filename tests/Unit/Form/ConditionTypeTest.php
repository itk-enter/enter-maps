<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form;

use App\Builder\Form\ConditionData;
use App\Form\ConditionType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Forms;

final class ConditionTypeTest extends TestCase
{
    public function testKeepsTheCheckedCodesAsOneCodeOnEachLine(): void
    {
        // The check boxes of the codes send a list.
        $data = $this->submit(['path' => 'material', 'operator' => 'in', 'type' => 'text', 'values' => ['wood', 'metal']]);

        $this->assertSame("wood\nmetal", $data->values);
    }

    public function testKeepsTheLinesOfATextField(): void
    {
        $data = $this->submit(['path' => 'name', 'operator' => 'in', 'type' => 'text', 'values' => "Dokk1\nRådhuset"]);

        $this->assertSame("Dokk1\nRådhuset", $data->values);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function submit(array $values): ConditionData
    {
        $form = Forms::createFormFactory()->create(ConditionType::class);
        $form->submit($values);

        $this->assertTrue($form->isSynchronized());
        $data = $form->getData();
        $this->assertInstanceOf(ConditionData::class, $data);

        return $data;
    }
}
