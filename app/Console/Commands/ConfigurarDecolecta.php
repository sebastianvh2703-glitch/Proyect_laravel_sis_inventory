<?php

namespace App\Console\Commands;

use App\Services\ConsultaIdentidadService;
use App\Services\ResultadoConsultaIdentidad;
use Illuminate\Console\Command;
use Illuminate\Support\Env;
use Dotenv\Dotenv;
use Throwable;

class ConfigurarDecolecta extends Command
{
    protected $signature = 'decolecta:configurar
        {--estado : Muestra el estado sin revelar la API Key}
        {--reemplazar : Permite reemplazar la API Key almacenada en .env}
        {--probar : Prueba la conexiÃ³n RUC con el identificador pÃºblico de ejemplo documentado por Decolecta}';

    protected $description = 'Consulta o actualiza de forma segura la configuraciÃ³n de Decolecta.';

    public function handle(): int
    {
        if ($this->option('estado')) {
            $this->mostrarEstado();
            return self::SUCCESS;
        }

        if ($this->option('probar')) {
            return $this->probarConexion();
        }

        if (!$this->input->isInteractive()) {
            $this->error('La API Key se solicita con entrada oculta. Ejecute el comando desde una terminal interactiva.');
            return self::FAILURE;
        }

        if (!$this->laravel->environment('local', 'testing')) {
            $this->error('Este comando solo escribe .env en local/testing. En staging y producciÃ³n rote la credencial en el gestor de secretos del servidor.');
            return self::FAILURE;
        }

        $rutaEnv = $this->laravel->environmentPath().DIRECTORY_SEPARATOR.'.env';
        if (!is_file($rutaEnv)) {
            $this->error('No existe el archivo .env. Configure DECOLECTA_API_TOKEN en el entorno del servicio y vuelva a ejecutar --estado.');
            return self::FAILURE;
        }

        try {
            $valoresEnv = Dotenv::parse((string) file_get_contents($rutaEnv));
        } catch (Throwable) {
            $this->error('No se pudo leer la configuraciÃ³n local. No se realizaron cambios.');
            return self::FAILURE;
        }

        $tokenActual = trim((string) config('services.decolecta.dni.api_token', ''));
        $tokenEnArchivo = trim((string) ($valoresEnv['DECOLECTA_API_TOKEN'] ?? ''));
        if ($tokenActual !== '' && $tokenEnArchivo !== $tokenActual) {
            $this->error('La API Key activa procede de una variable de entorno externa. RÃ³tela en el gestor que la administra; .env no puede reemplazarla.');
            return self::FAILURE;
        }
        $hayTokenActual = $tokenActual !== '' || $tokenEnArchivo !== '';
        unset($valoresEnv, $tokenEnArchivo);
        if ($hayTokenActual && !$this->option('reemplazar')) {
            $this->error('Ya hay una API Key configurada. Use --reemplazar para iniciar una rotaciÃ³n confirmada.');
            return self::FAILURE;
        }

        if ($hayTokenActual && !$this->confirm('Â¿Desea reemplazar la API Key de Decolecta? El valor actual no se mostrarÃ¡.', false)) {
            $this->warn('OperaciÃ³n cancelada; no se cambiÃ³ la configuraciÃ³n.');
            return self::SUCCESS;
        }

        $tokenNuevo = trim((string) $this->secret('Ingrese la nueva API Key de Decolecta'));
        if ($tokenNuevo === '') {
            $this->error('La API Key no puede estar vacÃ­a. No se realizaron cambios.');
            return self::FAILURE;
        }

        try {
            Env::writeVariable('DECOLECTA_API_TOKEN', $tokenNuevo, $rutaEnv, $hayTokenActual);
            if (DIRECTORY_SEPARATOR !== '\\') {
                @chmod($rutaEnv, 0600);
            }
            $this->callSilently('config:clear');
        } catch (Throwable) {
            $this->error('No se pudo actualizar .env. Verifique permisos del archivo; la API Key no se guardÃ³ en registros.');
            return self::FAILURE;
        } finally {
            unset($tokenNuevo, $tokenActual);
        }

        $this->info('API Key actualizada en la configuraciÃ³n local. El valor no se mostrÃ³.');
        $this->line('La cachÃ© de configuraciÃ³n fue limpiada. Reinicie los procesos persistentes de Laravel si existen.');
        $this->line('Las consultas DNI y RUC siguen deshabilitadas hasta activar sus banderas correspondientes.');

        return self::SUCCESS;
    }

    private function mostrarEstado(): void
    {
        $tokenConfigurado = trim((string) config('services.decolecta.dni.api_token', '')) !== '';
        $consulta = app(ConsultaIdentidadService::class);

        $this->line('API Key: '.($tokenConfigurado ? 'configurada (valor oculto)' : 'no configurada'));
        $this->line('DNI habilitado en este entorno: '.($consulta->estaHabilitadoPara('DNI') ? 'sí' : 'no'));
        $this->line('RUC habilitado en este entorno: '.($consulta->estaHabilitadoPara('RUC') ? 'sí' : 'no'));
        $this->line('Caché de respuestas exitosas: '.max(0, (int) config('services.decolecta.cache_segundos', 86400)).' segundos');

        try {
            $consumo = $consulta->consumoMensual();
            $this->line(sprintf(
                'Consumo interno del mes: %d intentos al proveedor (DNI %d, RUC %d); límite interno %s.',
                $consumo['consultas_proveedor'],
                $consumo['por_tipo']['DNI'],
                $consumo['por_tipo']['RUC'],
                $consumo['limite_interno'] > 0 ? (string) $consumo['limite_interno'] : 'sin límite configurado'
            ));
        } catch (Throwable) {
            $this->warn('No se pudieron leer las métricas. Aplique las migraciones aditivas de consultas documentales.');
        }

        $this->comment('El contador interno no equivale a la cuota facturada por Decolecta. Revise el plan vigente de la cuenta.');
    }

    private function probarConexion(): int
    {
        $consulta = app(ConsultaIdentidadService::class);
        if (!$consulta->estaHabilitadoPara('RUC')) {
            $this->error('La consulta RUC no está habilitada en este entorno. Revise la API Key, DECOLECTA_RUC_ENABLED y el permiso de producción.');
            return self::FAILURE;
        }

        $this->warn('La prueba realizará una consulta real al RUC público de ejemplo incluido en la documentación y puede consumir cuota del proveedor.');
        if (!$this->confirm('¿Continuar con una única consulta de prueba?', false)) {
            $this->info('Prueba cancelada; no se realizó ninguna petición.');
            return self::SUCCESS;
        }

        try {
            $resultado = $consulta->consultarRuc('20601030013', true);
        } catch (Throwable) {
            $this->error('No se pudo completar la prueba. Revise la disponibilidad del servicio y la configuración sin compartir la API Key.');
            return self::FAILURE;
        }

        if ($resultado->estado === ResultadoConsultaIdentidad::ENCONTRADO) {
            $this->info('Conexión RUC satisfactoria. No se imprimieron ni guardaron los datos devueltos.');
            return self::SUCCESS;
        }

        $this->error('La prueba no fue satisfactoria. Resultado interno: '.$resultado->estado.'. No se mostró información del proveedor.');
        return self::FAILURE;
    }
}
