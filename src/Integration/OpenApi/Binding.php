<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Integration\OpenApi;

use Closure;
use KaririCode\Mcp\Core\Shape;

/**
 * A PHP type and its shape in JSON, with the way from each to the other.
 *
 * @internal
 */
final readonly class Binding
{
    /**
     * @param Closure(mixed): mixed $toPhp  for a value that has the shape
     * @param Closure(mixed): mixed $toJson for a value of any type: what does not fit is left for the shape to refuse
     */
    public function __construct(
        public Shape $shape,
        public Closure $toPhp,
        public Closure $toJson,
    ) {}

    public static function same(Shape $shape): self
    {
        $same = static fn(mixed $value): mixed => $value;

        return new self(shape: $shape, toPhp: $same, toJson: $same);
    }

    public function orNull(): self
    {
        return new self(
            shape: $this->shape->orNull(),
            toPhp: fn(mixed $value): mixed => $value === null ? null : ($this->toPhp)($value),
            toJson: fn(mixed $value): mixed => $value === null ? null : ($this->toJson)($value),
        );
    }

    /**
     * @param array<string, mixed> $annotations
     */
    public function described(array $annotations): self
    {
        return $annotations === [] ? $this : new self(shape: $this->shape->described($annotations), toPhp: $this->toPhp, toJson: $this->toJson);
    }
}
