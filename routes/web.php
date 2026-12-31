<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    // The app's screens. Never kept by the browser, so Back after signing out shows nothing.
    Route::get('/', fn () => response()->view('app')->header('Cache-Control', 'no-store'))->name('home');

    // Called now and then while the app is in use, so the session does not end under an active user.
    Route::get('/ping', fn () => response()->noContent());

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
