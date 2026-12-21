<?php

namespace App\Services\AiData\Shapes;

use App\Services\AiData\EntityKind;
use BackedEnum;
use Spatie\LaravelData\Data;

/**
 * What one value of a card's figures is, as the AI Engine reads it (ADR-042):
 * how it is written into the card's JSON and the JSON Schema the OpenAPI
 * document gives it. Writer and schema are one object, so the document can't
 * say something the body doesn't do.
 */
abstract class Shape
{
    /** The value as the AI Engine reads it. */
    abstract public function write(mixed $value, Writing $writing): mixed;

    /**
     * Its JSON Schema; the Data it holds go to `$components` and are named
     * by reference.
     *
     * @return array<string, mixed>
     */
    abstract public function schema(Components $components): array;

    /** Whether it holds a table's rows, which a card's `limit` cuts. */
    public function hasRows(): bool
    {
        return false;
    }

    /**
     * A Data object, through its AI transformer. `$entity` says what the
     * row's key is, for a Data class whose rows can be an outlet, a product
     * or neither (a breakdown row: an outlet on its Outlets tab, a channel on
     * its Channels tab).
     *
     * @param  class-string<Data>  $class
     */
    public static function data(string $class, ?EntityKind $entity = null): DataShape
    {
        return new DataShape($class, $entity);
    }

    public static function list(Shape $item): ListShape
    {
        return new ListShape($item);
    }

    /** A table's rows, cut to the card's `limit`, saying how many were left out. */
    public static function rows(Shape $row): RowsShape
    {
        return new RowsShape($row);
    }

    /**
     * Named values. `$sources` reads a value from another key of the array
     * it is written from: `['outlet_token' => 'id']`.
     *
     * @param  array<string, Shape>  $properties
     * @param  array<string, string>  $sources
     */
    public static function object(array $properties, array $sources = []): ObjectShape
    {
        return new ObjectShape($properties, $sources);
    }

    /**
     * Values by key. Keys that are an outlet's or product's id
     * (`$keys`) are written as its Mask Token.
     */
    public static function map(Shape $value, ?EntityKind $keys = null): MapShape
    {
        return new MapShape($value, $keys);
    }

    public static function nullable(Shape $shape): NullableShape
    {
        return new NullableShape($shape);
    }

    public static function oneOf(Shape ...$shapes): OneOfShape
    {
        return new OneOfShape($shapes);
    }

    public static function integer(): ScalarShape
    {
        return new ScalarShape('integer');
    }

    public static function number(): ScalarShape
    {
        return new ScalarShape('number');
    }

    public static function string(): ScalarShape
    {
        return new ScalarShape('string');
    }

    public static function boolean(): ScalarShape
    {
        return new ScalarShape('boolean');
    }

    /** @param class-string<BackedEnum> $class */
    public static function enum(string $class): EnumShape
    {
        return new EnumShape($class);
    }

    /** An outlet's or product's id, written as its Mask Token. */
    public static function token(EntityKind $kind): TokenShape
    {
        return new TokenShape($kind);
    }
}
