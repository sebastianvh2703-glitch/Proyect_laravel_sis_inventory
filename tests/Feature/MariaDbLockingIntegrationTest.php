<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use App\Services\BloqueoIntegridadBienes;
use Tests\TestCase;

/**
 * Opt-in integration test for InnoDB row locks. It only permits sis_inventario
 * on the local MariaDB instance and is skipped by normal test runs.
 */
class MariaDbLockingIntegrationTest extends TestCase
{
    public function test_a_second_mariadb_connection_cannot_write_a_locked_room(): void
    {
        $connectionName = (string) config('database.default');
        $connectionConfig = config("database.connections.{$connectionName}", []);

        if (getenv('INVENTRA_RUN_MARIADB_LOCK_TEST') !== '1'
            || ($connectionConfig['driver'] ?? null) !== 'mysql'
            || ($connectionConfig['database'] ?? null) !== 'sis_inventario'
            || ($connectionConfig['host'] ?? null) !== '127.0.0.1'
            || (string) ($connectionConfig['port'] ?? '') !== '3306'
            || !empty($connectionConfig['url'])) {
            $this->markTestSkipped(
                'Prueba opt-in: requiere MariaDB local en 127.0.0.1:3306 y la base sis_inventario.'
            );
        }

        $principal = DB::connection($connectionName);
        $identity = $principal->selectOne('SELECT DATABASE() AS database_name, VERSION() AS version');
        $this->assertSame('sis_inventario', $identity->database_name);
        $this->assertStringStartsWith('10.4.32-MariaDB', (string) $identity->version);

        $motor = $principal->selectOne(
            'SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['salas']
        );
        $this->assertSame('InnoDB', $motor?->engine, 'La tabla salas debe utilizar InnoDB.');

        $idSala = $principal->table('salas')->orderBy('idSala')->value('idSala');
        if ($idSala === null) {
            $this->markTestSkipped('La base aislada debe contener al menos una sala sintética para bloquear.');
        }

        $probeName = 'mariadb_lock_probe';
        Config::set("database.connections.{$probeName}", $connectionConfig);
        DB::purge($probeName);
        $probe = DB::connection($probeName);
        $principalBegun = false;
        $probeBegun = false;

        try {
            $principal->beginTransaction();
            $principalBegun = true;
            $principal->select('SELECT idSala FROM salas WHERE idSala = ? FOR UPDATE', [$idSala]);

            $probe->statement('SET SESSION innodb_lock_wait_timeout = 1');
            $probe->beginTransaction();
            $probeBegun = true;
            $probeIdentity = $probe->selectOne('SELECT DATABASE() AS database_name, VERSION() AS version');
            $this->assertSame('sis_inventario', $probeIdentity->database_name);
            $this->assertStringStartsWith('10.4.32-MariaDB', (string) $probeIdentity->version);
            DB::setDefaultConnection($probeName);

            try {
                // Exercise the same lock helper used by the application, but
                // through an independent PDO while the first transaction holds
                // the sala row. This is an opt-in, real two-connection check.
                (new BloqueoIntegridadBienes())->bloquearSalas([(int) $idSala]);
                $this->fail('El helper adquirió el lock mientras otra transacción lo retenía.');
            } catch (QueryException $exception) {
                $driverCode = (int) ($exception->errorInfo[1] ?? 0);
                $this->assertSame(1205, $driverCode, 'Se esperaba timeout por espera de lock InnoDB.');
            }
        } finally {
            DB::setDefaultConnection($connectionName);
            if ($probeBegun && $probe->transactionLevel() > 0) {
                $probe->rollBack();
            }
            if ($principalBegun && $principal->transactionLevel() > 0) {
                $principal->rollBack();
            }
            DB::disconnect($probeName);
            Config::set("database.connections.{$probeName}", null);
        }
    }
}
