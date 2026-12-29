<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use Closure;
use KaririCode\Mcp\Core\Codec\Call;
use KaririCode\Mcp\Core\Codec\ToolSet;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * One tool, "work", that does what the test says.
 */
final class Scripted implements ToolSet
{
    public int $calls = 0;

    /**
     * @param Closure(Call): ?JsonObject $work
     */
    public function __construct(private readonly Closure $work, private readonly bool $changes = false) {}

    public static function text(string $text): JsonObject
    {
        return new JsonObject(['content' => [new JsonObject(['type' => 'text', 'text' => $text])], 'isError' => false]);
    }

    public function definitions(): array
    {
        return [new JsonObject(['name' => 'work'])];
    }

    public function has(string $name, ?string $trace): bool
    {
        return $name === 'work';
    }

    public function requires(string $name): array
    {
        return [];
    }

    public function changes(string $name): bool
    {
        return $this->changes;
    }

    public function call(string $name, Call $call): ?JsonObject
    {
        ++$this->calls;

        return ($this->work)($call);
    }
}
