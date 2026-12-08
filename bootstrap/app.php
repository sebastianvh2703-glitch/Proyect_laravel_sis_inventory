<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
        // El middleware web CSRF corre antes de los middleware de ruta. Mantener
        // no-store también en el rechazo de este endpoint, sin afectar otras rutas.
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            $esConsultaIdentidad = $request->is('personal/consultar-identidad');
            $esConsultaRuc = $request->is('institucion/consultar-ruc');
            $esNotificacion = $request->is('notificaciones/*');
            if ($exception->getStatusCode() !== 419
                || !$request->isMethod('POST')
                || (!$esConsultaIdentidad && !$esConsultaRuc && !$esNotificacion)) {
                return null;
            }

            $respuesta = ($esConsultaIdentidad || $esConsultaRuc)
                ? response()->json([
                    'estado' => 'csrf_invalido',
                    'mensaje' => 'La solicitud expiró. Recargue e inténtelo de nuevo.',
                ], 419)
                : response()->json(['message' => 'La solicitud expiró. Recarga e inténtalo de nuevo.'], 419);

            return $respuesta->header('Cache-Control', 'no-store, private');
        });
    })->create();
