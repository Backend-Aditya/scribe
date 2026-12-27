<?php

use App\Http\Controllers\Api\V1\AnswerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\OAuthClientController;
use App\Http\Controllers\ToolApprovalController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified', 'tenant'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::patch('tool-approvals/{toolApproval}', [ToolApprovalController::class, 'update'])->name('tool-approvals.update');

    Route::resource('documents', DocumentController::class)->only(['index', 'store', 'destroy']);
    Route::resource('clients', OAuthClientController::class)->only(['index', 'store', 'destroy'])->whereUuid('client');

    Route::post('ask', [AnswerController::class, 'store'])->middleware('throttle:tenant')->name('ask');
});

require __DIR__.'/settings.php';
