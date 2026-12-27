<?php

namespace App\Auth;

use App\Enums\Scope;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class InsufficientScopeException extends RuntimeException
{
    public function __construct(public readonly Scope $scope)
    {
        parent::__construct("This action needs the [{$scope->value}] scope.");
    }

    /**
     * RFC 6750 challenge, which MCP clients use to request the missing scope.
     */
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'insufficient_scope'], 403)->header(
            'WWW-Authenticate',
            sprintf(
                'Bearer error="insufficient_scope", scope="%s", resource_metadata="%s"',
                $this->scope->value,
                Issuer::metadataUrl(request()->is('mcp') ? Issuer::mcpResource() : Issuer::apiResource()),
            ),
        );
    }

    public function report(): bool
    {
        return false;
    }
}
