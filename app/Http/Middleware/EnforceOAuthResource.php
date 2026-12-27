<?php

namespace App\Http\Middleware;

use App\Auth\Issuer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on Passport's own routes: rejects unknown resources (RFC 8707) and names the issuer in authorization
 * responses (RFC 9207), which stops a client from mixing up two authorization servers.
 */
class EnforceOAuthResource
{
    public function handle(Request $request, Closure $next): Response
    {
        $requested = (array) $request->input('resource', []);

        if (array_diff($requested, Issuer::resources()) !== []) {
            return response()->json([
                'error' => 'invalid_target',
                'error_description' => 'The requested resource is not served here.',
            ], 400);
        }

        $response = $next($request);
        $location = $response->headers->get('Location');

        if ($location !== null && $request->routeIs('passport.authorizations.*')) {
            parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

            if (isset($query['code']) || isset($query['error'])) {
                $response->headers->set('Location', $location.'&iss='.rawurlencode(Issuer::url()));
            }
        }

        return $response;
    }
}
