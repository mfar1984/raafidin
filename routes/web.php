<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CaseController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatFileController;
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

    Route::get('/chats', [ChatController::class, 'index']);
    Route::post('/chats/ask', [ChatController::class, 'ask']);
    Route::post('/chats/files', [ChatFileController::class, 'store']);
    Route::get('/chats/files/{file}', [ChatFileController::class, 'show'])->whereNumber('file');
    Route::delete('/chats/files/{file}', [ChatFileController::class, 'destroy'])->whereNumber('file');
    Route::get('/chats/{chat}', [ChatController::class, 'show'])->whereNumber('chat');
    Route::patch('/chats/{chat}', [ChatController::class, 'update'])->whereNumber('chat');

    Route::get('/cases', [CaseController::class, 'index']);
    Route::post('/cases', [CaseController::class, 'store']);
    Route::put('/cases/{case}', [CaseController::class, 'update'])->whereNumber('case');
    Route::delete('/cases/{case}', [CaseController::class, 'destroy'])->whereNumber('case');
    Route::post('/cases/{case}/files', [CaseController::class, 'storeFile'])->whereNumber('case');
    Route::delete('/cases/{case}/files/{file}', [CaseController::class, 'destroyFile'])->whereNumber(['case', 'file']);
    Route::put('/settings/firm/{key}', [CaseController::class, 'saveSetting']);

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
