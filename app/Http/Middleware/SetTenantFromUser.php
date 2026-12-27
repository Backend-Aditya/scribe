<?php

namespace App\Http\Middleware;

use App\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The dashboard's counterpart to AuthenticateClient.
 */
class SetTenantFromUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null) {
            CurrentTenant::set($request->user()->tenant_id);
        }

        return $next($request);
    }
}
