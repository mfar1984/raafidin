<?php

return [

    /*
    | Minutes without activity before the open app signs the user out.
    | Keep SESSION_LIFETIME longer than this, so the sign-out reaches the server.
    */
    'idle_minutes' => (int) env('IDLE_MINUTES', 30),

    /*
    | Sign-in is paused after this many wrong passwords, for this many minutes.
    */
    'login_attempts' => 5,
    'login_pause_minutes' => 15,

    'password_min' => 12,

    /*
    | A first user for a local or test copy, made by `php artisan db:seed`.
    | Leave empty on the live server and use `php artisan user:create` there.
    */
    'seed_user' => [
        'name' => env('SEED_USER_NAME', 'Admin'),
        'email' => env('SEED_USER_EMAIL'),
        'password' => env('SEED_USER_PASSWORD'),
    ],

];
