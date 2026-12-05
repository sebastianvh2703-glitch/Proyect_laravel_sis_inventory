<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;

class VerificarSesion
{
    public function handle(Request $request, Closure $next)
    {
        $idUsuario = (int) session('idUsuario', 0);
        $usuario = $idUsuario > 0
            ? Usuario::with(['rol', 'personal'])->find($idUsuario)
            : null;

        if (!$usuario || !$usuario->cuentaHabilitada()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('acceso.index');
        }

        // Con una contraseña enviada por correo, primero hay que reemplazarla.
        if ($usuario->debe_cambiar_password && !$request->routeIs('password.*', 'logout*', '*cerrar*', '*salir*')) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Debe cambiar su contraseña antes de continuar.'], 403)
                : redirect()->route('password.cambiar');
        }

        return $next($request);
    }
}
