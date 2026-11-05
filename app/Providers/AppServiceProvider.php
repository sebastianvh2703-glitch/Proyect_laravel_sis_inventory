<?php

namespace App\Providers;

use App\Helpers\Permisos;
use App\Models\Bien;
use App\Models\Usuario;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('partials.sidebar', function ($view) {
            $usuario = Usuario::with('rol')->find((int) session('idUsuario'));
            $totalBienes = 0;

            if ($usuario && $usuario->st_registro && $usuario->rol && $usuario->rol->st_registro) {
                $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
                $consulta = Bien::query();

                if ($rol !== 'ADMINISTRADOR') {
                    $idsProgramas = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
                    $consulta->whereHas('sala', function ($query) use ($idsProgramas) {
                        $query->whereIn('idProgramaEstudio', $idsProgramas ?: [0]);
                    });
                }

                $totalBienes = $consulta->count();
            }

            $view->with('totalBienesAccesibles', $totalBienes);
        });
    }
}
