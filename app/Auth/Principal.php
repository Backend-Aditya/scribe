<?php

namespace App\Auth;

use App\Enums\Scope;

/**
 * Who is acting and what they may do, resolved from an access token and passed explicitly to every tool.
 */
final readonly class Principal
{
    /**
     * @param  list<string>  $scopes
     */
    public function __construct(
        public int $tenantId,
        public ?string $clientId,
        public ?int $userId,
        public array $scopes,
    ) {}

    public function can(Scope $scope): bool
    {
        return in_array($scope->value, $this->scopes, true);
    }

    public function authorize(Scope $scope): void
    {
        if (! $this->can($scope)) {
            throw new InsufficientScopeException($scope);
        }
    }
}
