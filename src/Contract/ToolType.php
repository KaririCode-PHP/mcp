<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * One of the two types of a tool: the schema that is published, and the
 * reading and the writing that run. They accept exactly the same values, and
 * none of them has a name that the type does not declare, at any depth.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $type->schema;                                      // {"type": "object", "properties": …, "additionalProperties": false}
 *     $type->read(new JsonObject(['number' => 42]));      // InvoiceNumber
 *     $type->read(new JsonObject(['number' => '42']));    // RefusedValueException: arguments.number is not an integer
 *
 * References: KC-AI-007-R03, R10; ADR-004.
 *
 * @template-covariant T of object
 *
 * @api
 */
interface ToolType
{
    public JsonObject $schema { get; }

    /**
     * @throws RefusedValueException when the value breaks a rule of the schema
     *
     * @return T
     */
    public function read(JsonObject $value): object;

    /**
     * @throws InvalidResultException when the object breaks a rule of the schema
     */
    public function write(object $value): JsonObject;
}
