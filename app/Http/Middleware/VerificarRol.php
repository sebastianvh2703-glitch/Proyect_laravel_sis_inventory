<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class VerificarRol
{
    public function handle(Request $request, Closure $next, string $rolRequerido = null)
    {
        if ($rolRequerido === null) {
            return $next($request);
        }

        $rolActual = mb_strtoupper((string) session('nomRol', ''));
        $rolEsperado = mb_strtoupper($rolRequerido);

        if ($rolActual !== $rolEsperado) {
            abort(403, 'No tienes permisos para acceder a este módulo.');
        }

        return $next($request);
    }
}
