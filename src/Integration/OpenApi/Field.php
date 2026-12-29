<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Integration\OpenApi;

/**
 * A property of a class, which its constructor takes, and its type.
 *
 * @internal
 */
final readonly class Field
{
    /**
     * @param Binding<mixed, mixed> $type
     */
    public function __construct(
        public string $property,
        public Binding $type,
    ) {}
}
