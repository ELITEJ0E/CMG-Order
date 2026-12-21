<?php

namespace App\Services\AiData\Transformers;

use App\Services\AiData\Shapes\Shape;
use BackedEnum;
use Illuminate\Support\Str;
use LogicException;
use ReflectionClass;
use ReflectionProperty;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Enums\DataTypeKind;
use Spatie\LaravelData\Support\DataConfig;
use Spatie\LaravelData\Support\Types\NamedType;

/**
 * A Data property's Shape and description, read from laravel-data's class
 * metadata and the property's docblock (research.md §7: as
 * spatie/typescript-transformer reads them). A type it can't read (a union,
 * a list of arrays) is declared on the transformer instead.
 */
final class PropertyShape
{
    private const SCALARS = ['int' => 'integer', 'float' => 'number', 'string' => 'string', 'bool' => 'boolean'];

    /** @param class-string<Data> $class */
    public static function of(string $class, string $property): Shape
    {
        $properties = app(DataConfig::class)->getDataClass($class)->properties;
        $type = ($properties[$property] ?? throw new LogicException("{$class} has no property {$property}."))->type;

        $shape = match (true) {
            $type->kind === DataTypeKind::DataObject && $type->type instanceof NamedType => Shape::data($type->dataClass),
            $type->kind->isDataCollectable() && $type->dataClass !== null => self::iterable(Shape::data($type->dataClass), $type->iterableKeyType),
            $type->kind === DataTypeKind::Array && isset(self::SCALARS[$type->iterableItemType ?? '']) => self::iterable(
                self::scalar($type->iterableItemType),
                $type->iterableKeyType,
            ),
            $type->kind === DataTypeKind::Default && $type->type instanceof NamedType => self::named($type->type->name),
            default => null,
        } ?? throw new LogicException("Declare the AI shape of {$class}::\${$property}: its type can't be read.");

        return $type->isNullable ? Shape::nullable($shape) : $shape;
    }

    /** The property's own words: its docblock, or its constructor @param's, without the type. */
    public static function description(string $class, string $property): ?string
    {
        $doc = (new ReflectionProperty($class, $property))->getDocComment() ?: null;
        $text = $doc === null ? null : self::text($doc);

        if ($text !== null && $text !== '') {
            return self::snakeNames($text);
        }

        $constructor = (new ReflectionClass($class))->getConstructor()?->getDocComment() ?: '';

        if (preg_match('/@param\s+(.+?)\s+\$'.preg_quote($property, '/').'\b([^@]*)/s', $constructor, $match)) {
            $text = self::clean($match[2]);

            return $text === '' ? null : self::snakeNames($text);
        }

        return null;
    }

    /** A class's docblock, as one paragraph. */
    public static function classDescription(string $class): ?string
    {
        $doc = (new ReflectionClass($class))->getDocComment() ?: null;

        if ($doc === null) {
            return null;
        }

        $text = self::clean(preg_replace('/^\s*\*?\s*@.*$/m', '', $doc) ?? '');

        return $text === '' ? null : self::snakeNames($text);
    }

    private static function iterable(Shape $item, ?string $keyType): Shape
    {
        return $keyType === 'string' ? Shape::map($item) : Shape::list($item);
    }

    private static function scalar(string $type): Shape
    {
        return match (self::SCALARS[$type]) {
            'integer' => Shape::integer(),
            'number' => Shape::number(),
            'string' => Shape::string(),
            'boolean' => Shape::boolean(),
        };
    }

    private static function named(string $name): ?Shape
    {
        if (isset(self::SCALARS[$name])) {
            return self::scalar($name);
        }

        return is_subclass_of($name, BackedEnum::class) ? Shape::enum($name) : null;
    }

    /** A property docblock's words, its `@var` type taken off. */
    private static function text(string $doc): string
    {
        $doc = self::clean($doc);

        if (! str_starts_with($doc, '@var')) {
            return preg_replace('/\s*@\w+.*$/s', '', $doc) ?? '';
        }

        // The type runs to the first space outside its brackets.
        $depth = 0;
        $length = strlen($doc);

        for ($i = 4; $i < $length; $i++) {
            $char = $doc[$i];
            $depth += match ($char) {
                '<', '{', '(' => 1,
                '>', '}', ')' => -1,
                default => 0,
            };

            if ($depth === 0 && $i > 5 && ctype_space($char)) {
                return trim(substr($doc, $i));
            }
        }

        return '';
    }

    /** A docblock names properties as PHP does (`sharePct`); the AI Engine reads them as written (`share_pct`). */
    private static function snakeNames(string $text): string
    {
        return preg_replace_callback(
            '/`([a-z][a-z0-9]*[A-Z][A-Za-z0-9]*)`/',
            fn (array $match): string => '`'.Str::snake($match[1]).'`',
            $text,
        ) ?? $text;
    }

    private static function clean(string $doc): string
    {
        $doc = preg_replace(['#^\s*/\*\*#', '#\*/\s*$#', '/^\s*\*\s?/m'], '', $doc) ?? '';

        return trim(preg_replace('/\s+/', ' ', $doc) ?? '');
    }
}
