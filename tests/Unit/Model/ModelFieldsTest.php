<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Model\FieldDefinition;
use App\Model\FieldKind;
use App\Model\ModelFields;
use PHPUnit\Framework\TestCase;

final class ModelFieldsTest extends TestCase
{
    public function testGivesTheFieldsForEachPart(): void
    {
        $name = new FieldDefinition('name', FieldKind::Text, 'Navn');
        $image = new FieldDefinition('image', FieldKind::Link, 'Billede');
        $tags = new FieldDefinition('annotations', FieldKind::List, 'Bemærkninger');
        $location = new FieldDefinition('location', FieldKind::Location, 'Sted');
        $id = new FieldDefinition('id', FieldKind::Hidden, 'Id');
        $fields = new ModelFields('Bench', '0.0.1', [$name, $image, $tags, $location, $id]);

        $this->assertSame('Bench', $fields->model);
        $this->assertSame('0.0.1', $fields->version);
        $this->assertSame($image, $fields->get('image'));
        $this->assertNull($fields->get('unknown'));
        $this->assertSame([$name, $image, $tags, $location, $id], $fields->all());
        $this->assertSame([$name, $image, $tags], $fields->displayable());
        $this->assertSame([$name], $fields->filterable());
        $this->assertSame([$name, $image, $location], $fields->editable());
    }
}
