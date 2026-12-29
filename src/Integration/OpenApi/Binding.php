<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Integration\OpenApi;

use Closure;
use KaririCode\Mcp\Core\Shape;

/**
 * A PHP type and its shape in JSON, with the way from each to the other.
 *
 * @template-covariant P what the type is in PHP
 * @template-covariant J what it is in JSON
 *
 * @internal
 */
final readonly class Binding
{
    /**
     * @param Closure(mixed): P         $toPhp  for a value that has the shape
     * @param Closure(mixed, string): J $toJson for a value of any type, and its path: what does not fit is left for the shape to refuse
     */
    public function __construct(
        public Shape $shape,
        public Closure $toPhp,
        public Closure $toJson,
    ) {}

    /**
     * @return self<mixed, mixed>
     */
    public static function same(Shape $shape): self
    {
        $same = static fn(mixed $value): mixed => $value;

        return new self(shape: $shape, toPhp: $same, toJson: $same);
    }

    /**
     * @return self<P|null, J|null>
     */
    public function orNull(): self
    {
        return new self(
            shape: $this->shape->orNull(),
            toPhp: fn(mixed $value): mixed => $value === null ? null : ($this->toPhp)($value),
            toJson: fn(mixed $value, string $path): mixed => $value === null ? null : ($this->toJson)($value, $path),
        );
    }

    /**
     * @param array<string, mixed> $annotations
     *
     * @return self<P, J>
     */
    public function described(array $annotations): self
    {
        return $annotations === [] ? $this : new self(shape: $this->shape->described($annotations), toPhp: $this->toPhp, toJson: $this->toJson);
    }
}
