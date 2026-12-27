<?php

namespace App\Http\Controllers;

use App\Auth\Issuer;
use App\Enums\Scope;
use Illuminate\Http\JsonResponse;

/**
 * Discovery documents that let an MCP client find out where and how to get a token.
 */
class OAuthMetadataController extends Controller
{
    /**
     * RFC 9728.
     */
    public function protectedResource(string $path = 'mcp'): JsonResponse
    {
        $resource = Issuer::url().'/'.$path;

        abort_unless(in_array($resource, Issuer::resources(), true), 404);

        return response()->json([
            'resource' => $resource,
            'authorization_servers' => [Issuer::url()],
            'scopes_supported' => Scope::values(),
            'bearer_methods_supported' => ['header'],
        ]);
    }

    /**
     * RFC 8414.
     */
    public function authorizationServer(): JsonResponse
    {
        return response()->json([
            'issuer' => Issuer::url(),
            'authorization_endpoint' => Issuer::url().route('passport.authorizations.authorize', absolute: false),
            'token_endpoint' => Issuer::url().route('passport.token', absolute: false),
            'registration_endpoint' => Issuer::url().route('mcp.oauth.register', absolute: false),
            'scopes_supported' => Scope::values(),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token', 'client_credentials'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
            'authorization_response_iss_parameter_supported' => true,
            'client_id_metadata_document_supported' => true,
        ]);
    }
}
