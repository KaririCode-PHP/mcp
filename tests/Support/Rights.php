<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use Closure;
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Authority;
use RuntimeException;
use Throwable;

/**
 * An authority whose rights change while the server runs. It remembers what it
 * was asked, and denies a call for another tenant than the one of the caller.
 */
final class Rights implements Authority
{
    /** @var list<array{string, object|null}> */
    public array $asked = [];

    /** @var list<string> who each question was about */
    public array $callers = [];

    /** @var array<string, true> */
    private array $revoked = [];

    public bool $broken = false;

    /** What a decision over an input throws, or null. */
    public ?Throwable $fault = null;

    /** The milliseconds that each decision over an input takes. */
    public int $takes = 0;

    /** How many more questions get a yes, or null for no such end. */
    public ?int $yes = null;

    /** @var Closure(Identity, ?object): bool|null what the caller needs beside the right */
    public ?Closure $rule = null;

    public function revoke(string $tool): void
    {
        $this->revoked[$tool] = true;
    }

    public function restore(string $tool): void
    {
        unset($this->revoked[$tool]);
    }

    public function allows(Identity $caller, string $tool, ?object $input = null): bool
    {
        $this->asked[] = [$tool, $input];
        $this->callers[] = $caller->subject;

        if ($input !== null) {
            usleep($this->takes * 1_000);
        }

        if ($this->broken) {
            throw new RuntimeException('password=hunter2');
        }

        if ($this->fault !== null && $input !== null) {
            throw $this->fault;
        }

        if ($this->yes !== null && $this->yes-- <= 0) {
            return false;
        }

        return !isset($this->revoked[$tool])
            && (!$input instanceof ReportOf || $input->tenant === $caller->claim('tenant_id'))
            && ($this->rule === null || ($this->rule)($caller, $input));
    }

    /**
     * @return list<object> the inputs that a decision was asked for
     */
    public function inputs(): array
    {
        return array_values(array_filter(array_column($this->asked, 1), static fn(?object $input): bool => $input !== null));
    }
}
