<?php

namespace App\Http\Middleware;

use App\Auth\Issuer;
use App\Auth\Principal;
use App\Models\OAuthClient;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a bearer token into a Principal and the current tenant. Used by both the REST API and the MCP server.
 */
class AuthenticateClient
{
    public function __construct(private ResourceServer $server) {}

    /**
     * @param  'api'|'mcp'  $audience
     */
    public function handle(Request $request, Closure $next, string $audience): Response
    {
        $resource = $audience === 'mcp' ? Issuer::mcpResource() : Issuer::apiResource();

        try {
            // Checks the signature, the expiry and revocation.
            $claims = $this->server->validateAuthenticatedRequest(app(ServerRequestInterface::class));
        } catch (OAuthServerException) {
            return $this->unauthenticated($resource);
        }

        $bearer = (string) $request->bearerToken();
        $token = $bearer === '' ? null : (new Parser(new JoseEncoder))->parse($bearer);

        if (! $token instanceof UnencryptedToken || ! $token->hasBeenIssuedBy(Issuer::url()) || ! $token->isPermittedFor($resource)) {
            return $this->unauthenticated($resource);
        }

        $clientId = $claims->getAttribute('oauth_client_id');
        $client = OAuthClient::query()->whereKey($clientId)->where('revoked', false)->first();
        $userId = $claims->getAttribute('oauth_user_id');
        // Client-credentials tokens have the client itself as their subject.
        $user = $userId === $clientId ? null : User::query()->whereKey($userId)->first();

        if ($client === null || ($user === null && $userId !== $clientId)) {
            return $this->unauthenticated($resource);
        }

        $tenantId = $client->tenant_id ?? $user?->tenant_id;

        if ($tenantId === null || ($user !== null && $user->tenant_id !== $tenantId)) {
            return response()->json(['message' => 'This client may not act for that account.', 'code' => 'wrong_tenant'], 403);
        }

        CurrentTenant::set($tenantId);

        $request->attributes->set(Principal::class, new Principal(
            $tenantId,
            $client->id,
            $user?->id,
            array_values($claims->getAttribute('oauth_scopes')),
        ));

        return $next($request);
    }

    private function unauthenticated(string $resource): JsonResponse
    {
        return response()
            ->json(['message' => 'Unauthenticated.', 'code' => 'invalid_token'], 401)
            ->header('WWW-Authenticate', sprintf('Bearer error="invalid_token", resource_metadata="%s"', Issuer::metadataUrl($resource)));
    }
}
