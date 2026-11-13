<?php

use App\Http\Controllers\Api\MobileApiController;
use App\Http\Controllers\Api\PaymentApiController;
use Illuminate\Support\Facades\Route;

/*
| API REST (préfixe /api, sans session ni CSRF).
|   - /api/v1/payments, /api/v1/cards : clients API (clé + secret, HTTP Basic)
|   - /api/v1/mobile : application mobile TPE (JWT)
*/

Route::post('/v1/payments/debit', [PaymentApiController::class, 'debit']);
Route::post('/v1/payments/credit', [PaymentApiController::class, 'credit']);
Route::post('/v1/cards/verify', [PaymentApiController::class, 'verify']);
Route::post('/v1/mobile/login', [MobileApiController::class, 'login']);
Route::get('/v1/mobile/status', [MobileApiController::class, 'status']);
Route::post('/v1/mobile/transaction', [MobileApiController::class, 'transaction']);
