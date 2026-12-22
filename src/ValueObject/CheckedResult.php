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
 *     $result = $operation->check($invoice);   // inside the transaction, so that a result that fails undoes the effect
 *     $result->json;                           // {"id":7,"total":2500}
 *
 * References: KC-AI-007-R03, R10; ADR-004.
 *
 * @api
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
