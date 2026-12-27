<?php

use App\Http\Controllers\OAuthMetadataController;
use App\Http\Controllers\RegisterClientController;
use App\Mcp\Servers\KnowledgeServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp', KnowledgeServer::class)->middleware(['client:mcp', 'throttle:tenant'])->name('mcp');

Route::get('/.well-known/oauth-protected-resource/{path?}', [OAuthMetadataController::class, 'protectedResource'])
    ->where('path', '.*')
    ->name('mcp.oauth.protected-resource.nested');
Route::get('/.well-known/oauth-authorization-server', [OAuthMetadataController::class, 'authorizationServer'])
    ->name('mcp.oauth.authorization-server');
Route::post('/oauth/register', RegisterClientController::class)
    ->middleware('throttle:registration')
    ->name('mcp.oauth.register');
