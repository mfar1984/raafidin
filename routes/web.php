<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AuthorityController;
use App\Http\Controllers\CaseController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatFileController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\LawController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\SettingsController;
use App\Support\Firm;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    // The second step, for a person who turned on two-step verification.
    Route::get('/login/code', [LoginController::class, 'code'])->name('login.code');
    Route::post('/login/code', [LoginController::class, 'verify']);
});

Route::middleware(['auth', 'role:active'])->group(function () {
    // Never kept by the browser, so the Back button cannot show the app after signing out.
    Route::get('/', fn () => response()->view('app', ['boot' => [
        'user' => request()->user()->summary() + ['manage' => request()->user()->canManage(), 'admin' => request()->user()->isAdmin()],
        'settings' => Firm::everything(),
    ]])->header('Cache-Control', 'no-store'))->name('home');

    // Tells the server the person is still at work, so the session lasts as long as the open app.
    Route::get('/ping', fn () => response()->noContent());

    Route::get('/chats', [ChatController::class, 'index']);
    Route::post('/chats/ask', [ChatController::class, 'ask']);
    Route::post('/chats/files', [ChatFileController::class, 'store']);
    Route::get('/chats/files/{file}', [ChatFileController::class, 'show'])->whereNumber('file');
    Route::delete('/chats/files/{file}', [ChatFileController::class, 'destroy'])->whereNumber('file');
    Route::get('/chats/{chat}', [ChatController::class, 'show'])->whereNumber('chat');
    Route::patch('/chats/{chat}', [ChatController::class, 'update'])->whereNumber('chat');
    Route::delete('/chats/{chat}', [ChatController::class, 'destroy'])->whereNumber('chat');
    Route::post('/chats/{chat}/stop', [ChatController::class, 'stop'])->whereNumber('chat');
    Route::get('/chats/{chat}/turns/{question}', [ChatController::class, 'turnState'])->whereNumber(['chat', 'question']);
    Route::post('/chats/{chat}/turns/{question}/undo', [ChatController::class, 'undoWorkflow'])->whereNumber(['chat', 'question']);

    Route::get('/cases', [CaseController::class, 'index']);
    Route::post('/cases', [CaseController::class, 'store']);
    Route::middleware('case.open')->group(function () {
        Route::put('/cases/{case}', [CaseController::class, 'update'])->whereNumber('case');
        Route::delete('/cases/{case}', [CaseController::class, 'destroy'])->whereNumber('case');
        Route::put('/cases/{case}/people', [CaseController::class, 'people'])->whereNumber('case');
        Route::post('/cases/{case}/files', [CaseController::class, 'storeFile'])->whereNumber('case');
        Route::delete('/cases/{case}/files/{file}', [CaseController::class, 'destroyFile'])->whereNumber(['case', 'file']);
        Route::post('/cases/{case}/notes', [CaseController::class, 'saveNote'])->whereNumber('case');
        Route::put('/cases/{case}/notes/{note}', [CaseController::class, 'saveNote'])->whereNumber(['case', 'note']);
        Route::delete('/cases/{case}/notes/{note}', [CaseController::class, 'destroyNote'])->whereNumber(['case', 'note']);
    });

    // The law library: every law in it, a search of its text, and the text of one law or provision.
    Route::get('/laws', [LawController::class, 'index']);
    Route::get('/laws/search', [LawController::class, 'search']);
    Route::get('/laws/{law:slug}', [LawController::class, 'show']);
    Route::get('/laws/{law:slug}/provision', [LawController::class, 'provision']);

    // The firm's case bank: everyone reads it, adds to it and corrects it.
    Route::get('/authorities', [AuthorityController::class, 'index']);
    Route::post('/authorities', [AuthorityController::class, 'store']);
    Route::put('/authorities/{authority}', [AuthorityController::class, 'update'])->whereNumber('authority');
    Route::delete('/authorities/{authority}', [AuthorityController::class, 'destroy'])->whereNumber('authority');

    // The firm's drafting guides: everyone reads them, the people who look after the settings change them.
    Route::get('/guides', [GuideController::class, 'index']);

    // A person's own sign-in.
    Route::post('/account/password', [AccountController::class, 'password']);
    Route::post('/account/2fa/start', [AccountController::class, 'twoFactorStart']);
    Route::post('/account/2fa/confirm', [AccountController::class, 'twoFactorConfirm']);
    Route::post('/account/2fa/codes', [AccountController::class, 'twoFactorCodes']);
    Route::post('/account/2fa/off', [AccountController::class, 'twoFactorOff']);

    Route::get('/people', [PeopleController::class, 'index']);
    Route::post('/activity', [SettingsController::class, 'activity']);

    // The firm's settings, the log and backups: for the people the firm trusts with them.
    Route::middleware('role:manage')->group(function () {
        Route::put('/settings/firm/{key}', [CaseController::class, 'saveSetting']);
        Route::put('/settings/{group}', [SettingsController::class, 'save'])->whereIn('group', Firm::GROUPS);
        Route::get('/settings/state', [SettingsController::class, 'show']);
        Route::get('/settings/log', [SettingsController::class, 'log']);
        Route::get('/settings/log/download', [SettingsController::class, 'logDownload']);
        Route::post('/settings/backup', [SettingsController::class, 'backup']);
        Route::post('/laws/import', [LawController::class, 'import']);
        Route::get('/laws-check', [LawController::class, 'check']);
        Route::post('/laws-check', [LawController::class, 'checkStart']);
        Route::post('/laws-check/step', [LawController::class, 'checkStep']);
        Route::post('/laws-check/stop', [LawController::class, 'checkStop']);
        Route::post('/laws-check/clear/{law:slug}', [LawController::class, 'checkClear']);
        Route::post('/guides', [GuideController::class, 'store']);
        Route::put('/guides/{guide}', [GuideController::class, 'update'])->whereNumber('guide');
        Route::delete('/guides/{guide}', [GuideController::class, 'destroy'])->whereNumber('guide');
    });

    Route::middleware('role:admin')->group(function () {
        Route::post('/people', [PeopleController::class, 'store']);
        Route::put('/people/{user}', [PeopleController::class, 'update'])->whereNumber('user');
        Route::get('/settings/backup/download', [SettingsController::class, 'backupDownload']);
    });

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
