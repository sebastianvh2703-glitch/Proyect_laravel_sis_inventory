<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Detalle_Inventario;
use App\Models\Inventario;
use App\Models\MovimientoBien;
use App\Models\PrestamoBien;
use Database\Seeders\DemoCustodiaMovimientosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoCustodiaMovimientosSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_crea_escenarios_sinteticos_idempotentes_solo_sobre_sqlite(): void
    {
        $this->assertSame('sqlite', \Illuminate\Support\Facades\DB::connection()->getDriverName());

        $seeder = app(DemoCustodiaMovimientosSeeder::class);
        $seeder->run();
        $conteos = [
            'bienes' => Bien::count(),
            'dependencias' => \App\Models\Dependencia::count(),
            'inventarios' => Inventario::count(),
            'detalles' => Detalle_Inventario::count(),
            'movimientos' => MovimientoBien::count(),
            'prestamos' => PrestamoBien::count(),
            'custodias' => \App\Models\CustodiaBien::count(),
            'devoluciones' => \App\Models\DevolucionPrestamoBien::count(),
            'incidencias' => \App\Models\IncidenciaBien::count(),
        ];

        $this->travelTo(now()->addDay());
        $seeder->run();

        $this->assertSame($conteos['bienes'], Bien::count());
        $this->assertSame($conteos['dependencias'], \App\Models\Dependencia::count());
        $this->assertSame($conteos['inventarios'], Inventario::count());
        $this->assertSame($conteos['detalles'], Detalle_Inventario::count());
        $this->assertSame($conteos['movimientos'], MovimientoBien::count());
        $this->assertSame($conteos['prestamos'], PrestamoBien::count());
        $this->assertSame($conteos['custodias'], \App\Models\CustodiaBien::count());
        $this->assertSame($conteos['devoluciones'], \App\Models\DevolucionPrestamoBien::count());
        $this->assertSame($conteos['incidencias'], \App\Models\IncidenciaBien::count());
        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseHas('bienes', ['cbi' => 'DEMO-CUS-004', 'descripcion' => '[DEMO] Préstamo externo vencido']);
        $this->assertDatabaseHas('bienes', ['cbi' => 'DEMO-CUS-005', 'condicionFisicaActual' => 'DAÑADO']);
        $this->assertDatabaseHas('incidencias_bien', ['tipo' => 'PERDIDA', 'estado' => 'INVESTIGACION']);
    }
}
