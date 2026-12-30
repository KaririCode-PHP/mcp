<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Contract\ToolType;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Exception\UnencodableDataException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * A result that fits its type, the limit and JSON. Nothing else can leave the
 * server or be stored under a key, because nothing else has this class.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\Mcp\ValueObject\CheckedResult;
 *
 * final readonly class Invoice
 * {
 *     public function __construct(public int $id, public int $total) {}
 * }
 * $result = CheckedResult::of(new Invoice(7, 2_500), TypedObject::of(Invoice::class), bytes: 4_096);
 *
 * assert($result->json === '{"id":7,"total":2500}');
 * assert($result->value->members['total'] === 2_500);
 * ```
 *
 * References: KC-AI-007-R03, R10; ADR-004.
 *
 * @experimental
 */
final readonly class CheckedResult
{
    private function __construct(
        public JsonObject $value,
        public string $json,
    ) {}

    /**
     * @param ToolType<object> $type
     *
     * @throws InvalidResultException
     */
    public static function of(object $output, ToolType $type, int $bytes): self
    {
        $value = $type->write($output);

        try {
            $json = CanonicalJson::of($value);
        } catch (UnencodableDataException $unencodable) {
            throw InvalidResultException::notJson($unencodable);
        }

        return strlen($json) <= $bytes ? new self($value, $json) : throw InvalidResultException::tooLarge($bytes);
    }
}
