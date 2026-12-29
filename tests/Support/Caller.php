<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\Contract\Security\Identity;

/**
 * The identity that a host checked before it started the server.
 */
final class Caller implements Identity
{
    /**
     * @param list<string>         $roles
     * @param list<string>         $scopes
     * @param array<string, mixed> $claims
     */
    private function __construct(
        public string $subject,
        public array $roles,
        public array $scopes,
        public array $claims,
        private readonly bool $anonymous = false,
    ) {}

    public static function of(string $subject = 'ana', string $tenant = 'acme', string ...$roles): self
    {
        return new self(subject: $subject, roles: array_values($roles), scopes: [], claims: ['tenant_id' => $tenant]);
    }

    /**
     * @param array<string, mixed> $claims
     */
    public static function claiming(array $claims): self
    {
        return new self(subject: 'ana', roles: [], scopes: [], claims: $claims);
    }

    public static function withoutTenant(): self
    {
        return new self(subject: 'ana', roles: [], scopes: [], claims: []);
    }

    public static function nobody(): self
    {
        return new self(subject: '', roles: [], scopes: [], claims: [], anonymous: true);
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    public function hasScope(string $scope): bool
    {
        return false;
    }

    public function hasAnyRole(string ...$roles): bool
    {
        return false;
    }

    public function hasAllScopes(string ...$scopes): bool
    {
        return false;
    }

    public function claim(string $key, mixed $default = null): mixed
    {
        return $this->claims[$key] ?? $default;
    }

    public function isAnonymous(): bool
    {
        return $this->anonymous;
    }
}
