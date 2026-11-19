<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HabitCompletionController;
use App\Http\Controllers\Api\HabitController;
use App\Http\Controllers\Api\HabitPenaltyController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::apiResource('habits', HabitController::class)->except(['show']);
    Route::post('/habits/{habit}/toggle', [HabitCompletionController::class, 'toggle']);
    Route::post('/habits/{habit}/penalties/toggle', [HabitPenaltyController::class, 'toggle']);
});
