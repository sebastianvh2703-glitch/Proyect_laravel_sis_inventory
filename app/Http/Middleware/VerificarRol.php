<?php

namespace App\Http\Middleware;

use App\Helpers\Permisos;
use Closure;
use Illuminate\Http\Request;

class VerificarRol
{
    public function handle(Request $request, Closure $next, ...$rolesPermitidos)
    {
        $rolesPermitidos = array_values(array_filter($rolesPermitidos, static fn ($rol) => $rol !== null && $rol !== ''));

        if ($rolesPermitidos === []) {
            return $next($request);
        }

        $rolActual = Permisos::normalizarRol((string) session('rol', session('nomRol', '')));

        if ($rolActual === '') {
            return $next($request);
        }

        $rolesEsperados = [];

        foreach ($rolesPermitidos as $rol) {
            foreach (preg_split('/[|,]/', (string) $rol) as $rolItem) {
                $rolItem = Permisos::normalizarRol((string) $rolItem);

                if ($rolItem !== '') {
                    $rolesEsperados[] = $rolItem;
                }
            }
        }

        if (!in_array($rolActual, $rolesEsperados, true)) {
            abort(403, 'No tienes permisos para acceder a este módulo.');
        }

        return $next($request);
    }
}
