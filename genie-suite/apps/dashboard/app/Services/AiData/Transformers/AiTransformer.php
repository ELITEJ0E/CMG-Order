<?php

namespace App\Services\AiData\Transformers;

use App\Services\AiData\EntityKind;
use App\Services\AiData\Shapes\Components;
use App\Services\AiData\Shapes\Shape;
use App\Services\AiData\Shapes\Writing;
use Illuminate\Support\Str;
use LogicException;
use Spatie\LaravelData\Data;

/**
 * What the AI Engine reads of one Data class (ADR-042, plan B): an allowlist
 * at the external boundary. Only the properties it lists are written, under
 * their snake_case names, so a property added to the Data for a page never
 * reaches the AI Engine until it is listed here. An outlet or product is
 * written as its Mask Token, never its id or name.
 */
final class AiTransformer
{
    /** @var array<string, Shape> by property */
    private array $fields = [];

    /** @var array<string, Shape> by property: a KPI Card's series, left out with `detail=summary` */
    private array $series = [];

    /** The rows' fixed kind; null with `$keyed` for rows whose card says. */
    private ?EntityKind $kind = null;

    private ?string $idProperty = null;

    private ?string $nameProperty = null;

    private bool $keyed = false;

    /** @param class-string<Data> $class */
    private function __construct(public readonly string $class) {}

    /** @param class-string<Data> $class */
    public static function of(string $class): self
    {
        return new self($class);
    }

    /**
     * The properties written, each as its type reads, or as the Shape given
     * where it can't be read (`'notes' => Shape::…`).
     *
     * @param  array<int|string, string|Shape>  $fields
     */
    public function fields(array $fields): self
    {
        $this->fields = [...$this->fields, ...$this->resolve($fields)];

        return $this;
    }

    /**
     * Series written only where the card asks for them: always on a trend
     * card, on a KPI Card only with `detail=series`.
     *
     * @param  array<int|string, string|Shape>  $fields
     */
    public function series(array $fields): self
    {
        $this->series = [...$this->series, ...$this->resolve($fields)];

        return $this;
    }

    /**
     * Rows that are always an outlet or a product: `$id` is written as
     * `{kind}_token`, and the name is never written.
     */
    public function entity(EntityKind $kind, string $id): self
    {
        $this->kind = $kind;
        $this->idProperty = $id;

        return $this;
    }

    /**
     * Rows whose card's shape says what they are (a breakdown row is an
     * outlet on its Outlets tab, a channel on its Channels tab): as an
     * outlet or product only `{kind}_token`; as anything else `key` and
     * `name` as they are.
     */
    public function keyed(string $key = 'key', string $name = 'name'): self
    {
        $this->keyed = true;
        $this->idProperty = $key;
        $this->nameProperty = $name;

        return $this;
    }

    /** The schema's name: the class's, and the kind of row it is for a keyed class. */
    public function componentName(?EntityKind $entity): string
    {
        $this->assertTakes($entity);
        $name = Str::beforeLast(class_basename($this->class), 'Data');

        return $entity === null ? $name : Str::studly($entity->value).$name;
    }

    /** @return array<string, mixed> */
    public function write(Data $data, Writing $writing, ?EntityKind $entity = null): array
    {
        $this->assertTakes($entity);
        $written = [];
        $kind = $this->kind ?? $entity;

        if ($kind !== null) {
            $written[$kind->value.'_token'] = $writing->token($kind, (string) $data->{$this->idProperty});
        } elseif ($this->keyed) {
            $written[Str::snake($this->idProperty)] = Shape::string()->write($data->{$this->idProperty}, $writing);
            $written[Str::snake($this->nameProperty)] = Shape::string()->write($data->{$this->nameProperty}, $writing);
        }

        foreach ($this->fields as $property => $shape) {
            $written[Str::snake($property)] = $shape->write($data->{$property}, $writing);
        }

        if ($writing->series) {
            foreach ($this->series as $property => $shape) {
                $written[Str::snake($property)] = $shape->write($data->{$property}, $writing);
            }
        }

        return $written;
    }

    /** @return array<string, mixed> */
    public function schema(Components $components, ?EntityKind $entity = null): array
    {
        $this->assertTakes($entity);
        $properties = [];
        $kind = $this->kind ?? $entity;

        if ($kind !== null) {
            $properties[$kind->value.'_token'] = Shape::token($kind)->schema($components);
        } elseif ($this->keyed) {
            $properties[Str::snake($this->idProperty)] = $this->described(Shape::string()->schema($components), $this->idProperty);
            $properties[Str::snake($this->nameProperty)] = $this->described(Shape::string()->schema($components), $this->nameProperty);
        }

        foreach ($this->fields as $property => $shape) {
            $properties[Str::snake($property)] = $this->described($shape->schema($components), $property);
        }

        $required = array_keys($properties);

        foreach ($this->series as $property => $shape) {
            $properties[Str::snake($property)] = $this->described(
                $shape->schema($components),
                $property,
                'Left out of a KPI card unless `detail=series`.',
            );
        }

        return array_filter([
            'type' => 'object',
            'description' => PropertyShape::classDescription($this->class),
            'properties' => $properties,
            'required' => $required,
            'additionalProperties' => false,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * The shapes of the properties it writes, for the completeness check.
     *
     * @return list<Shape>
     */
    public function fieldShapes(): array
    {
        return [...array_values($this->fields), ...array_values($this->series)];
    }

    /**
     * @param  array<int|string, string|Shape>  $fields
     * @return array<string, Shape>
     */
    private function resolve(array $fields): array
    {
        $resolved = [];

        foreach ($fields as $property => $shape) {
            if (is_int($property)) {
                $resolved[$shape] = PropertyShape::of($this->class, $shape);
            } elseif (property_exists($this->class, $property)) {
                $resolved[$property] = $shape;
            } else {
                throw new LogicException("{$this->class} has no property {$property}.");
            }
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function described(array $schema, string $property, ?string $note = null): array
    {
        $description = trim(implode(' ', array_filter([PropertyShape::description($this->class, $property), $note])));

        if ($description === '') {
            return $schema;
        }

        // A reference takes no siblings in every reader; wrap it.
        return isset($schema['$ref'])
            ? ['description' => $description, 'allOf' => [$schema]]
            : ['description' => $description, ...$schema];
    }

    private function assertTakes(?EntityKind $entity): void
    {
        if ($entity !== null && ! $this->keyed) {
            throw new LogicException("{$this->class}'s rows are not keyed; no card can say they are a {$entity->value}.");
        }
    }
}
