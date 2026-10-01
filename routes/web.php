<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UsuarioController;

Route::get('/', function () {
    return view('welcome');
});
Route::controller(UsuarioController::class)->group(function () {
    Route::get('/', 'index')->name('acceso.index');
    Route::post('login-usuario', 'login_usurio')->name('login.usuario');
});
