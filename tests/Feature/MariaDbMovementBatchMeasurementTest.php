<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Dependencia;
use App\Models\Grupo;
use App\Models\EstadoOperativoBien;
use App\Models\Sala;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use App\Services\BloqueoIntegridadBienes;
use App\Services\OperacionesBienService;
use App\Http\Controllers\OperacionesBienController;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Opt-in measurement. All synthetic writes are enclosed in one outer transaction and rolled back. */
class MariaDbMovementBatchMeasurementTest extends TestCase
{
    public function test_real_mariadb_batch_movement_query_measurement_is_rolled_back(): void
    {
        $connectionName = (string) config('database.default');
        $connectionConfig = config("database.connections.{$connectionName}", []);
        $backupPath = (string) getenv('INVENTRA_MOVEMENT_BENCHMARK_BACKUP_PATH');
        $backupHash = (string) getenv('INVENTRA_MOVEMENT_BENCHMARK_BACKUP_SHA256');

        if (getenv('INVENTRA_RUN_MOVEMENT_BATCH_BENCHMARK') !== '1'
            || ($connectionConfig['driver'] ?? null) !== 'mysql'
            || ($connectionConfig['database'] ?? null) !== 'sis_inventario'
            || ($connectionConfig['host'] ?? null) !== '127.0.0.1'
            || (string) ($connectionConfig['port'] ?? '') !== '3306'
            || !empty($connectionConfig['url'])
            || !is_file($backupPath)
            || !preg_match('/^[a-f0-9]{64}$/', $backupHash)) {
            $this->markTestSkipped('Prueba opt-in: requiere sis_inventario en MariaDB local y respaldo con SHA-256 aprobados.');
        }

        $this->assertSame($backupHash, hash_file('sha256', $backupPath));
        $this->assertSame($backupHash, hash_file('sha256', $backupPath));

        $connection = DB::connection($connectionName);
        $identity = $connection->selectOne('SELECT DATABASE() AS database_name, VERSION() AS version, @@port AS port, CONNECTION_ID() AS connection_id');
        $this->assertSame('sis_inventario', $identity->database_name);
        $this->assertStringStartsWith('10.4.32-MariaDB', (string) $identity->version);
        $this->assertSame(3306, (int) $identity->port);
        $connectionId = (int) $identity->connection_id;

        $engines = $connection->table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', 'sis_inventario')
            ->whereIn('TABLE_NAME', ['bienes', 'salas', 'grupos', 'bien_grupo', 'movimientos_bien', 'movimiento_bien_detalles', 'movimiento_bien_detalle_grupos'])
            ->pluck('ENGINE', 'TABLE_NAME');
        $this->assertCount(7, $engines);
        foreach ($engines as $engine) $this->assertSame('InnoDB', $engine);

        $before = $this->conteosRelevantes($connection);
        $expected = [
            'bienes' => 209, 'salas' => 2, 'grupos' => 30, 'bien_grupo' => 150,
            'inventarios' => 0, 'movimientos_bien' => 0, 'movimiento_bien_detalles' => 0,
            'movimiento_bien_detalle_grupos' => 0, 'custodias_bien' => 0,
            'prestamos_bien_vigentes' => 0, 'incidencias_bien' => 0,
            'historial_adscripciones_sala' => 2, 'usuarios' => 2,
        ];
        foreach ($expected as $tabla => $conteo) $this->assertSame($conteo, $before[$tabla], "Conteo inicial inesperado en {$tabla}.");

        $actor = Usuario::with(['rol', 'personal'])->where('st_registro', true)
            ->whereHas('rol', fn ($query) => $query->where('st_registro', true)->whereRaw('UPPER(nombreRol) = ?', ['ADMINISTRADOR']))
            ->whereHas('personal', fn ($query) => $query->where('st_registro', true))
            ->first();
        $this->assertNotNull($actor, 'Se requiere una cuenta Administrador habilitada para autorizar el fixture sintético.');
        $this->assertTrue($actor->cuentaHabilitada());

        $typeId = (int) DB::table('tipos')->value('idTipo');
        $conditionId = (int) DB::table('estados')->value('idEstado');
        $availableStatusId = (int) EstadoOperativoBien::query()->where('codigo', 'DISPONIBLE')->where('st_registro', true)->value('idEstadoOperativo');
        $this->assertGreaterThan(0, $typeId);
        $this->assertGreaterThan(0, $conditionId);
        $this->assertGreaterThan(0, $availableStatusId);

        $runId = 'F3C1-' . strtoupper(Str::random(8));
        $connection->beginTransaction();
        $enabledMeasurement = false;
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$enabledMeasurement, &$queries): void {
            if (!$enabledMeasurement) return;
            $kind = strtolower((string) strtok(ltrim($query->sql), " \t\n\r"));
            if (!in_array($kind, ['select', 'insert', 'update', 'delete'], true)) $kind = 'other';
            $queries[] = ['sql' => strtolower(preg_replace('/\s+/', ' ', $query->sql)), 'kind' => $kind, 'time_ms' => (float) $query->time];
        });

        try {
            $dependency = Dependencia::create(['nombre' => $runId . ' dependencia', 'st_registro' => true]);
            $sourceRoom = Sala::create(['idDependencia' => $dependency->idDependencia, 'nombre' => $runId . ' origen', 'st_registro' => true]);
            $destinationRoom = Sala::create(['idDependencia' => $dependency->idDependencia, 'nombre' => $runId . ' destino', 'st_registro' => true]);
            $destinationGroups = collect([
                Grupo::create(['idSala' => $destinationRoom->idSala, 'nombre' => $runId . ' grupo destino A', 'st_registro' => true]),
                Grupo::create(['idSala' => $destinationRoom->idSala, 'nombre' => $runId . ' grupo destino B', 'st_registro' => true]),
            ]);
            session()->put('idUsuario', (int) $actor->idUsuario);

            $controller = app(OperacionesBienController::class);
            $alcance = app(AlcanceOrganizacional::class);
            $service = app(OperacionesBienService::class);
            $locks = app(BloqueoIntegridadBienes::class);
            $endpointLectura = function (string $nombre, callable $invocar) use (
                $controller, $alcance, $connectionName, $connectionId, &$queries, &$enabledMeasurement
            ): array {
                $ejecutar = function () use ($nombre, $invocar, $connectionName, $connectionId, &$queries, &$enabledMeasurement): array {
                    $queries = [];
                    $enabledMeasurement = false;
                    $this->verificarConexionSegura($connectionName, $connectionId);
                    $inicio = hrtime(true);
                    $enabledMeasurement = true;
                    $respuesta = $invocar();
                    $wall = (hrtime(true) - $inicio) / 1_000_000;
                    $enabledMeasurement = false;
                    $datos = $respuesta->getData(true);
                    $porTipo = ['select' => 0, 'insert' => 0, 'update' => 0, 'delete' => 0, 'other' => 0];
                    $sqlMs = 0.0;
                    foreach ($queries as $consulta) {
                        $porTipo[$consulta['kind']]++;
                        $sqlMs += $consulta['time_ms'];
                    }
                    $filas = match ($nombre) {
                        'opciones' => count($datos['bienes'] ?? []),
                        'historial', 'prestamos' => count($datos['listar'] ?? []),
                        default => array_sum(array_map('count', array_intersect_key($datos, array_flip(['porVencer', 'vencidos', 'investigacion', 'revision'])))),
                    };
                    return [
                        'queries' => count($queries), 'by_type' => $porTipo,
                        'sql_ms' => round($sqlMs, 3), 'wall_ms' => round($wall, 3),
                        'rows_returned' => $filas,
                    ];
                };

                $ejecutar(); // calentamiento excluido
                $muestras = [];
                for ($i = 1; $i <= 3; $i++) $muestras[] = ['repetition' => $i, ...$ejecutar()];
                return ['endpoint' => $nombre, 'warmups' => 1, 'samples' => $muestras];
            };
            $lecturas = [
                $endpointLectura('opciones', fn () => $controller->opciones($alcance)),
                $endpointLectura('historial', fn () => $controller->listar(Request::create('/movimientos-bienes/listar', 'GET'), $alcance)),
                $endpointLectura('prestamos', fn () => $controller->prestamos(Request::create('/movimientos-bienes/prestamos', 'GET'), $alcance)),
                $endpointLectura('alertas', fn () => $controller->alertas(Request::create('/movimientos-bienes/alertas', 'GET'), $alcance)),
            ];
            fwrite(STDOUT, "MOVEMENT_READ_ENDPOINT_BENCHMARK=" . json_encode($lecturas, JSON_UNESCAPED_SLASHES) . PHP_EOL);
            $warmups = [];
            foreach ([1, 10, 50] as $size) {
                $warmupMetrics = [];
                $this->ejecutarLote($size, $runId, $sourceRoom, $destinationRoom, $destinationGroups, $typeId, $conditionId, $availableStatusId, $controller, $alcance, $service, $locks, $queries, $enabledMeasurement, false, $warmupMetrics, $connectionName, $connectionId);
                $warmups[] = ['size' => $size, 'repetitions' => 1, 'excluded_from_samples' => true];
            }

            $samples = [];
            foreach ([1, 10, 50] as $size) {
                for ($repeticion = 1; $repeticion <= 3; $repeticion++) {
                    $metricas = [];
                    $this->ejecutarLote($size, $runId, $sourceRoom, $destinationRoom, $destinationGroups, $typeId, $conditionId, $availableStatusId, $controller, $alcance, $service, $locks, $queries, $enabledMeasurement, true, $metricas, $connectionName, $connectionId);
                    $samples[] = ['size' => $size, 'repetition' => $repeticion, ...$metricas[0]];
                }
            }

            $result = ['run_id' => $runId, 'warmups' => $warmups, 'samples' => $samples];
            fwrite(STDOUT, "MOVEMENT_BATCH_BENCHMARK=" . json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL);
        } finally {
            $enabledMeasurement = false;
            while ($connection->transactionLevel() > 0) $connection->rollBack();
            DB::purge($connectionName);
        }

        $after = $this->conteosRelevantes(DB::connection($connectionName));
        $this->assertSame($before, $after, 'La transacción externa debe revertir todos los registros sintéticos.');
    }

    private function ejecutarLote(
        int $size,
        string $runId,
        Sala $sourceRoom,
        Sala $destinationRoom,
        $destinationGroups,
        int $typeId,
        int $conditionId,
        int $availableStatusId,
        OperacionesBienController $controller,
        AlcanceOrganizacional $alcance,
        OperacionesBienService $service,
        BloqueoIntegridadBienes $locks,
        array &$queries,
        bool &$enabledMeasurement,
        bool $medir,
        array &$salida,
        string $connectionName,
        int $connectionId
    ): void {
        $this->verificarConexionSegura($connectionName, $connectionId);
        $ids = [];
        for ($i = 0; $i < $size; $i++) {
            $bien = Bien::create([
                'idSala' => $sourceRoom->idSala,
                'idTipo' => $typeId,
                'idEstado' => $conditionId,
                'idEstadoOperativo' => $availableStatusId,
                'cbi' => substr($runId . '-' . strtoupper(Str::random(20)), 0, 20),
                'descripcion' => $runId . ' bien sintético ' . $i,
                'st_registro' => true,
            ]);
            $ids[] = (int) $bien->idBien;
        }

        $queries = [];
        $enabledMeasurement = false;
        $this->verificarConexionSegura($connectionName, $connectionId);
        $started = hrtime(true);
        $enabledMeasurement = $medir;
        $response = $controller->movimiento(Request::create('/movimientos-bienes/registrar', 'POST', [
            'tipo' => 'TRASLADO',
            'bienes' => $ids,
            'idSalaDestino' => (int) $destinationRoom->idSala,
            'idGruposDestino' => $destinationGroups->pluck('idGrupo')->map(fn ($id) => (int) $id)->all(),
        ]), $alcance, $service, $locks);
        $wallTime = (hrtime(true) - $started) / 1_000_000;
        $enabledMeasurement = false;

        $this->assertSame(200, $response->getStatusCode());
        $eventId = (int) $response->getData(true)['idMovimientoBien'];
        $detailCount = DB::table('movimiento_bien_detalles')->where('idMovimientoBien', $eventId)->count();
        $snapshotCount = DB::table('movimiento_bien_detalle_grupos')
            ->whereIn('idMovimientoBienDetalle', DB::table('movimiento_bien_detalles')->where('idMovimientoBien', $eventId)->select('idMovimientoBienDetalle'))
            ->count();
        $this->assertSame($size, $detailCount);
        $this->assertSame($size * 2, $snapshotCount);
        $this->assertSame($size, DB::table('bienes')->whereIn('idBien', $ids)->where('idSala', $destinationRoom->idSala)->count());
        $this->assertSame($size * 2, DB::table('bien_grupo')->whereIn('idBien', $ids)->whereIn('idGrupo', $destinationGroups->pluck('idGrupo'))->count());

        $byType = ['select' => 0, 'insert' => 0, 'update' => 0, 'delete' => 0, 'other' => 0];
        $timeSql = 0.0;
        foreach ($queries as $query) {
            $byType[$query['kind']]++;
            $timeSql += $query['time_ms'];
        }
        $groups = [];
        foreach ($queries as $query) $groups[$query['sql']] = ($groups[$query['sql']] ?? 0) + 1;
        arsort($groups);
        $salida[] = [
            'size' => $size,
            'queries' => array_sum($byType),
            'by_type' => $byType,
            'sql_ms' => round($timeSql, 3),
            'wall_ms' => round($wallTime, 3),
            'details' => $detailCount,
            'group_snapshots' => $snapshotCount,
            'top_repeated_sql_templates' => array_slice($groups, 0, 6, true),
        ];
    }

    private function verificarConexionSegura(string $connectionName, int $connectionId): void
    {
        $identity = DB::connection($connectionName)->selectOne('SELECT DATABASE() AS database_name, @@port AS port, CONNECTION_ID() AS connection_id');
        $this->assertSame('sis_inventario', $identity->database_name);
        $this->assertSame(3306, (int) $identity->port);
        $this->assertSame($connectionId, (int) $identity->connection_id);
    }

    private function conteosRelevantes($connection): array
    {
        $tables = [
            'bienes', 'salas', 'grupos', 'bien_grupo', 'inventarios', 'movimientos_bien',
            'movimiento_bien_detalles', 'movimiento_bien_detalle_grupos', 'custodias_bien',
            'prestamos_bien_vigentes', 'incidencias_bien', 'historial_adscripciones_sala', 'usuarios',
            'dependencias',
        ];
        $counts = [];
        foreach ($tables as $table) $counts[$table] = (int) $connection->table($table)->count();

        return $counts;
    }
}
