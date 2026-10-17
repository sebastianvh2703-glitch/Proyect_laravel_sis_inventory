<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class VerificarRol
{
    public function handle(Request $request, Closure $next, ?string $rolesPermitidos = null)
    {
        if ($rolesPermitidos === null || $rolesPermitidos === '') {
            return $next($request);
        }

        $rolActual = mb_strtoupper(trim((string) session('rol', session('nomRol', ''))));

        if ($rolActual === '') {
            return $next($request);
        }

        $rolesEsperados = array_map(
            static fn ($rol) => mb_strtoupper(trim((string) $rol)),
            preg_split('/[|,]/', $rolesPermitidos)
        );

        if (!in_array($rolActual, $rolesEsperados, true)) {
            abort(403, 'No tienes permisos para acceder a este módulo.');
        }

        return $next($request);
    }
}
