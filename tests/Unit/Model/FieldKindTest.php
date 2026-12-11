<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Model\FieldKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FieldKindTest extends TestCase
{
    /**
     * @return iterable<string, array{FieldKind, ?string, bool, bool}>
     */
    public static function kinds(): iterable
    {
        yield 'choice' => [FieldKind::Choice, 'text', true, true];
        yield 'multichoice' => [FieldKind::MultiChoice, 'list', true, true];
        yield 'boolean' => [FieldKind::Boolean, 'boolean', true, true];
        yield 'number' => [FieldKind::Number, 'number', true, true];
        yield 'date' => [FieldKind::Date, 'date', false, true];
        yield 'link' => [FieldKind::Link, 'link', false, true];
        yield 'text' => [FieldKind::Text, 'text', true, true];
        yield 'list' => [FieldKind::List, 'list', false, false];
        yield 'location' => [FieldKind::Location, null, false, true];
        yield 'hidden' => [FieldKind::Hidden, null, false, false];
    }

    #[DataProvider('kinds')]
    public function testTellsWhatEachPartDoesWithTheKind(FieldKind $kind, ?string $format, bool $filterable, bool $editable): void
    {
        $this->assertSame($format, $kind->format());
        $this->assertSame(null !== $format, $kind->isDisplayable());
        $this->assertSame($filterable, $kind->isFilterable());
        $this->assertSame($editable, $kind->isEditable());
    }
}
