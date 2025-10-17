<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


Route::post('/login', [\App\Http\Controllers\Api\Auth\AuthController::class, 'login']);
Route::post('/register', [\App\Http\Controllers\Api\Auth\AuthController::class, 'register']);
Route::apiResource('users', App\Http\Controllers\Api\User\UserController::class);
Route::post('/registration', [\App\Http\Controllers\Api\Auth\AuthController::class, 'register']);
Route::post('/final-register-consumer', [\App\Http\Controllers\Api\Auth\AuthController::class, 'finalRegisterConsumer']);
Route::post('/final-register-rider', [\App\Http\Controllers\Api\Auth\AuthController::class, 'finalRegisterRider']);
Route::post('/final-register', [App\Http\Controllers\Api\User\UserController::class, 'store']);
Route::post('/send-otp', [\App\Http\Controllers\Api\Auth\EmailVerificationController::class, 'sendOTP']);
Route::post('/verify-otp', [\App\Http\Controllers\Api\Auth\EmailVerificationController::class, 'verifyOTP']);
Route::apiResource('stocks', App\Http\Controllers\Api\Stock\StockController::class);
 


//requires user to login first, to not access any data without authentication
Route::middleware(['auth:sanctum'])->group(function () {
    // Define your authenticated routes here
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
  //  Route::apiResource('users', App\Http\Controllers\Api\User\UserController::class);
    Route::apiResource('user/profile', App\Http\Controllers\Api\Profile\ProfileController::class)->only(['show', 'update', 'delete']);
    Route::apiResource('status', App\Http\Controllers\Api\Maintenance\Status\StatusController::class);
    Route::apiResource('user/itemmaster', App\Http\Controllers\Api\ItemMaster\ItemMasterController::class);

    Route::apiResource('request-order', App\Http\Controllers\Api\RequestOrder\RequestOrderController::class);

    //FINAL REGISTRATION ROUTES
    Route::post('/final-register-consumer', [\App\Http\Controllers\Api\Auth\AuthController::class, 'finalRegisterConsumer']);
    Route::post('/final-register-rider', [\App\Http\Controllers\Api\Auth\AuthController::class, 'finalRegisterRider']);

    // Add more routes that require authentication
});
