<?php

use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Middleware\AuditMutation;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('properties/match', [SearchController::class, 'search']);
    Route::middleware(['auth:sanctum', EnsureActiveAccount::class])->group(function () {
        Route::get('conversations', [ChatController::class, 'index']);
        Route::post('conversations', [ChatController::class, 'store']);
        Route::get('conversations/{conversation}', [ChatController::class, 'show'])->whereNumber('conversation');
        Route::get('conversations/{conversation}/messages', [ChatController::class, 'messages'])
            ->whereNumber('conversation');
        Route::post('conversations/{conversation}/messages', [ChatController::class, 'send'])
            ->whereNumber('conversation')
            ->middleware('throttle:chat-send');
        Route::patch('conversations/{conversation}/read', [ChatController::class, 'read'])
            ->whereNumber('conversation');
        Route::put('conversations/{conversation}/messages/{message}/reaction', [ChatController::class, 'react'])
            ->whereNumber(['conversation', 'message']);
        Route::delete('conversations/{conversation}/messages/{message}/reaction', [ChatController::class, 'unreact'])
            ->whereNumber(['conversation', 'message']);
        Route::middleware(EnsureRole::class . ':seeker')->group(function () {
            Route::post('ai/search', [SearchController::class, 'ai'])->middleware('throttle:ai-search');
            Route::get('ai/search-history', [SearchController::class, 'history']);
            Route::delete('ai/search-history', [SearchController::class, 'clearHistory']);
            Route::get('saved-searches', [SearchController::class, 'index']);
            Route::post('saved-searches', [SearchController::class, 'store']);
            Route::patch('saved-searches/{search}', [SearchController::class, 'update'])->whereNumber('search');
            Route::delete('saved-searches/{search}', [SearchController::class, 'destroy'])->whereNumber('search');
            Route::get('saved-searches/{search}/matches', [SearchController::class, 'matches'])
                ->whereNumber('search');
        });
        Route::prefix('admin')->middleware([
            EnsureRole::class . ':admin',
            AuditMutation::class
        ])->group(function () {
            Route::get('moderation-logs', [ChatController::class, 'moderation']);
            Route::patch('moderation-logs/{log}/resolve', [ChatController::class, 'resolve'])->whereNumber('log');
            Route::get('conversations', [ChatController::class, 'adminConversations']);
            Route::patch('conversations/{conversation}/status', [ChatController::class, 'close'])
                ->whereNumber('conversation');
        });
    });
});
