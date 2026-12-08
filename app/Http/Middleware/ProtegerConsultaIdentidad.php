<?php

namespace App\Http\Middleware;

use App\Helpers\Permisos;
use App\Models\Usuario;
use Closure;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Autentica y autoriza el endpoint con el estado vigente, y aplica su límite
 * configurable (5 solicitudes/minuto por defecto) por usuario y por IP.
 */
final class ProtegerConsultaIdentidad
{
    // Ajustar estos valores cuando la institución apruebe la política definitiva.
    private const VENTANA_SEGUNDOS = 60;
    private const LOCK_SEGUNDOS = 10;
    private const ESPERA_LOCK_SEGUNDOS = 5;

    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly CacheManager $cache
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $idUsuario = (int) $request->session()->get('idUsuario', 0);
            $usuario = $idUsuario > 0
                ? Usuario::withTrashed()
                    ->with([
                        'rol' => fn ($query) => $query->withTrashed(),
                        'personal' => fn ($query) => $query->withTrashed(),
                    ])
                    ->find($idUsuario)
                : null;

            if (!$usuario || !$usuario->cuentaHabilitada()) {
                if ($usuario) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                return response()->json([
                    'estado' => 'sesion_no_habilitada',
                    'mensaje' => 'La sesión no está habilitada para esta consulta.',
                ], 401);
            }

            $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
            if ($rol !== 'ADMINISTRADOR') {
                return response()->json([
                    'estado' => 'no_autorizado',
                    'mensaje' => 'No tiene autorización para realizar esta operación.',
                ], 403);
            }

            $request->attributes->set('consultaIdentidad.usuario', $usuario);
            $claves = [
                'consulta-identidad:usuario:' . $idUsuario,
                'consulta-identidad:ip:' . (string) $request->ip(),
            ];

            $store = $this->cache->store();
            $driver = config('cache.stores.' . $this->cache->getDefaultDriver() . '.driver');
            $maxIntentos = max(1, (int) config('services.decolecta.limite_por_minuto', 5));

            if (!in_array($driver, ['database', 'redis', 'memcached', 'dynamodb'], true)
                || !($store->getStore() instanceof LockProvider)) {
                throw new \RuntimeException('El almacén configurado no garantiza locks compartidos para la consulta de identidad.');
            }

            // Un lock compartido serializa comprobación y reserva de ambos cupos.
            // Se libera antes de ejecutar el controlador/proveedor.
            $nombresLocks = array_map(
                static fn (string $clave): string => 'consulta-identidad:limite:' . hash('sha256', $clave),
                $claves
            );
            $decision = $this->conLocksOrdenados($store, $nombresLocks, function () use ($claves, $maxIntentos): array {
                $espera = 0;
                foreach ($claves as $clave) {
                    if ($this->limiter->tooManyAttempts($clave, $maxIntentos)) {
                        $espera = max($espera, $this->limiter->availableIn($clave));
                    }
                }

                if ($espera > 0) {
                    return ['permitida' => false, 'espera' => $espera];
                }

                foreach ($claves as $clave) {
                    $this->limiter->hit($clave, self::VENTANA_SEGUNDOS);
                }

                return ['permitida' => true, 'espera' => 0];
            });

            if (!$decision['permitida']) {
                return response()->json([
                    'estado' => 'limite_alcanzado',
                    'mensaje' => 'Se alcanzó el límite de consultas. Inténtelo más tarde.',
                ], 429)->header('Retry-After', (string) max(1, $decision['espera']));
            }

            return $next($request);
        } catch (Throwable) {
            $correlacion = (string) Str::uuid();
            Log::error('Falló la protección de una consulta de identidad.', ['correlation_id' => $correlacion]);

            return response()->json([
                'estado' => 'error_interno',
                'mensaje' => 'No se pudo completar la consulta. Puede continuar con el ingreso manual.',
            ], 500);
        }
    }

    /**
     * Ejecuta la secciÃ³n crÃ­tica con locks por dimensiÃ³n, adquiridos siempre
     * en el mismo orden para evitar deadlocks entre solicitudes concurrentes.
     *
     * @param array<int, string> $nombres
     */
    private function conLocksOrdenados($store, array $nombres, Closure $operacion): mixed
    {
        sort($nombres, SORT_STRING);
        $limite = microtime(true) + self::ESPERA_LOCK_SEGUNDOS;

        do {
            $locks = [];
            $adquiridos = true;

            try {
                foreach ($nombres as $nombre) {
                    $lock = $store->lock($nombre, self::LOCK_SEGUNDOS);
                    if (!$lock->get()) {
                        $adquiridos = false;
                        break;
                    }
                    $locks[] = $lock;
                }
            } catch (Throwable $excepcion) {
                $this->liberarLocks($locks);
                throw $excepcion;
            }

            if ($adquiridos) {
                try {
                    return $operacion();
                } finally {
                    $this->liberarLocks($locks);
                }
            }

            $this->liberarLocks($locks);

            if (microtime(true) >= $limite) {
                throw new LockTimeoutException();
            }

            usleep(10000);
        } while (true);
    }

    /** @param array<int, \Illuminate\Contracts\Cache\Lock> $locks */
    private function liberarLocks(array $locks): void
    {
        $error = null;
        foreach (array_reverse($locks) as $lock) {
            try {
                $lock->release();
            } catch (Throwable $excepcion) {
                $error ??= $excepcion;
            }
        }

        if ($error !== null) {
            throw $error;
        }
    }
}
