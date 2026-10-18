<?php

namespace App\Http\Middleware;

use App\Helpers\Permisos;
use App\Models\Usuario;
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

        $usuario = Usuario::with('rol')->find((int) session('idUsuario', 0));
        $rolActual = Permisos::normalizarRol($usuario?->rol?->nombreRol);

        if (!$usuario || !$usuario->st_registro || !$usuario->rol?->st_registro || $rolActual === '') {
            abort(403, 'No tienes permisos para acceder a este módulo.');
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
