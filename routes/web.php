<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');
Route::view('/login', 'app')->name('login');
Route::view('/users/{user}', 'app')->whereNumber('user');
Route::view('/posts/{post}', 'app')->whereNumber('post');
Route::get('/posts/{post}/photos/{photo}', [PostController::class, 'photo'])
    ->whereNumber(['post', 'photo'])->scopeBindings()->middleware('auth.session')->name('posts.photo');
Route::view('/reset-password/{token}', 'app')->name('password.reset');

Route::controller(AccountController::class)->group(function (): void {
    Route::get('/email/verify/{id}/{hash}', 'verify')
        ->middleware(['auth:web', 'auth.session', 'signed', 'throttle:6,1,verify'])
        ->name('verification.verify');

    Route::prefix('api')->group(function (): void {
        Route::post('/register', 'register')->middleware('throttle:6,1,register');
        Route::post('/login', 'login')->middleware('throttle:10,1,login');
        Route::post('/forgot-password', 'forgotPassword')->middleware('throttle:6,1,forgot');
        Route::post('/reset-password', 'resetPassword')->middleware('throttle:6,1,reset');

        Route::middleware(['auth:web', 'auth.session'])->group(function (): void {
            Route::get('/session', 'session');
            Route::post('/logout', 'logout');
            Route::post('/email/verification-notification', 'resend')->middleware('throttle:6,1,resend');
        });
    });
});

Route::view('/email/verify', 'app')->name('verification.notice');
