<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Authority;
use Override;

/**
 * The authority of one call, which says whether it is deciding right now. What
 * is thrown then comes from the rules, or from the function that finds the
 * person, and is no refusal of the tool.
 *
 * Example:
 *
 *     $decisions = new Decisions($access);
 *     $tool->serve(authority: $decisions, …);
 *
 * References: KC-AI-007-R04, R12.
 *
 * @internal
 */
final class Decisions implements Authority
{
    public private(set) bool $isDeciding = false;

    public function __construct(private readonly Authority $authority) {}

    #[Override]
    public function allows(Identity $caller, string $tool, ?object $input = null): bool
    {
        $this->isDeciding = true;
        $allowed = $this->authority->allows(caller: $caller, tool: $tool, input: $input);
        $this->isDeciding = false;

        return $allowed;
    }
}
