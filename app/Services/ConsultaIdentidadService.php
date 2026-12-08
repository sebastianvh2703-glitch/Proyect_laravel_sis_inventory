<?php

namespace App\Services;

use App\Contracts\ProveedorIdentidad;
use App\Contracts\ProveedorIdentidadExterno;
use App\Contracts\ProveedorIdentidadSimulado;
use App\Exceptions\ErrorTecnicoProveedorIdentidad;
use App\Models\TipoDocumento;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Coordinador de consultas documentales. Los datos del proveedor solo se devuelven
 * para revisiÃ³n; la mÃ©trica persistente nunca contiene documentos ni datos personales.
 */
final class ConsultaIdentidadService
{
    /**
     * @param array<string, ProveedorIdentidad> $proveedoresPorTipo
     * @param array<string, bool> $proveedoresHabilitados
     */
    public function __construct(
        private readonly array $proveedoresPorTipo = [],
        private readonly array $proveedoresHabilitados = []
    ) {
    }

    public function consultar(
        mixed $idTipoDocumento,
        mixed $numeroDocumento,
        ?int $idPersonal = null,
        bool $forzarActualizacion = false
    ): ResultadoConsultaIdentidad {
        $datos = ReglasDocumentoPersonal::validarParaConsulta($idTipoDocumento, $numeroDocumento, $idPersonal);
        $tipo = TipoDocumento::query()
            ->where('idTipoDocumento', (int) $datos['idTipoDocumento'])
            ->where('st_registro', true)
            ->firstOrFail();
        $codigo = (string) $tipo->codigo;

        $proveedor = $this->proveedoresPorTipo[$codigo] ?? null;
        if ($proveedor === null) {
            return in_array($codigo, ['DNI', 'RUC'], true)
                ? ResultadoConsultaIdentidad::noHabilitado()
                : ResultadoConsultaIdentidad::noCompatible();
        }

        if (!$proveedor instanceof ProveedorIdentidad || !$proveedor->soporta($codigo)) {
            return ResultadoConsultaIdentidad::noCompatible();
        }

        if (($this->proveedoresHabilitados[$codigo] ?? false) !== true) {
            return ResultadoConsultaIdentidad::noHabilitado();
        }

        return $this->consultarProveedor($codigo, (string) $datos['numeroDocumento'], $proveedor, $forzarActualizacion);
    }

    public function consultarRuc(mixed $numeroRuc, bool $forzarActualizacion = false): ResultadoConsultaIdentidad
    {
        $numero = is_scalar($numeroRuc) ? trim((string) $numeroRuc) : '';
        Validator::make(['ruc' => $numero], [
            'ruc' => ['required', 'string', 'regex:/^[0-9]{11}$/D'],
        ], [
            'ruc.required' => 'Ingrese un RUC para consultar.',
            'ruc.regex' => 'El RUC debe contener exactamente 11 dÃ­gitos.',
        ])->validate();

        $proveedor = $this->proveedoresPorTipo['RUC'] ?? null;
        if ($proveedor === null || ($this->proveedoresHabilitados['RUC'] ?? false) !== true) {
            return ResultadoConsultaIdentidad::noHabilitado();
        }

        if (!$proveedor instanceof ProveedorIdentidad || !$proveedor->soporta('RUC')) {
            return ResultadoConsultaIdentidad::noCompatible();
        }

        return $this->consultarProveedor('RUC', $numero, $proveedor, $forzarActualizacion);
    }

    /** Métricas internas; no equivalen a facturación ni al contador oficial del proveedor. */
    public function consumoMensual(): array
    {
        $periodo = Carbon::now()->format('Y-m');
        $intentosProveedor = (int) DB::table('consumo_consultas_documento')
            ->where('periodo', $periodo)
            ->value('intentos_externos');
        $porTipo = DB::table('consultas_documento_intentos')
            ->where('periodo', $periodo)
            ->where('origen', 'proveedor')
            ->select('tipo_documento', DB::raw('COUNT(*) AS total'))
            ->groupBy('tipo_documento')
            ->pluck('total', 'tipo_documento')
            ->map(fn ($total) => (int) $total)
            ->all();
        $intentosTotales = (int) DB::table('consultas_documento_intentos')
            ->where('periodo', $periodo)
            ->count();
        $limite = max(0, (int) config('services.decolecta.limite_mensual_interno', 100));
        $umbral = min(100, max(1, (int) config('services.decolecta.umbral_advertencia', 80)));

        return [
            'intentos_internos' => $intentosTotales,
            'consultas_proveedor' => $intentosProveedor,
            'por_tipo' => ['DNI' => $porTipo['DNI'] ?? 0, 'RUC' => $porTipo['RUC'] ?? 0],
            'limite_interno' => $limite,
            'restantes_internos' => $limite > 0 ? max(0, $limite - $intentosProveedor) : null,
            'advertencia' => $limite > 0 && $intentosProveedor >= (int) ceil($limite * $umbral / 100),
        ];
    }

    public function estaHabilitadoPara(string $codigoTipoDocumento): bool
    {
        $proveedor = $this->proveedoresPorTipo[$codigoTipoDocumento] ?? null;

        return $proveedor instanceof ProveedorIdentidad
            && $proveedor->soporta($codigoTipoDocumento)
            && ($this->proveedoresHabilitados[$codigoTipoDocumento] ?? false) === true;
    }

    public function esSimuladoPara(string $codigoTipoDocumento): bool
    {
        return $this->estaHabilitadoPara($codigoTipoDocumento)
            && ($this->proveedoresPorTipo[$codigoTipoDocumento] ?? null) instanceof ProveedorIdentidadSimulado;
    }

    private function consultarProveedor(
        string $codigo,
        string $numero,
        ProveedorIdentidad $proveedor,
        bool $forzarActualizacion
    ): ResultadoConsultaIdentidad {
        if (!$proveedor instanceof ProveedorIdentidadExterno) {
            return $this->invocarProveedor($proveedor, $numero);
        }

        // DNI/RUC tienen un espacio de búsqueda corto: una clave SHA-256 simple
        // podría recuperarse por fuerza bruta si alguien leyera el almacén de caché.
        $hash = hash_hmac('sha256', $codigo . "\0" . $numero, (string) config('app.key'));
        $claveCache = 'decolecta:documento:' . $hash;
        $store = Cache::store();

        if (!$forzarActualizacion && ($cacheado = $this->leerCache($store, $claveCache, $codigo)) !== null) {
            $this->registrarIntentoCache($codigo);
            return $cacheado;
        }

        if (!($store->getStore() instanceof LockProvider)) {
            return ResultadoConsultaIdentidad::indisponible();
        }

        try {
            return $store->lock('decolecta:bloqueo:' . $hash, max(15, (int) config('services.decolecta.timeout', 8) + 10))
                ->block(10, function () use ($store, $claveCache, $codigo, $numero, $proveedor, $forzarActualizacion): ResultadoConsultaIdentidad {
                    if (!$forzarActualizacion && ($cacheado = $this->leerCache($store, $claveCache, $codigo)) !== null) {
                        $this->registrarIntentoCache($codigo);
                        return $cacheado;
                    }

                    $reserva = $this->reservarIntentoExterno($codigo);
                    if ($reserva === null) {
                        return ResultadoConsultaIdentidad::limiteAlcanzado();
                    }

                    $inicio = microtime(true);
                    $resultado = $this->invocarProveedor($proveedor, $numero);
                    $duracion = max(0, (int) round((microtime(true) - $inicio) * 1000));
                    $this->finalizarIntentoExterno($reserva, $resultado, $duracion);

                    if ($resultado->estado === ResultadoConsultaIdentidad::ENCONTRADO) {
                        $this->guardarCache($store, $claveCache, $resultado);
                    }

                    return $resultado;
                });
        } catch (LockTimeoutException) {
            return ResultadoConsultaIdentidad::indisponible();
        }
    }

    private function invocarProveedor(ProveedorIdentidad $proveedor, string $numero): ResultadoConsultaIdentidad
    {
        try {
            $resultado = $proveedor->consultar($numero);
        } catch (ErrorTecnicoProveedorIdentidad) {
            return ResultadoConsultaIdentidad::indisponible();
        }

        if (!$resultado instanceof ResultadoConsultaIdentidad) {
            throw new LogicException('El proveedor de identidad devolviÃ³ un resultado no normalizado.');
        }

        return $resultado;
    }

    private function leerCache($store, string $clave, string $codigo): ?ResultadoConsultaIdentidad
    {
        $cifrado = $store->get($clave);
        if (!is_string($cifrado) || $cifrado === '') {
            return null;
        }

        try {
            $datos = json_decode(Crypt::decryptString($cifrado), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($datos)) {
                throw new \UnexpectedValueException();
            }

            $resultado = $codigo === 'DNI'
                ? ResultadoConsultaIdentidad::encontrado($datos['nombre'] ?? null, $datos['apellido'] ?? null)
                : ResultadoConsultaIdentidad::documentoEncontrado($datos);

            return $resultado->estado === ResultadoConsultaIdentidad::ENCONTRADO ? $resultado : null;
        } catch (Throwable) {
            $store->forget($clave);
            return null;
        }
    }

    private function guardarCache($store, string $clave, ResultadoConsultaIdentidad $resultado): void
    {
        $ttl = max(0, (int) config('services.decolecta.cache_segundos', 86400));
        if ($ttl < 1) {
            return;
        }

        $datos = $resultado->datosNormalizados !== []
            ? $resultado->datosNormalizados
            : ['nombre' => $resultado->nombreSugerido, 'apellido' => $resultado->apellidoSugerido];

        try {
            $store->put($clave, Crypt::encryptString(json_encode($datos, JSON_THROW_ON_ERROR)), $ttl);
        } catch (Throwable) {
            // Un fallo de cachÃ© no invalida una respuesta vÃ¡lida del proveedor.
        }
    }

    /** Reserva de cuota atÃ³mica: se cuenta antes de la llamada para no perder intentos si el proceso cae. */
    private function reservarIntentoExterno(string $codigo): ?array
    {
        $periodo = Carbon::now()->format('Y-m');
        $correlacion = (string) Str::uuid();
        $limite = max(0, (int) config('services.decolecta.limite_mensual_interno', 100));

        return DB::transaction(function () use ($periodo, $codigo, $correlacion, $limite): ?array {
            DB::table('consumo_consultas_documento')->insertOrIgnore([
                'periodo' => $periodo,
                'intentos_externos' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $consumo = DB::table('consumo_consultas_documento')->where('periodo', $periodo)->lockForUpdate()->first();
            if (!$consumo || ($limite > 0 && (int) $consumo->intentos_externos >= $limite)) {
                return null;
            }

            DB::table('consumo_consultas_documento')->where('periodo', $periodo)->update([
                'intentos_externos' => (int) $consumo->intentos_externos + 1,
                'updated_at' => now(),
            ]);

            $id = DB::table('consultas_documento_intentos')->insertGetId([
                'periodo' => $periodo,
                'tipo_documento' => $codigo,
                'origen' => 'proveedor',
                'resultado' => 'iniciado',
                'duracion_ms' => null,
                'correlacion' => $correlacion,
                'created_at' => now(),
            ]);

            return ['id' => $id, 'correlacion' => $correlacion];
        });
    }

    private function finalizarIntentoExterno(array $reserva, ResultadoConsultaIdentidad $resultado, int $duracion): void
    {
        try {
            DB::table('consultas_documento_intentos')->where('id', $reserva['id'])->update([
                'resultado' => $resultado->estado,
                'duracion_ms' => $duracion,
            ]);
        } catch (Throwable) {
            Log::warning('No se pudo cerrar el registro de consumo de Decolecta.', [
                'correlation_id' => $reserva['correlacion'],
            ]);
        }
    }

    private function registrarIntentoCache(string $codigo): void
    {
        try {
            DB::table('consultas_documento_intentos')->insert([
                'periodo' => Carbon::now()->format('Y-m'),
                'tipo_documento' => $codigo,
                'origen' => 'cache',
                'resultado' => ResultadoConsultaIdentidad::ENCONTRADO,
                'duracion_ms' => 0,
                'correlacion' => (string) Str::uuid(),
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            Log::warning('No se pudo registrar una consulta atendida desde cachÃ©.');
        }
    }
}
