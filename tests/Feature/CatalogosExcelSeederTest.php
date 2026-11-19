<?php

namespace Tests\Feature;

use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Tipo;
use Database\Seeders\CatalogosExcelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class CatalogosExcelSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogos_excel_son_idempotentes_y_relacionan_modelos_con_la_marca_observada(): void
    {
        $seeder = new CatalogosExcelSeeder();
        $seeder->run();
        $counts = [Tipo::count(), Marca::count(), Modelo::count()];
        $seeder->run();

        $this->assertSame($counts, [Tipo::count(), Marca::count(), Modelo::count()]);
        $this->assertSame(Tipo::count(), Tipo::query()->get()->map(fn (Tipo $item) => $this->normalizar($item->nombre))->unique()->count());
        $this->assertSame(Marca::count(), Marca::query()->get()->map(fn (Marca $item) => $this->normalizar($item->nombre))->unique()->count());
        $this->assertSame(
            Modelo::query()->count(),
            Modelo::query()->get()->map(fn (Modelo $item) => $item->idMarca . '|' . $this->normalizar($item->nombre))->unique()->count()
        );
        $this->assertDatabaseHas('tipos', ['nombre' => 'CASE', 'st_registro' => true]);
        foreach (['', 'S/C', 'S/N', 'S/M', 'S/MARCA', 'S/MODELO', 'ILEGIBLE', 'NO VISIBLE'] as $marcador) {
            if ($marcador === '') {
                continue;
            }
            $normalizado = $this->normalizar($marcador);
            $this->assertFalse(Tipo::query()->get()->contains(fn (Tipo $item) => $this->normalizar($item->nombre) === $normalizado));
            $this->assertFalse(Marca::query()->get()->contains(fn (Marca $item) => $this->normalizar($item->nombre) === $normalizado));
            $this->assertFalse(Modelo::query()->get()->contains(fn (Modelo $item) => $this->normalizar($item->nombre) === $normalizado));
        }
        $this->assertDatabaseMissing('tipos', ['nombre' => 'DELL']);
        $this->assertDatabaseMissing('tipos', ['nombre' => 'SATRA']);
        $this->assertDatabaseMissing('tipos', ['nombre' => 'DAHUA']);

        $marca = Marca::where('nombre', 'HP')->firstOrFail();
        $this->assertDatabaseHas('modelos', [
            'idMarca' => $marca->idMarca,
            'nombre' => 'HP PRODESK 600 G3 SFF',
            'st_registro' => true,
        ]);
    }

    public function test_reutiliza_una_marca_normalizada_existente_sin_sobrescribirla(): void
    {
        $marca = Marca::create(['nombre' => 'Dell', 'st_registro' => true, 'pcTerminalCrea' => 'EXISTENTE']);
        $terminal = $marca->pcTerminalCrea;

        (new CatalogosExcelSeeder())->run();

        $this->assertSame(1, Marca::whereRaw('LOWER(nombre) = ?', ['dell'])->count());
        $this->assertDatabaseHas('marcas', [
            'idMarca' => $marca->idMarca,
            'nombre' => 'Dell',
            'pcTerminalCrea' => $terminal,
            'st_registro' => true,
        ]);
        $this->assertDatabaseHas('modelos', [
            'idMarca' => $marca->idMarca,
            'nombre' => 'OPTIPLEX 3070',
            'st_registro' => true,
        ]);
    }

    public function test_no_reactiva_catalogo_inactivo_y_revierte_la_carga(): void
    {
        Tipo::create(['nombre' => 'CASE', 'st_registro' => false, 'pcTerminalCrea' => 'EXISTENTE']);

        try {
            (new CatalogosExcelSeeder())->run();
            $this->fail('Se esperaba que el seeder rechazara el tipo inactivo.');
        } catch (RuntimeException) {
            $this->assertSame(1, Tipo::count());
            $this->assertSame(0, Marca::count());
            $this->assertSame(0, Modelo::count());
            $this->assertFalse((bool) Tipo::where('nombre', 'CASE')->value('st_registro'));
        }
    }

    private function normalizar(string $valor): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($valor)));

        return preg_replace('/\s+/', ' ', $ascii) ?? $ascii;
    }
}
