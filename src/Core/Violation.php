<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Contract\Result\ValidationError;

/**
 * The first rule that a value breaks, as Shape finds it. The field is the path
 * of the member in the names of the schema, and "*" where the client chose the
 * name. The code is the keyword of JSON Schema. The message is the field and
 * the rule, and never has the value.
 *
 * References: KC-AI-007-R03; ADR-004.
 *
 * @internal
 */
final readonly class Violation implements ValidationError
{
    public string $message;

    public function __construct(
        public string $field,
        public string $code,
        string $rule,
    ) {
        $this->message = "{$field} {$rule}";
    }
}
