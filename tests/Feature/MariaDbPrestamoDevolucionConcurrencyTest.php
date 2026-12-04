<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\PrestamoBien;
use App\Models\PrestamoBienDetalle;
use App\Models\Sala;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Prueba opt-in del flujo real del controlador con dos procesos PHP y PDOs
 * independientes. Nunca ejecuta migraciones y solo limpia fixtures propios.
 */
class MariaDbPrestamoDevolucionConcurrencyTest extends TestCase
{
    private const TABLAS_CONTADAS = [
        'bienes',
        'prestamos_bien',
        'prestamo_bien_detalles',
        'prestamos_bien_vigentes',
        'devoluciones_prestamo_bien',
        'movimientos_bien',
        'movimiento_bien_detalles',
    ];

    public function test_dos_devoluciones_concurrentes_de_un_prestamo_cierran_el_padre(): void
    {
        if (getenv('INVENTRA_RUN_MARIADB_RETURN_CONCURRENCY') !== '1') {
            $this->markTestSkipped('Prueba opt-in: requiere autorización explícita para escribir fixtures sintéticos en sis_inventario.');
        }

        $connectionName = (string) config('database.default');
        $connectionConfig = config("database.connections.{$connectionName}", []);
        $this->assertSame('mysql', $connectionConfig['driver'] ?? null);
        $this->assertSame('sis_inventario', $connectionConfig['database'] ?? null);
        $this->assertSame('127.0.0.1', $connectionConfig['host'] ?? null);
        $this->assertSame('3306', (string) ($connectionConfig['port'] ?? ''));
        $this->assertEmpty($connectionConfig['url'] ?? null);

        $backupPath = (string) getenv('INVENTRA_TEST_BACKUP_PATH');
        $expectedHash = strtolower((string) getenv('INVENTRA_TEST_BACKUP_SHA256'));
        $projectPath = realpath(base_path());
        $resolvedBackup = $backupPath !== '' ? realpath($backupPath) : false;
        $this->assertNotFalse($resolvedBackup, 'Debe indicarse el respaldo externo verificado.');
        $this->assertFalse(str_starts_with(strtolower($resolvedBackup), strtolower($projectPath . DIRECTORY_SEPARATOR)));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $expectedHash);
        $this->assertSame($expectedHash, strtolower(hash_file('sha256', $resolvedBackup)));

        $connection = DB::connection($connectionName);
        $identity = $connection->selectOne('SELECT DATABASE() AS database_name, VERSION() AS version');
        $this->assertSame('sis_inventario', $identity->database_name);
        $this->assertStringStartsWith('10.4.32-MariaDB', (string) $identity->version);

        foreach (self::TABLAS_CONTADAS as $table) {
            $engine = $connection->selectOne(
                'SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            );
            $this->assertSame('InnoDB', $engine?->engine, "La tabla {$table} debe ser InnoDB.");
        }

        $countsBefore = $this->conteos($connection);
        $actor = Usuario::with(['rol', 'personal'])
            ->where('st_registro', true)
            ->whereHas('rol', fn ($query) => $query->where('st_registro', true)->whereRaw('UPPER(nombreRol) = ?', ['ADMINISTRADOR']))
            ->get()
            ->first(fn (Usuario $usuario) => $usuario->cuentaHabilitada());
        $this->assertNotNull($actor, 'Se requiere una cuenta Administrador habilitada como actor de prueba.');

        $sala = Sala::with(['programaEstudio', 'dependencia'])
            ->where('st_registro', true)
            ->orderBy('idSala')
            ->get()
            ->first(fn (Sala $sala) =>
                (($sala->idProgramaEstudio !== null) xor ($sala->idDependencia !== null))
                && ($sala->idProgramaEstudio !== null
                    ? (bool) $sala->programaEstudio?->st_registro
                    : (bool) $sala->dependencia?->st_registro)
            );
        $this->assertNotNull($sala, 'Se requiere una sala activa con adscripción institucional válida.');

        $tipoId = $connection->table('tipos')->orderBy('idTipo')->value('idTipo');
        $estadoId = $connection->table('estados')->orderBy('idEstado')->value('idEstado');
        $estadoOperativoId = $connection->table('estados_operativos_bien')->where('codigo', 'DISPONIBLE')->value('idEstadoOperativo');
        $this->assertNotNull($tipoId);
        $this->assertNotNull($estadoId);
        $this->assertNotNull($estadoOperativoId);

        $marker = 'F3A-RET-' . strtoupper(Str::random(12));
        $fixtureBienes = [];
        $fixtureDetalles = [];
        $fixturePrestamoId = null;
        $tempDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inventra-return-' . Str::uuid();
        $fixtureCommitted = false;

        try {
            $connection->beginTransaction();
            foreach ([1, 2, 3] as $number) {
                $fixtureBienes[] = (int) $connection->table('bienes')->insertGetId([
                    'idSala' => $sala->idSala,
                    'idTipo' => $tipoId,
                    'idEstado' => $estadoId,
                    'idEstadoOperativo' => $estadoOperativoId,
                    'descripcion' => "{$marker} BIEN SINTETICO {$number}",
                    'cbi' => substr($marker, 0, 17) . '-' . $number,
                    'st_registro' => true,
                    'fechaCrea' => now(),
                    'pcTerminalCrea' => $marker,
                ], 'idBien');
            }

            $fixturePrestamoId = (int) $connection->table('prestamos_bien')->insertGetId([
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => 'Destinatario sintético de prueba',
                'fechaPrestamo' => now(),
                'fechaPrevistaRetorno' => now()->addDay()->toDateString(),
                'estado' => 'VIGENTE',
                'idUsuario' => $actor->idUsuario,
                'nombreUsuario' => $actor->nickname,
                'observaciones' => $marker,
                'fechaRegistro' => now(),
            ], 'idPrestamoBien');

            foreach ($fixtureBienes as $bienId) {
                $fixtureDetalles[] = (int) $connection->table('prestamo_bien_detalles')->insertGetId([
                    'idPrestamoBien' => $fixturePrestamoId,
                    'idBien' => $bienId,
                    'idSalaOrigen' => $sala->idSala,
                    'nombreSalaOrigen' => $sala->nombre,
                ], 'idPrestamoBienDetalle');
                $connection->table('prestamos_bien_vigentes')->insert([
                    'idBien' => $bienId,
                    'idPrestamoBien' => $fixturePrestamoId,
                ]);
            }
            $connection->commit();
            $fixtureCommitted = true;

            mkdir($tempDirectory, 0700, true);
            $workerCode = <<<'PHP'
require getenv('INVENTRA_PROJECT_ROOT') . '/vendor/autoload.php';
$app = require getenv('INVENTRA_PROJECT_ROOT') . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
$identity = $db->selectOne('SELECT DATABASE() AS db, VERSION() AS version');
if ($identity->db !== 'sis_inventario' || !str_starts_with((string) $identity->version, '10.4.32-MariaDB')) {
    file_put_contents(getenv('INVENTRA_WORKER_RESULT'), json_encode(['ok' => false, 'reason' => 'database_identity']));
    exit(2);
}
session()->put('idUsuario', (int) getenv('INVENTRA_WORKER_USER_ID'));
file_put_contents(getenv('INVENTRA_WORKER_READY'), 'ready');
$deadline = microtime(true) + 30;
while (!file_exists(getenv('INVENTRA_WORKER_GO')) && microtime(true) < $deadline) usleep(1000);
if (!file_exists(getenv('INVENTRA_WORKER_GO'))) {
    file_put_contents(getenv('INVENTRA_WORKER_RESULT'), json_encode(['ok' => false, 'reason' => 'barrier_timeout']));
    exit(3);
}
try {
    $request = Illuminate\Http\Request::create('/movimientos-bienes/devolver', 'POST', [
        'idPrestamoBienDetalle' => (int) getenv('INVENTRA_WORKER_DETAIL_ID'),
        'condicionFisica' => 'BUENO',
        'observaciones' => getenv('INVENTRA_WORKER_MARKER'),
    ]);
    $response = $app->make(App\Http\Controllers\OperacionesBienController::class)->devolverPrestamo(
        $request,
        $app->make(App\Services\AlcanceOrganizacional::class),
        $app->make(App\Services\OperacionesBienService::class),
        $app->make(App\Services\BloqueoIntegridadBienes::class)
    );
    file_put_contents(getenv('INVENTRA_WORKER_RESULT'), json_encode([
        'ok' => $response->getStatusCode() === 200,
        'status' => $response->getStatusCode(),
        'movement_id' => $response->getData(true)['idMovimientoBien'] ?? null,
    ]));
} catch (Throwable $exception) {
    $status = $exception instanceof Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
        ? $exception->getStatusCode()
        : null;
    file_put_contents(getenv('INVENTRA_WORKER_RESULT'), json_encode([
        'ok' => false,
        'status' => $status,
        'exception' => get_class($exception),
    ]));
    exit($status === 409 ? 0 : 4);
}
PHP;

            $ejecutarConcurrentes = function (array $detalleIds, string $fase) use ($workerCode, $tempDirectory, $actor, $marker): array {
                $procesosLocales = [];
                $goPath = $tempDirectory . DIRECTORY_SEPARATOR . "{$fase}-go";
                try {
                    foreach ($detalleIds as $index => $detalleId) {
                        $workerEnv = getenv();
                        $workerEnv['DB_CONNECTION'] = 'mysql';
                        $workerEnv['DB_DATABASE'] = 'sis_inventario';
                        $workerEnv['DB_HOST'] = '127.0.0.1';
                        $workerEnv['DB_PORT'] = '3306';
                        $workerEnv['DB_URL'] = '';
                        $workerEnv['INVENTRA_PROJECT_ROOT'] = base_path();
                        $workerEnv['INVENTRA_WORKER_USER_ID'] = (string) $actor->idUsuario;
                        $workerEnv['INVENTRA_WORKER_DETAIL_ID'] = (string) $detalleId;
                        $workerEnv['INVENTRA_WORKER_MARKER'] = $marker;
                        $workerEnv['INVENTRA_WORKER_READY'] = $tempDirectory . DIRECTORY_SEPARATOR . "{$fase}-ready-{$index}";
                        $workerEnv['INVENTRA_WORKER_GO'] = $goPath;
                        $workerEnv['INVENTRA_WORKER_RESULT'] = $tempDirectory . DIRECTORY_SEPARATOR . "{$fase}-result-{$index}.json";

                        $pipes = [];
                        $process = proc_open([PHP_BINARY, '-r', $workerCode], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $workerEnv);
                        $this->assertIsResource($process, 'No se pudo iniciar un proceso PHP de devolución.');
                        fclose($pipes[0]);
                        $procesosLocales[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
                    }

                    $deadline = microtime(true) + 30;
                    while (microtime(true) < $deadline) {
                        $listos = true;
                        foreach (array_keys($detalleIds) as $index) {
                            $listos = $listos && file_exists($tempDirectory . DIRECTORY_SEPARATOR . "{$fase}-ready-{$index}");
                        }
                        if ($listos) break;
                        usleep(10000);
                    }
                    foreach (array_keys($detalleIds) as $index) {
                        $this->assertFileExists($tempDirectory . DIRECTORY_SEPARATOR . "{$fase}-ready-{$index}", "El proceso {$index} no llegó a la barrera {$fase}.");
                    }
                    file_put_contents($goPath, 'go');

                    $results = [];
                    foreach ($procesosLocales as $index => $entry) {
                        $stdout = stream_get_contents($entry['stdout']);
                        $stderr = stream_get_contents($entry['stderr']);
                        fclose($entry['stdout']);
                        fclose($entry['stderr']);
                        $exitCode = proc_close($entry['process']);
                        $procesosLocales[$index]['process'] = null;
                        $resultPath = $tempDirectory . DIRECTORY_SEPARATOR . "{$fase}-result-{$index}.json";
                        $this->assertFileExists($resultPath, "El proceso {$index} no produjo resultado. STDERR: {$stderr}");
                        $results[] = json_decode((string) file_get_contents($resultPath), true, flags: JSON_THROW_ON_ERROR);
                        $this->assertSame(0, $exitCode, "El proceso {$index} falló. STDERR: {$stderr}; STDOUT: {$stdout}");
                    }

                    return $results;
                } finally {
                    file_put_contents($goPath, 'go');
                    foreach ($procesosLocales as $entry) {
                        $process = $entry['process'];
                        if (is_resource($process)) {
                            $status = proc_get_status($process);
                            if ($status['running']) proc_terminate($process);
                            foreach (['stdout', 'stderr'] as $pipeName) {
                                if (isset($entry[$pipeName]) && is_resource($entry[$pipeName])) fclose($entry[$pipeName]);
                            }
                            proc_close($process);
                        }
                    }
                }
            };

            $mismoDetalle = $ejecutarConcurrentes([$fixtureDetalles[0], $fixtureDetalles[0]], 'mismo-detalle');
            $estadosMismoDetalle = array_column($mismoDetalle, 'status');
            sort($estadosMismoDetalle);
            $this->assertSame([200, 409], $estadosMismoDetalle);
            $this->assertSame('VIGENTE', $connection->table('prestamos_bien')->where('idPrestamoBien', $fixturePrestamoId)->value('estado'));
            $this->assertSame(2, $connection->table('prestamos_bien_vigentes')->where('idPrestamoBien', $fixturePrestamoId)->count());

            $distintosDetalles = $ejecutarConcurrentes([$fixtureDetalles[1], $fixtureDetalles[2]], 'detalles-distintos');
            $this->assertSame([200, 200], array_column($distintosDetalles, 'status'));
            $resultadosExitosos = array_values(array_filter(
                array_merge($mismoDetalle, $distintosDetalles),
                static fn (array $resultado): bool => $resultado['status'] === 200
            ));
            $idsMovimientos = array_column($resultadosExitosos, 'movement_id');
            $this->assertCount(3, $idsMovimientos);
            $this->assertNotNull($idsMovimientos[0]);
            $this->assertSame(0, $connection->table('prestamos_bien_vigentes')->where('idPrestamoBien', $fixturePrestamoId)->count());
            $this->assertSame(3, $connection->table('devoluciones_prestamo_bien')->whereIn('idPrestamoBienDetalle', $fixtureDetalles)->count());
            $this->assertSame('DEVUELTO', $connection->table('prestamos_bien')->where('idPrestamoBien', $fixturePrestamoId)->value('estado'));
            $this->assertSame(3, $connection->table('movimientos_bien')->whereIn('idMovimientoBien', $idsMovimientos)->where('tipo', 'DEVOLUCION')->count());
        } finally {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }

            if ($fixtureCommitted) {
                $connection->transaction(function () use ($connection, $fixtureBienes, $fixtureDetalles, $fixturePrestamoId, $marker): void {
                    $bienes = $connection->table('bienes')->whereIn('idBien', $fixtureBienes)->get(['idBien', 'descripcion', 'cbi']);
                    $expectedCbi = [substr($marker, 0, 17) . '-1', substr($marker, 0, 17) . '-2', substr($marker, 0, 17) . '-3'];
                    if ($bienes->count() !== 3 || $bienes->contains(fn ($bien) =>
                        !str_starts_with((string) $bien->descripcion, $marker)
                        || !in_array($bien->cbi, $expectedCbi, true)
                    )) {
                        throw new \RuntimeException('Limpieza detenida: los bienes sintéticos ya no coinciden con sus marcadores exactos.');
                    }
                    $prestamo = $connection->table('prestamos_bien')->where('idPrestamoBien', $fixturePrestamoId)->first(['observaciones']);
                    if (!$prestamo || $prestamo->observaciones !== $marker) {
                        throw new \RuntimeException('Limpieza detenida: el préstamo sintético no coincide con su marcador exacto.');
                    }

                    foreach (['bien_grupo' => 'idBien', 'detalle_inventarios' => 'idBien', 'custodias_bien' => 'idBien', 'incidencias_bien' => 'idBien'] as $table => $column) {
                        if ($connection->table($table)->whereIn($column, $fixtureBienes)->exists()) {
                            throw new \RuntimeException("Limpieza detenida: se encontró una dependencia inesperada en {$table}.");
                        }
                    }

                    $movimientos = $connection->table('movimiento_bien_detalles as detalle')
                        ->join('movimientos_bien as movimiento', 'movimiento.idMovimientoBien', '=', 'detalle.idMovimientoBien')
                        ->whereIn('detalle.idBien', $fixtureBienes)
                        ->select('movimiento.idMovimientoBien', 'movimiento.tipo', 'movimiento.observaciones')
                        ->get();
                    if ($movimientos->contains(fn ($movimiento) =>
                        $movimiento->tipo !== 'DEVOLUCION' || $movimiento->observaciones !== $marker
                    )) {
                        throw new \RuntimeException('Limpieza detenida: se encontró un movimiento no atribuible a esta ejecución.');
                    }
                    $movementIds = $movimientos->pluck('idMovimientoBien')->unique()->all();
                    if ($movementIds !== []) {
                        $movementDetailIds = $connection->table('movimiento_bien_detalles')->whereIn('idMovimientoBien', $movementIds)->pluck('idMovimientoBienDetalle');
                        if ($connection->table('movimiento_bien_detalle_grupos')->whereIn('idMovimientoBienDetalle', $movementDetailIds)->exists()) {
                            throw new \RuntimeException('Limpieza detenida: los movimientos sintéticos tienen snapshots inesperados.');
                        }
                        $connection->table('movimiento_bien_detalles')->whereIn('idMovimientoBien', $movementIds)->delete();
                        $connection->table('movimientos_bien')->whereIn('idMovimientoBien', $movementIds)->where('observaciones', $marker)->delete();
                    }

                    $connection->table('devoluciones_prestamo_bien')->whereIn('idPrestamoBienDetalle', $fixtureDetalles)->delete();
                    $connection->table('prestamos_bien_vigentes')->whereIn('idBien', $fixtureBienes)->where('idPrestamoBien', $fixturePrestamoId)->delete();
                    $connection->table('prestamo_bien_detalles')->whereIn('idPrestamoBienDetalle', $fixtureDetalles)->where('idPrestamoBien', $fixturePrestamoId)->delete();
                    $connection->table('prestamos_bien')->where('idPrestamoBien', $fixturePrestamoId)->where('observaciones', $marker)->delete();
                    $connection->table('bienes')->whereIn('idBien', $fixtureBienes)->delete();
                });
            }

            if (is_dir($tempDirectory)) {
                foreach (glob($tempDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                    if (is_file($file)) unlink($file);
                }
                rmdir($tempDirectory);
            }
        }

        $this->assertSame($countsBefore, $this->conteos($connection), 'Los conteos deben volver al estado exacto previo a la prueba.');
    }

    private function conteos($connection): array
    {
        $counts = [];
        foreach (self::TABLAS_CONTADAS as $table) {
            $counts[$table] = (int) $connection->table($table)->count();
        }

        return $counts;
    }
}
