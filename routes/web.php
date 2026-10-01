<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\HomeController;

Route::controller(UsuarioController::class)->group(function () {
    Route::get('/', 'index')->name('acceso.index');
    Route::post('login-usuario', 'login_usurio')->name('login.usuario');
});
Route::controller(HomeController::class)->group(function(){
Route::get('home','index')->name('home.index');
Route::get('salir','salir_sistema')->name('salir.index');
});