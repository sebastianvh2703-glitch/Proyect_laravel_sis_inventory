<?php

namespace Tests\Unit;

use App\Models\Estado;
use Database\Seeders\CatalogosSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CatalogosSeederEstadosTest extends TestCase
{
    private const CONNECTION = 'catalogos_seeder_test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => self::CONNECTION,
            'database.connections.' . self::CONNECTION => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge(self::CONNECTION);

        Schema::connection(self::CONNECTION)->create('estados', function ($table) {
            $table->id('idEstado');
            $table->string('nombre', 60)->unique();
            $table->boolean('st_registro')->default(true);
            $table->softDeletes();
            $table->unsignedBigInteger('idUsuarioCrea')->nullable();
            $table->timestamp('fechaCrea')->useCurrent();
            $table->string('pcTerminalCrea', 45);
            $table->unsignedBigInteger('idUsuarioModifica')->nullable();
            $table->timestamp('fechaModifica')->nullable();
            $table->string('pcTerminalModifica', 45)->nullable();
        });
    }

    public function test_registers_all_four_states_as_active_when_created(): void
    {
        $this->seeder()->seedStates();

        $this->assertSame(['BUENO', 'MALO', 'NUEVO', 'REGULAR'], Estado::orderBy('nombre')->pluck('nombre')->all());
        $this->assertSame(4, Estado::where('st_registro', true)->count());
    }

    public function test_preserves_existing_bueno_and_is_idempotent(): void
    {
        $buenoId = DB::table('estados')->insertGetId([
            'nombre' => 'BUENO',
            'st_registro' => false,
            'pcTerminalCrea' => 'EXISTENTE',
            'fechaCrea' => now(),
        ], 'idEstado');

        $seeder = $this->seeder();
        $seeder->seedStates();
        $seeder->seedStates();

        $this->assertSame(4, Estado::withTrashed()->count());
        $this->assertDatabaseHas('estados', [
            'idEstado' => $buenoId,
            'nombre' => 'BUENO',
            'st_registro' => false,
            'pcTerminalCrea' => 'EXISTENTE',
            'deleted_at' => null,
        ]);
    }

    private function seeder(): CatalogosSeeder
    {
        return new class extends CatalogosSeeder {
            public function seedStates(): Estado
            {
                return $this->registrarEstados();
            }
        };
    }
}
