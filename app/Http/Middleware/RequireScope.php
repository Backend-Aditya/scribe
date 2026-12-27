<?php

namespace App\Http\Middleware;

use App\Auth\Principal;
use App\Enums\Scope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        app(Principal::class)->authorize(Scope::from($scope));

        return $next($request);
    }
}
