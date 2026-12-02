<?php

namespace App\Providers;

use App\Helpers\Permisos;
use App\Models\Bien;
use App\Models\Usuario;
use App\Services\ConsultaIdentidadService;
use App\Services\ProveedorIdentidadDecolectaDni;
use App\Services\ProveedorIdentidadSimuladoLocal;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ConsultaIdentidadService::class, function ($app) {
            $configuracion = $app['config'];
            $entorno = $app->environment();
            $esProduccion = $entorno === 'production';
            $tokenDecolecta = trim((string) $configuracion->get('services.decolecta.dni.api_token', ''));
            $decolectaSolicitado = (bool) $configuracion->get('services.decolecta.dni.enabled', false);
            $decolectaProduccionPermitido = (bool) $configuracion->get('services.decolecta.dni.production_enabled', false);
            $entornoDecolectaPermitido = $app->environment('local', 'testing')
                || ($esProduccion && $decolectaProduccionPermitido);
            $decolectaHabilitado = $decolectaSolicitado
                && $tokenDecolecta !== ''
                && $entornoDecolectaPermitido;

            $proveedores = [];
            $habilitados = [];

            if ($decolectaHabilitado) {
                $proveedores['DNI'] = new ProveedorIdentidadDecolectaDni(
                    $tokenDecolecta,
                    (int) $configuracion->get('services.decolecta.dni.connect_timeout', 3),
                    (int) $configuracion->get('services.decolecta.dni.timeout', 8)
                );
                $habilitados['DNI'] = true;
            }

            $simulacionPermitida = !$esProduccion
                && !$decolectaSolicitado
                && $app->environment('local', 'testing')
                && (bool) $configuracion->get('services.identidad_simulada.habilitada', false);

            if ($simulacionPermitida) {
                $simulador = new ProveedorIdentidadSimuladoLocal();
                foreach (['DNI', 'CE', 'PASAPORTE'] as $codigo) {
                    // Una selección explícita de Decolecta nunca cae silenciosamente al simulador.
                    if ($codigo === 'DNI' && $decolectaSolicitado) {
                        continue;
                    }
                    $proveedores[$codigo] = $simulador;
                    $habilitados[$codigo] = true;
                }
            }

            return new ConsultaIdentidadService($proveedores, $habilitados);
        });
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
