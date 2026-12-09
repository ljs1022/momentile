<?php

use App\Http\Controllers\AccountController;
use Illuminate\Support\Facades\Route;

Route::get('/status', fn () => ['status' => 'ok']);
Route::get('/account', [AccountController::class, 'session'])
    ->middleware(['auth:sanctum', 'verified']);
