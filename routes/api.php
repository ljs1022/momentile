<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostInteractionController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/status', fn () => ['status' => 'ok']);
Route::get('/account', [AccountController::class, 'session'])
    ->middleware(['auth:sanctum', 'verified']);

Route::controller(PostController::class)->group(function (): void {
    Route::get('/profiles/{user}/posts', 'profile')->whereNumber('user');
    Route::get('/posts/{post}', 'show')->whereNumber('post');

    Route::middleware(['auth:sanctum', 'verified'])->group(function (): void {
        Route::get('/feed', 'feed');
        Route::post('/posts', 'store');
        Route::patch('/posts/{post}', 'update')->whereNumber('post');
        Route::delete('/posts/{post}', 'destroy')->whereNumber('post');
    });
});

Route::prefix('posts/{post}')->whereNumber('post')->scopeBindings()
    ->controller(PostInteractionController::class)->group(function (): void {
        Route::get('/likes', 'likes');
        Route::get('/comments', 'comments');
        Route::get('/comments/{comment}/replies', 'replies')->whereNumber('comment');

        Route::middleware(['auth:sanctum', 'verified'])->group(function (): void {
            Route::put('/like', 'like')->middleware('throttle:60,1,like');
            Route::delete('/like', 'unlike');
            Route::post('/comments', 'comment')->middleware('throttle:30,1,comment');
            Route::delete('/comments/{comment}', 'removeComment')->whereNumber('comment');
        });
    });

Route::controller(ProfileController::class)->group(function (): void {
    Route::get('/profiles', 'search')->middleware('throttle:60,1,profile-search');
    Route::get('/profiles/{user}', 'show')->whereNumber('user');
    Route::get('/profiles/{user}/avatar', 'avatar')->whereNumber('user')->name('profiles.avatar');

    Route::middleware(['auth:sanctum', 'verified'])->group(function (): void {
        Route::get('/profile', 'own');
        Route::patch('/profile', 'update');
        Route::post('/profile/avatar', 'updateAvatar');
    });
});

Route::controller(FollowController::class)->group(function (): void {
    Route::get('/profiles/{user}/followers', 'followers')->whereNumber('user');
    Route::get('/profiles/{user}/following', 'following')->whereNumber('user');

    Route::middleware(['auth:sanctum', 'verified'])->group(function (): void {
        Route::post('/profiles/{user}/follow', 'store')->whereNumber('user')->middleware('throttle:60,1,follow');
        Route::delete('/profiles/{user}/follow', 'destroy')->whereNumber('user');
        Route::get('/follow-requests', 'requests');
        Route::post('/follow-requests/{user}/approve', 'approve')->whereNumber('user');
        Route::delete('/follow-requests/{user}', 'reject')->whereNumber('user');
        Route::delete('/followers/{user}', 'removeFollower')->whereNumber('user');
    });
});

Route::controller(NotificationController::class)->middleware(['auth:sanctum', 'verified'])->group(function (): void {
    Route::get('/notifications', 'index');
    Route::patch('/notifications/read-all', 'markAllRead');
    Route::patch('/notifications/{notification}/read', 'markRead')->whereUuid('notification');
});
