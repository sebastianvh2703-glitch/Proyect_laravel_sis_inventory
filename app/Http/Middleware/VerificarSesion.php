<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class VerificarSesion
{
    public function handle(Request $request, Closure $next)
    {
        if (!session()->has('idUsuario') && !session()->has('usuario')) {
            return redirect()->route('acceso.index');
        }

        return $next($request);
    }
}
