<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * How a call ended, for the client and for the log. A refusal is an expected
 * end, so it is returned and not thrown, and it says nothing that the client
 * sent.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     CallResult::answered($result)->members;                 // {"content": […], "structuredContent": …, "isError": false}
 *     CallResult::refused(CallOutcome::NotAllowed)->members;  // {"content": […], "isError": true}
 *
 * References: MCP 2026-07-28, tool results; ADR-004, ADR-005.
 *
 * @experimental
 */
final readonly class CallResult
{
    /**
     * @param bool $replayed whether the result is of an earlier call with the same key
     */
    private function __construct(
        public CallOutcome $outcome,
        public JsonObject $members,
        public bool $replayed = false,
    ) {}

    public static function answered(CheckedResult $result): self
    {
        return new self(CallOutcome::Answered, self::members($result));
    }

    public static function recorded(Recorded $recorded): self
    {
        return $recorded->result === null
            ? self::refused($recorded->outcome)
            : new self(outcome: $recorded->outcome, members: self::members($recorded->result), replayed: $recorded->replayed);
    }

    /**
     * @param string|null $text what the client reads in the place of the text of the outcome
     */
    public static function refused(CallOutcome $outcome, ?string $text = null): self
    {
        $state = $outcome->state();
        $meta = $state === null ? [] : ['_meta' => new JsonObject([Operation::EXTENSION => new JsonObject(['state' => $state])])];

        return new self($outcome, new JsonObject(['content' => [self::text($text ?? $outcome->text())], 'isError' => true, ...$meta]));
    }

    private static function members(CheckedResult $result): JsonObject
    {
        return new JsonObject([
            'content' => [self::text($result->json)],
            'structuredContent' => $result->value,
            'isError' => false,
        ]);
    }

    private static function text(string $text): JsonObject
    {
        return new JsonObject(['type' => 'text', 'text' => $text]);
    }
}
