<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

/**
 * One line of the input: its text, or null when it was longer than the limit
 * and its bytes were dropped.
 *
 * @internal
 */
final readonly class Frame
{
    public function __construct(
        public ?string $text,
    ) {}

    public function bytes(): int
    {
        return strlen($this->text ?? '');
    }
}
