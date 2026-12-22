<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use LogicException;

/**
 * One line of the server, as a client reads it.
 */
final readonly class Answer
{
    /**
     * @param array<array-key, mixed> $message
     */
    private function __construct(public array $message) {}

    public static function read(string $line): self
    {
        $message = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

        return is_array($message) ? new self($message) : throw new LogicException("Not a message: {$line}");
    }

    /** What is at the path, or null. */
    public function at(string|int ...$path): mixed
    {
        $value = $this->message;

        foreach ($path as $name) {
            $value = is_array($value) ? $value[$name] ?? null : null;
        }

        return $value;
    }

    /** A result of the tool, and neither a refusal nor an error of the protocol. */
    public function isAnswer(): bool
    {
        return $this->at('result', 'isError') === false;
    }

    public function isRefusal(): bool
    {
        return $this->at('result', 'isError') === true;
    }

    public function text(): string
    {
        $text = $this->at('result', 'content', 0, 'text');

        return is_string($text) ? $text : '';
    }

    public function error(): ?int
    {
        $code = $this->at('error', 'code');

        return is_int($code) ? $code : null;
    }

    public function state(): mixed
    {
        return $this->at('result', '_meta', 'org.kariricode/idempotency', 'state');
    }
}
