<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * How a call ended. A refusal is an expected end, so it is returned and not
 * thrown, and it repeats nothing that the client sent.
 *
 * $members is the answer as MCP writes it: the text and the value of a result,
 * or the text of a refusal. $result is the checked result alone, for an
 * application that called the tool itself, and null after a refusal.
 *
 * Preconditions: none. Only the tools of the package make one.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Enum\CallOutcome;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\Mcp\ValueObject\CallResult;
 * use KaririCode\Mcp\ValueObject\CheckedResult;
 *
 * final readonly class Invoice
 * {
 *     public function __construct(public int $id, public int $total) {}
 * }
 * $checked = CheckedResult::of(new Invoice(42, 2_500), TypedObject::of(Invoice::class), bytes: 4_096);
 * $answer = CallResult::answered($checked);   // what serve() of a tool returns
 *
 * assert($answer->outcome === CallOutcome::Answered && !$answer->replayed);
 * assert($answer->result?->json === '{"id":42,"total":2500}');
 * assert($answer->members->members['isError'] === false);
 *
 * $refusal = CallResult::refused(CallOutcome::NotAllowed);
 * assert($refusal->result === null && $refusal->members->members['isError'] === true);
 * ```
 *
 * References: MCP 2026-07-28, tool results; ADR-004, ADR-005, ADR-007.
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
        public ?CheckedResult $result = null,
        public bool $replayed = false,
    ) {}

    public static function answered(CheckedResult $result, bool $replayed = false): self
    {
        $members = ['content' => [self::text($result->json)], 'structuredContent' => $result->value, 'isError' => false];

        return new self(outcome: CallOutcome::Answered, members: new JsonObject($members), result: $result, replayed: $replayed);
    }

    public static function recorded(Recorded $recorded): self
    {
        return $recorded->result === null ? self::refused($recorded->outcome) : self::answered($recorded->result, $recorded->replayed);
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

    private static function text(string $text): JsonObject
    {
        return new JsonObject(['type' => 'text', 'text' => $text]);
    }
}
