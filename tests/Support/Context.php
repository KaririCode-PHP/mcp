<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\Contract\Context\ContextStorage;

final class Context implements ContextStorage
{
    /** @var array<class-string, object> */
    private array $values = [];

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     * @param T               $value
     */
    public function store(string $type, object $value): void
    {
        $this->values[$type] = $value;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T|null
     */
    public function find(string $type): ?object
    {
        $value = $this->values[$type] ?? null;

        return $value instanceof $type ? $value : null;
    }

    public function clear(): void
    {
        $this->values = [];
    }
}
