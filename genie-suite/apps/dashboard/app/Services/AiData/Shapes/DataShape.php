<?php

namespace App\Services\AiData\Shapes;

use App\Services\AiData\EntityKind;
use App\Services\AiData\Transformers\AiTransformers;
use Spatie\LaravelData\Data;
use UnexpectedValueException;

/** A Data object, written by its class's AI transformer (AiTransformers). */
final class DataShape extends Shape
{
    /** @param class-string<Data> $class */
    public function __construct(
        public readonly string $class,
        public readonly ?EntityKind $entity = null,
    ) {}

    public function write(mixed $value, Writing $writing): mixed
    {
        if (! $value instanceof $this->class) {
            throw new UnexpectedValueException(sprintf('Expected %s, got %s.', $this->class, get_debug_type($value)));
        }

        return AiTransformers::for($this->class)->write($value, $writing, $this->entity);
    }

    public function schema(Components $components): array
    {
        $transformer = AiTransformers::for($this->class);

        return $components->ref(
            $transformer->componentName($this->entity),
            fn (): array => $transformer->schema($components, $this->entity),
        );
    }
}
