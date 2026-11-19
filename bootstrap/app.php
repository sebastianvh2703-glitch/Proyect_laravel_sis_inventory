<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'sesion' => App\Http\Middleware\VerificarSesion::class,
            'verificarSesion' => App\Http\Middleware\VerificarSesion::class,
            'rol' => App\Http\Middleware\VerificarRol::class,
            'verificarRol' => App\Http\Middleware\VerificarRol::class,
            'validarSesion' => App\Http\Middleware\ValidarSesion::class,
            'validarRol' => App\Http\Middleware\ValidarRol::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
