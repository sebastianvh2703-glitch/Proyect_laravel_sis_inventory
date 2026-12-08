<?php

namespace App\Providers;

use App\Models\Bien;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use App\Services\ConsultaIdentidadService;
use App\Services\ProveedorIdentidadDecolectaDni;
use App\Services\ProveedorIdentidadDecolectaRuc;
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

            $tokenRuc = trim((string) $configuracion->get('services.decolecta.ruc.api_token', ''));
            $rucSolicitado = (bool) $configuracion->get('services.decolecta.ruc.enabled', false);
            $rucProduccionPermitido = (bool) $configuracion->get('services.decolecta.ruc.production_enabled', false);
            $entornoRucPermitido = $app->environment('local', 'testing')
                || ($esProduccion && $rucProduccionPermitido);
            $rucHabilitado = $rucSolicitado && $tokenRuc !== '' && $entornoRucPermitido;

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

            if ($rucHabilitado) {
                $proveedores['RUC'] = new ProveedorIdentidadDecolectaRuc(
                    $tokenRuc,
                    (int) $configuracion->get('services.decolecta.ruc.connect_timeout', 3),
                    (int) $configuracion->get('services.decolecta.ruc.timeout', 8)
                );
                $habilitados['RUC'] = true;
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
            $usuario = Usuario::with(['rol', 'personal'])->find((int) session('idUsuario'));
            $totalBienes = 0;

            if ($usuario && $usuario->cuentaHabilitada()) {
                $consulta = Bien::query();
                $alcance = app(AlcanceOrganizacional::class);

                if (!$alcance->esAdministrador($usuario)) {
                    $consulta->whereHas('sala', function ($salas) use ($alcance, $usuario): void {
                        $alcance->aplicarAmbitoSalas($salas, $usuario);
                    });
                }

                $totalBienes = $consulta->count();
            }

            $view->with('totalBienesAccesibles', $totalBienes);
        });
    }
}
