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
 * ```php
 * use KaririCode\Contract\Result\ValidationError;
 * use KaririCode\Mcp\Contract\ToolType;
 * use KaririCode\Mcp\Exception\RefusedValueException;
 * use KaririCode\Serializer\Core\CanonicalJson;
 * use KaririCode\Serializer\ValueObject\JsonObject;
 *
 * $type = new class implements ToolType {
 *     public JsonObject $schema;
 *     public function __construct()
 *     {
 *         $this->schema = new JsonObject(['type' => 'object',
 *             'properties' => new JsonObject(['sku' => new JsonObject(['type' => 'string'])]),
 *             'required' => ['sku'], 'additionalProperties' => false]);
 *     }
 *     public function read(JsonObject $value): object
 *     {
 *         $members = $value->members;
 *         return array_keys($members) === ['sku'] && is_string($members['sku'])
 *             ? (object) $members
 *             : throw RefusedValueException::doesNotFit(new class implements ValidationError {
 *                 public string $field = 'arguments';
 *                 public string $code = 'required';
 *                 public string $message = 'arguments has one text with the name sku';
 *             });
 *     }
 *     public function write(object $value): JsonObject { return new JsonObject((array) $value); }
 * };
 *
 * assert($type->read(new JsonObject(['sku' => 'A-1']))->sku === 'A-1');
 * assert(CanonicalJson::of($type->write((object) ['sku' => 'A-1'])) === '{"sku":"A-1"}');
 * ```
 *
 * References: KC-AI-007-R03, R10; ADR-004.
 *
 * @template-covariant T of object
 *
 * @experimental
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
