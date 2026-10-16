<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class ValidarRol
{
    public function handle(Request $request, Closure $next, string $rolRequerido = null)
    {
        if ($rolRequerido === null) {
            return $next($request);
        }

        $rolActual = mb_strtoupper((string) session('nomRol', ''));

        if ($rolActual === '') {
            return $next($request);
        }

        $rolesEsperados = array_map(
            fn ($rol) => mb_strtoupper(trim((string) $rol)),
            preg_split('/[|,]/', $rolRequerido)
        );

        if (!in_array($rolActual, $rolesEsperados, true)) {
            abort(403, 'No tienes permisos para acceder a este módulo.');
        }

        return $next($request);
    }
}
