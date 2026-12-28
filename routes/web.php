<?php

use App\Services\Tuntas\TuntasAuthService;
use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::tuntas.landing')->name('tuntas.landing');
Route::livewire('/workspace', 'pages::tuntas.workspace')->name('tuntas.workspace');
Route::livewire('/privasi', 'pages::tuntas.privacy')->name('tuntas.privacy');
Route::livewire('/teacher', 'pages::tuntas.teacher')->name('tuntas.teacher');

Route::get('/masuk/{mode?}/{role?}', function (string $mode = 'login', string $role = 'student') {
    session()->flash('clarvo_open_auth', [
        'mode' => in_array($mode, ['login', 'register'], true) ? $mode : 'login',
        'role' => in_array($role, ['student', 'teacher', 'individual'], true) ? $role : 'student',
    ]);

    return redirect()->route('tuntas.landing');
})->name('tuntas.auth-redirect');

Route::post('/logout', function (TuntasAuthService $auth) {
    $auth->logout();

    return redirect()->route('tuntas.landing');
})->name('tuntas.logout');
