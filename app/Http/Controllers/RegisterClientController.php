<?php

namespace App\Http\Controllers;

use App\Enums\Scope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController;

/**
 * Dynamic client registration, for MCP clients that cannot use a client metadata document. A registered client
 * can do nothing until a person authorizes it. The package reports its own catch-all scope, which has no meaning here.
 */
class RegisterClientController extends OAuthRegisterController
{
    public function __invoke(Request $request): JsonResponse
    {
        $response = parent::__invoke($request);

        return $response->isSuccessful()
            ? $response->setData([...$response->getData(true), 'scope' => implode(' ', Scope::values())])
            : $response;
    }

    protected function grantMcpScope(mixed $client): void {}
}
