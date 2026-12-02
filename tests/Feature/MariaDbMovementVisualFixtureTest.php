<?php

namespace Tests\Feature;

use App\Http\Controllers\OperacionesBienController;
use App\Models\Bien;
use App\Models\Dependencia;
use App\Models\EstadoOperativoBien;
use App\Models\Grupo;
use App\Models\Sala;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use App\Services\BloqueoIntegridadBienes;
use App\Services\OperacionesBienService;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Opt-in: leaves a small, explicitly synthetic dataset for the user's visual review. */
class MariaDbMovementVisualFixtureTest extends TestCase
{
    public function test_mide_endpoints_sobre_los_fixtures_visuales_sin_escrituras(): void
    {
        $connectionName = (string) config('database.default');
        $configuration = config("database.connections.{$connectionName}", []);
        $prefix = (string) getenv('INVENTRA_MOVEMENT_VISUAL_PREFIX');
        if (getenv('INVENTRA_MEASURE_MOVEMENT_VISUAL_ENDPOINTS') !== '1'
            || ($configuration['driver'] ?? null) !== 'mysql'
            || ($configuration['database'] ?? null) !== 'sis_inventario'
            || ($configuration['host'] ?? null) !== '127.0.0.1'
            || (string) ($configuration['port'] ?? '') !== '3306'
            || !empty($configuration['url'])
            || !preg_match('/^F3C1V-[A-Z0-9]{8}$/', $prefix)) {
            $this->markTestSkipped('Opt-in: requiere el prefijo visual explícito y sis_inventario local.');
        }

        $connection = DB::connection($connectionName);
        $identity = $connection->selectOne('SELECT DATABASE() AS db, VERSION() AS version, @@port AS port');
        $this->assertSame('sis_inventario', $identity->db);
        $this->assertStringStartsWith('10.4.32-MariaDB', (string) $identity->version);
        $this->assertSame(3306, (int) $identity->port);
        $goods = Bien::query()->where('descripcion', 'like', $prefix . '%')->orderBy('idBien')->get();
        $this->assertCount(3, $goods);
        $beforeCounts = $this->conteos($connection);
        $loan = $connection->table('prestamos_bien')->where('observaciones', $prefix . ' préstamo visual')->first();
        $this->assertNotNull($loan);
        $actor = Usuario::with(['rol', 'personal'])->where('st_registro', true)
            ->whereHas('rol', fn ($query) => $query->where('st_registro', true)->whereRaw('UPPER(nombreRol) = ?', ['ADMINISTRADOR']))
            ->get()->first(fn (Usuario $usuario) => $usuario->cuentaHabilitada());
        $this->assertNotNull($actor);
        session()->put('idUsuario', (int) $actor->idUsuario);

        $controller = app(OperacionesBienController::class);
        $alcance = app(AlcanceOrganizacional::class);
        $endpoints = [
            'opciones' => fn () => $controller->opciones($alcance),
            'historial' => fn () => $controller->listar(Request::create('/movimientos-bienes/listar', 'GET'), $alcance),
            'prestamos' => fn () => $controller->prestamos(Request::create('/movimientos-bienes/prestamos', 'GET'), $alcance),
            'alertas' => fn () => $controller->alertas(Request::create('/movimientos-bienes/alertas', 'GET'), $alcance),
        ];
        $mediciones = [];
        $activo = false;
        $queries = [];
        DB::listen(function ($query) use (&$activo, &$queries): void {
            if (!$activo) return;
            $kind = strtolower((string) strtok(ltrim($query->sql), " \t\n\r"));
            if (!isset(['select' => true, 'insert' => true, 'update' => true, 'delete' => true][$kind])) $kind = 'other';
            $queries[] = ['kind' => $kind, 'time_ms' => (float) $query->time];
        });
        foreach ($endpoints as $nombre => $invocar) {
            $sample = function () use ($connection, $connectionName, $invocar, $nombre, &$activo, &$queries): array {
                $queries = [];
                $identity = $connection->selectOne('SELECT DATABASE() AS db, @@port AS port');
                $this->assertSame('sis_inventario', $identity->db);
                $this->assertSame(3306, (int) $identity->port);
                $started = hrtime(true);
                $activo = true;
                $response = $invocar();
                $wall = (hrtime(true) - $started) / 1_000_000;
                $activo = false;
                $data = $response->getData(true);
                $rows = match ($nombre) {
                    'opciones' => count($data['bienes'] ?? []),
                    'historial', 'prestamos' => count($data['listar'] ?? []),
                    default => count($data['porVencer'] ?? []) + count($data['vencidos'] ?? []) + count($data['investigacion'] ?? []) + count($data['revision'] ?? []),
                };
                $types = ['select' => 0, 'insert' => 0, 'update' => 0, 'delete' => 0, 'other' => 0];
                $sql = 0.0;
                foreach ($queries as $query) { $types[$query['kind']]++; $sql += $query['time_ms']; }
                return ['queries' => count($queries), 'by_type' => $types, 'sql_ms' => round($sql, 3), 'wall_ms' => round($wall, 3), 'rows_returned' => $rows];
            };
            $sample();
            $samples = [];
            for ($i = 1; $i <= 3; $i++) $samples[] = ['repetition' => $i, ...$sample()];
            $mediciones[] = ['endpoint' => $nombre, 'warmups' => 1, 'samples' => $samples];
        }

        $history = $controller->listar(Request::create('/movimientos-bienes/listar', 'GET'), $alcance)->getData(true)['listar'];
        $historyFixtureIds = [];
        foreach ($history as $movement) {
            foreach ($movement['detalles'] as $detail) {
                if (str_starts_with((string) ($detail['bien']['descripcion'] ?? ''), $prefix)) {
                    $historyFixtureIds[] = (int) $movement['idMovimientoBien'];
                    break;
                }
            }
        }
        $this->assertCount(2, array_unique($historyFixtureIds));
        $options = $controller->opciones($alcance)->getData(true);
        $this->assertCount(3, array_filter($options['bienes'], fn ($row) => str_contains((string) $row['descripcion'], $prefix)));
        $this->assertSame(1, count(array_filter($controller->prestamos(Request::create('/movimientos-bienes/prestamos', 'GET'), $alcance)->getData(true)['listar'], fn ($row) => (int) $row['idPrestamoBien'] === (int) $loan->idPrestamoBien)));
        $this->assertSame(1, count(array_filter($controller->alertas(Request::create('/movimientos-bienes/alertas', 'GET'), $alcance)->getData(true)['porVencer'], fn ($row) => (int) $row['idPrestamoBien'] === (int) $loan->idPrestamoBien)));
        $this->assertSame($beforeCounts, $this->conteos($connection), 'Las consultas de medición deben permanecer de solo lectura.');
        fwrite(STDOUT, 'MOVEMENT_VISUAL_READ_BENCHMARK=' . json_encode(['prefix' => $prefix, 'fixture_movement_ids' => array_values(array_unique($historyFixtureIds)), 'loan_id' => (int) $loan->idPrestamoBien, 'counts_unchanged' => true, 'samples' => $mediciones], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);
    }

    public function test_crea_fixtures_sinteticos_persistentes_para_revision_visual(): void
    {
        $connectionName = (string) config('database.default');
        $configuration = config("database.connections.{$connectionName}", []);
        $backupPath = (string) getenv('INVENTRA_MOVEMENT_VISUAL_BACKUP_PATH');
        $backupHash = strtolower((string) getenv('INVENTRA_MOVEMENT_VISUAL_BACKUP_SHA256'));
        if (getenv('INVENTRA_CREATE_MOVEMENT_VISUAL_FIXTURE') !== '1'
            || ($configuration['driver'] ?? null) !== 'mysql'
            || ($configuration['database'] ?? null) !== 'sis_inventario'
            || ($configuration['host'] ?? null) !== '127.0.0.1'
            || (string) ($configuration['port'] ?? '') !== '3306'
            || !empty($configuration['url'])
            || !is_file($backupPath)
            || !preg_match('/^[a-f0-9]{64}$/', $backupHash)) {
            $this->markTestSkipped('Opt-in: requiere MariaDB local sis_inventario y el respaldo externo verificado.');
        }

        $this->assertSame($backupHash, strtolower(hash_file('sha256', $backupPath)));
        $this->assertSame($backupHash, strtolower(hash_file('sha256', $backupPath)));
        /** @var ConnectionInterface $connection */
        $connection = DB::connection($connectionName);
        $identity = $connection->selectOne('SELECT DATABASE() AS db, VERSION() AS version, @@port AS port');
        $this->assertSame('sis_inventario', $identity->db);
        $this->assertStringStartsWith('10.4.32-MariaDB', (string) $identity->version);
        $this->assertSame(3306, (int) $identity->port);

        $before = $this->conteos($connection);
        $this->assertSame([
            'bienes' => 209, 'salas' => 2, 'grupos' => 30, 'bien_grupo' => 150,
            'inventarios' => 0, 'movimientos_bien' => 0, 'movimiento_bien_detalles' => 0,
            'movimiento_bien_detalle_grupos' => 0, 'custodias_bien' => 0,
            'prestamos_bien' => 0, 'prestamo_bien_detalles' => 0,
            'prestamos_bien_vigentes' => 0, 'incidencias_bien' => 0,
            'historial_adscripciones_sala' => 2, 'usuarios' => 2, 'dependencias' => 0,
        ], $before, 'Los conteos de sis_inventario cambiaron; no se crearán fixtures.');

        $actor = Usuario::with(['rol', 'personal'])->where('st_registro', true)
            ->whereHas('rol', fn ($query) => $query->where('st_registro', true)->whereRaw('UPPER(nombreRol) = ?', ['ADMINISTRADOR']))
            ->get()->first(fn (Usuario $usuario) => $usuario->cuentaHabilitada());
        $this->assertNotNull($actor, 'Se requiere una cuenta Administrador funcional como actor.');

        $typeId = (int) $connection->table('tipos')->where('st_registro', true)->orderBy('idTipo')->value('idTipo');
        $conditionId = (int) $connection->table('estados')->where('st_registro', true)->orderBy('idEstado')->value('idEstado');
        $availableStatus = EstadoOperativoBien::query()->where('codigo', 'DISPONIBLE')->where('st_registro', true)->firstOrFail();
        $this->assertGreaterThan(0, $typeId);
        $this->assertGreaterThan(0, $conditionId);

        $runId = 'F3C1V-' . strtoupper(Str::random(8));
        $manifest = ['prefix' => $runId];
        $connection->beginTransaction();
        try {
            $dependency = Dependencia::create(['nombre' => $runId . ' unidad demo', 'st_registro' => true]);
            $origin = Sala::create(['idDependencia' => $dependency->idDependencia, 'nombre' => $runId . ' origen', 'st_registro' => true]);
            $destination = Sala::create(['idDependencia' => $dependency->idDependencia, 'nombre' => $runId . ' destino', 'st_registro' => true]);
            $sourceGroup = Grupo::create(['idSala' => $origin->idSala, 'nombre' => $runId . ' grupo origen', 'st_registro' => true]);
            $destinationGroups = collect([
                Grupo::create(['idSala' => $destination->idSala, 'nombre' => $runId . ' grupo destino A', 'st_registro' => true]),
                Grupo::create(['idSala' => $destination->idSala, 'nombre' => $runId . ' grupo destino B', 'st_registro' => true]),
            ]);
            $goods = collect();
            foreach (['A', 'B', 'C'] as $suffix) {
                $goods->push(Bien::create([
                    'idSala' => $origin->idSala,
                    'idTipo' => $typeId,
                    'idEstado' => $conditionId,
                    'idEstadoOperativo' => $availableStatus->idEstadoOperativo,
                    'cbi' => $runId . '-' . $suffix,
                    'descripcion' => $runId . ' bien sintético ' . $suffix,
                    'st_registro' => true,
                ]));
            }
            $goods[0]->grupos()->sync([$sourceGroup->idGrupo]);
            $goods[1]->grupos()->sync([$sourceGroup->idGrupo]);
            session()->put('idUsuario', (int) $actor->idUsuario);

            $controller = app(OperacionesBienController::class);
            $alcance = app(AlcanceOrganizacional::class);
            $service = app(OperacionesBienService::class);
            $locks = app(BloqueoIntegridadBienes::class);
            $transferResponse = $controller->movimiento(Request::create('/movimientos-bienes/registrar', 'POST', [
                'tipo' => 'TRASLADO',
                'bienes' => [$goods[0]->idBien, $goods[1]->idBien],
                'idSalaDestino' => $destination->idSala,
                'idGruposDestino' => $destinationGroups->pluck('idGrupo')->all(),
                'observaciones' => $runId . ' traslado visual',
            ]), $alcance, $service, $locks);
            $this->assertSame(200, $transferResponse->getStatusCode());
            $transferId = (int) $transferResponse->getData(true)['idMovimientoBien'];

            $loanResponse = $controller->prestar(Request::create('/movimientos-bienes/prestar', 'POST', [
                'tipoDestinatario' => 'EXTERNO',
                'nombreDestinatarioExterno' => $runId . ' destinatario de prueba',
                'entidadExterna' => 'Inventra - demostración local',
                'fechaPrevistaRetorno' => now()->addDays(3)->toDateString(),
                'bienes' => [(int) $goods[2]->idBien],
                'observaciones' => $runId . ' préstamo visual',
            ]), $alcance, $service);
            $this->assertSame(200, $loanResponse->getStatusCode());
            $loanId = (int) $loanResponse->getData(true)['idPrestamoBien'];

            $visualHistory = $controller->listar(Request::create('/movimientos-bienes/listar', 'GET'), $alcance)->getData(true);
            $visualLoans = $controller->prestamos(Request::create('/movimientos-bienes/prestamos', 'GET'), $alcance)->getData(true);
            $visualAlerts = $controller->alertas(Request::create('/movimientos-bienes/alertas', 'GET'), $alcance)->getData(true);
            $this->assertContains($transferId, array_map('intval', array_column($visualHistory['listar'], 'idMovimientoBien')));
            $this->assertContains($loanId, array_map('intval', array_column($visualLoans['listar'], 'idPrestamoBien')));
            $this->assertContains($loanId, array_map('intval', array_column($visualAlerts['porVencer'], 'idPrestamoBien')));
            $this->assertSame(4, $connection->table('bien_grupo')->whereIn('idBien', [$goods[0]->idBien, $goods[1]->idBien])->count());
            $this->assertSame(2, $connection->table('movimiento_bien_detalles')->where('idMovimientoBien', $transferId)->count());
            $this->assertSame(6, $connection->table('movimiento_bien_detalle_grupos')
                ->whereIn('idMovimientoBienDetalle', $connection->table('movimiento_bien_detalles')->where('idMovimientoBien', $transferId)->select('idMovimientoBienDetalle'))->count());

            $manifest += [
                'dependencia_id' => (int) $dependency->idDependencia,
                'sala_origen_id' => (int) $origin->idSala,
                'sala_destino_id' => (int) $destination->idSala,
                'grupo_origen_id' => (int) $sourceGroup->idGrupo,
                'grupos_destino_ids' => $destinationGroups->pluck('idGrupo')->map(fn ($id) => (int) $id)->all(),
                'bienes_ids' => $goods->pluck('idBien')->map(fn ($id) => (int) $id)->all(),
                'movimiento_traslado_id' => $transferId,
                'prestamo_id' => $loanId,
                'fecha_retorno_prevista' => now()->addDays(3)->toDateString(),
            ];
            $expectedAfter = $before;
            foreach ([
                'bienes' => 3, 'salas' => 2, 'grupos' => 3, 'bien_grupo' => 4,
                'movimientos_bien' => 2, 'movimiento_bien_detalles' => 3,
                'movimiento_bien_detalle_grupos' => 6, 'prestamos_bien' => 1,
                'prestamo_bien_detalles' => 1, 'prestamos_bien_vigentes' => 1,
                'dependencias' => 1,
            ] as $table => $delta) $expectedAfter[$table] += $delta;
            $this->assertSame($expectedAfter, $this->conteos($connection), 'El juego visual debe contener únicamente los incrementos sintéticos previstos.');

            $connection->commit();
            $manifest['counts_before'] = $before;
            $manifest['counts_after'] = $this->conteos($connection);
            fwrite(STDOUT, 'MOVEMENT_VISUAL_FIXTURE=' . json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);
        } finally {
            if ($connection->transactionLevel() > 0) $connection->rollBack();
        }
    }

    private function conteos(ConnectionInterface $connection): array
    {
        $tables = [
            'bienes', 'salas', 'grupos', 'bien_grupo', 'inventarios', 'movimientos_bien',
            'movimiento_bien_detalles', 'movimiento_bien_detalle_grupos', 'custodias_bien',
            'prestamos_bien', 'prestamo_bien_detalles', 'prestamos_bien_vigentes', 'incidencias_bien',
            'historial_adscripciones_sala', 'usuarios', 'dependencias',
        ];
        $counts = [];
        foreach ($tables as $table) $counts[$table] = (int) $connection->table($table)->count();
        return $counts;
    }
}
