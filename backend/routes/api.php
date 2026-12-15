<?php

use App\Http\Controllers\Api\AlertController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/alerts', [AlertController::class, 'store']);        // R1
Route::get('/alerts/{id}', [AlertController::class, 'show']);     // check status: active / triggered
Route::get('/health', fn () => response()->json([
    'ok' => true,
    'alert_mode' => env('ALERT_MODE', 'outbox'),
    'match_mode' => env('MATCH_MODE', 'zset'),
]));

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
