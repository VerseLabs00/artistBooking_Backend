<?php

use App\Http\Controllers\Api\ChatController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/chat/conversations', [ChatController::class, 'index']);
    Route::get('/chat/{bookingId}/messages', [ChatController::class, 'messages']);
    Route::post('/chat/{bookingId}/messages', [ChatController::class, 'sendMessage']);
    Route::put('/chat/{bookingId}/read', [ChatController::class, 'markRead']);
});