<?php

use App\Http\Controllers\Api\V1\AgentRunController;
use App\Http\Controllers\Api\V1\AnswerController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\DocumentVersionController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\ToolApprovalController;
use App\Http\Controllers\Api\V1\ToolController;
use App\Http\Controllers\Api\V1\UsageController;
use App\Http\Controllers\Api\V1\WebhookEndpointController;
use Illuminate\Support\Facades\Route;

Route::middleware(['client:api', 'throttle:tenant'])->name('api.')->group(function () {
    Route::middleware('scope:documents:read')->group(function () {
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    });

    Route::middleware('scope:documents:write')->group(function () {
        Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
        Route::post('documents/{document}/versions', [DocumentVersionController::class, 'store'])->name('documents.versions.store');
    });

    Route::post('search', SearchController::class)->middleware('scope:knowledge:search')->name('search');
    Route::post('answers', [AnswerController::class, 'store'])->middleware('scope:answers:create')->name('answers.store');

    // Each tool checks its own scope.
    Route::get('tools', [ToolController::class, 'index'])->name('tools.index');
    Route::post('tools/{name}/calls', [ToolController::class, 'call'])->name('tools.call');
    Route::get('tool-approvals/{toolApproval}', [ToolApprovalController::class, 'show'])->name('tool-approvals.show');

    Route::middleware('scope:agents:run')->group(function () {
        Route::post('agent-runs', [AgentRunController::class, 'store'])->name('agent-runs.store');
        Route::get('agent-runs/{agentRun}', [AgentRunController::class, 'show'])->name('agent-runs.show');
    });

    Route::middleware('scope:webhooks:manage')->group(function () {
        Route::apiResource('webhook-endpoints', WebhookEndpointController::class)->only(['index', 'store', 'destroy']);
    });

    Route::get('usage', UsageController::class)->middleware('scope:usage:read')->name('usage');
});
