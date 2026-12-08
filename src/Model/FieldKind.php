<?php

declare(strict_types=1);

namespace App\Model;

/**
 * The kind of a field of a data model. MetadataInterpreter gives each
 * attribute in the metadata of Enter one kind. The kind tells how the map
 * shows the value, which filters the builder offers, and which input the
 * contribution form shows.
 */
enum FieldKind: string
{
    /** A text with a fixed list of codes ("enum"). */
    case Choice = 'choice';

    /** A list of codes from a fixed list ("items.enum"). */
    case MultiChoice = 'multichoice';

    case Boolean = 'boolean';

    /** A number or an integer. */
    case Number = 'number';

    /** A date, or a date and a time. */
    case Date = 'date';

    /** A URL. */
    case Link = 'link';

    /** A text without a fixed list of codes. */
    case Text = 'text';

    /** A list of texts or numbers without a fixed list of codes. */
    case List = 'list';

    /** The position of the entity. The map shows it as the marker. */
    case Location = 'location';

    /** An attribute that the builder and the form do not offer, for example a relation or an attribute of Enter. */
    case Hidden = 'hidden';

    /**
     * The format of config ("format" of a field) that shows the value on the map.
     *
     * @return string|null the format, or null if the map does not show the kind as a field
     */
    public function format(): ?string
    {
        return match ($this) {
            self::Choice, self::Text => 'text',
            self::MultiChoice, self::List => 'list',
            self::Boolean => 'boolean',
            self::Number => 'number',
            self::Date => 'date',
            self::Link => 'link',
            self::Location, self::Hidden => null,
        };
    }

    /**
     * Whether the builder offers the field for the list row and the detail view.
     */
    public function isDisplayable(): bool
    {
        return null !== $this->format();
    }

    /**
     * Whether the builder offers the field in a filter.
     */
    public function isFilterable(): bool
    {
        return \in_array($this, [self::Choice, self::MultiChoice, self::Boolean, self::Number, self::Text], true);
    }

    /**
     * Whether the contribution form shows an input for the field.
     */
    public function isEditable(): bool
    {
        return !\in_array($this, [self::List, self::Hidden], true);
    }
}
