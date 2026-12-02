<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Detalle_Inventario;
use App\Models\Estado;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Programa_Estudio;
use App\Models\ReferenciaHistoricaBien;
use App\Models\Sala;
use App\Models\Tipo;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BienDatosExtendidosTest extends TestCase
{
    use RefreshDatabase;

    private Sala $sala;
    private Programa_Estudio $programa;
    private Tipo $tipo;
    private Estado $estado;
    private Inventario $inventario;

    protected function setUp(): void
    {
        parent::setUp();

        $institucion = Institucion::create([
            'ruc' => '20447770001',
            'nombre' => 'Institución prueba datos extendidos',
        ]);
        $this->programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa prueba datos extendidos',
        ]);
        $this->sala = Sala::create([
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'nombre' => 'Sala prueba datos extendidos',
        ]);
        $this->tipo = Tipo::create(['nombre' => 'Tipo prueba datos extendidos']);
        $this->estado = Estado::create(['nombre' => 'Estado prueba datos extendidos']);

        $this->inventario = Inventario::create([
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'idSala' => $this->sala->idSala,
            'serie' => '2026-II',
            'numero' => 'DATOS001',
            'st_inventario' => 'ABIERTO',
        ]);
    }

    public function test_codigo_patrimonial_y_color_aceptan_null_y_texto_sin_unicidad(): void
    {
        $bien = $this->crearBien([
            'codigoPatrimonial' => 'S/C',
            'color' => 'NEGRO / MADERA',
        ]);
        $duplicadoPatrimonial = $this->crearBien([
            'codigoPatrimonial' => 'S/C',
        ]);
        $sinDatosNuevos = $this->crearBien();

        $this->assertSame('S/C', $bien->codigoPatrimonial);
        $this->assertSame('NEGRO / MADERA', $bien->color);
        $this->assertSame('S/C', $duplicadoPatrimonial->codigoPatrimonial);
        $this->assertNull($sinDatosNuevos->codigoPatrimonial);
        $this->assertNull($sinDatosNuevos->color);
    }

    public function test_referencias_preservan_texto_y_aceptan_varias_por_bien_y_anio(): void
    {
        $bien = $this->crearBien();

        $bien->referenciasHistoricas()->createMany([
            ['anioReferencia' => 2025, 'valorOriginal' => '000123', 'hojaOrigen' => 'MODULO I', 'filaOrigen' => 16],
            ['anioReferencia' => 2025, 'valorOriginal' => 'S/N', 'hojaOrigen' => 'MODULO I', 'filaOrigen' => 17],
            ['anioReferencia' => 2025, 'valorOriginal' => 'S/C', 'hojaOrigen' => 'MODULO I', 'filaOrigen' => 18],
        ]);

        $this->assertCount(3, $bien->referenciasHistoricas()->where('anioReferencia', 2025)->get());
        $this->assertSame(['000123', 'S/N', 'S/C'], $bien->referenciasHistoricas()->orderBy('idReferenciaHistoricaBien')->pluck('valorOriginal')->all());
        $this->assertSame($bien->idBien, $bien->referenciasHistoricas()->first()->bien->idBien);
    }

    public function test_valor_original_acepta_255_caracteres_y_rechaza_256(): void
    {
        $bien = $this->crearBien();
        $this->withAuthenticatedSession([
            'nomRol' => 'Administrador',
            'programas' => [$this->programa->idProgramaEstudio],
        ]);

        $valor255 = str_repeat('0', 255);
        $this->postJson('/bien/referencia-historica/agregar', [
            'idBien' => $bien->idBien,
            'anioReferencia' => 2025,
            'valorOriginal' => $valor255,
        ])->assertOk();

        $this->assertDatabaseHas('referencias_historicas_bien', [
            'idBien' => $bien->idBien,
            'anioReferencia' => 2025,
            'valorOriginal' => $valor255,
        ]);

        $this->postJson('/bien/referencia-historica/agregar', [
            'idBien' => $bien->idBien,
            'anioReferencia' => 2025,
            'valorOriginal' => str_repeat('0', 256),
        ])->assertUnprocessable()->assertJsonValidationErrors('valorOriginal');
    }

    public function test_detalle_puede_conservar_snapshots_nulos_sin_reconstruirlos_desde_el_bien(): void
    {
        $bien = $this->crearBien([
            'codigoPatrimonial' => 'PAT-001',
            'color' => 'BLANCO',
        ]);

        $detalle = Detalle_Inventario::create([
            'idInventario' => $this->inventario->idInventario,
            'idBien' => $bien->idBien,
            'idTipo' => $bien->idTipo,
            'nombreTipo' => $this->tipo->nombre,
            'descripcion' => $bien->descripcion,
            'idEstado' => $bien->idEstado,
            'nombreEstado' => $this->estado->nombre,
        ]);

        $this->assertNull($detalle->codigoPatrimonial);
        $this->assertNull($detalle->color);
    }

    public function test_referencia_historica_restringe_el_borrado_fisico_del_bien(): void
    {
        $bien = $this->crearBien();
        ReferenciaHistoricaBien::create([
            'idBien' => $bien->idBien,
            'anioReferencia' => 2025,
            'valorOriginal' => 'S/C',
        ]);

        $bien->delete();
        $this->assertDatabaseHas('referencias_historicas_bien', ['idBien' => $bien->idBien, 'valorOriginal' => 'S/C']);

        try {
            $bien->forceDelete();
            $this->fail('La FK debía impedir borrar físicamente un bien con referencias históricas.');
        } catch (QueryException) {
            $this->assertDatabaseHas('bienes', ['idBien' => $bien->idBien]);
            $this->assertDatabaseHas('referencias_historicas_bien', ['idBien' => $bien->idBien, 'valorOriginal' => 'S/C']);
        }
    }

    public function test_api_crea_y_actualiza_codigo_patrimonial_y_color(): void
    {
        $this->withAuthenticatedSession([
            'nomRol' => 'Administrador',
            'programas' => [$this->programa->idProgramaEstudio],
        ]);

        $this->postJson('/bien/agregar', [
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'cbi' => 'CBI-SEPARADO',
            'codigoPatrimonial' => 'S/C',
            'color' => 'NEGRO / MADERA',
            'descripcion' => 'Bien con datos patrimoniales',
        ])->assertOk();

        $bien = Bien::where('cbi', 'CBI-SEPARADO')->firstOrFail();
        $this->assertSame('S/C', $bien->codigoPatrimonial);
        $this->assertSame('NEGRO / MADERA', $bien->color);

        $this->postJson('/bien/editar', [
            'id' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'cbi' => 'CBI-SEPARADO',
            'codigoPatrimonial' => '000123',
            'color' => 'S/N',
            'descripcion' => 'Bien con datos actualizados',
        ])->assertOk();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'cbi' => 'CBI-SEPARADO',
            'codigoPatrimonial' => '000123',
            'color' => 'S/N',
        ]);

        $this->postJson('/bien/editar', [
            'id' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'cbi' => 'CBI-SEPARADO',
            'codigoPatrimonial' => null,
            'color' => null,
            'descripcion' => 'Bien sin datos opcionales',
        ])->assertOk();

        $this->assertDatabaseHas('bienes', [
            'idBien' => $bien->idBien,
            'codigoPatrimonial' => null,
            'color' => null,
        ]);
    }

    public function test_api_acepta_nulos_y_codigos_patrimoniales_repetidos(): void
    {
        $this->withAuthenticatedSession([
            'nomRol' => 'Administrador',
            'programas' => [$this->programa->idProgramaEstudio],
        ]);

        foreach ([1, 2] as $indice) {
            $this->postJson('/bien/agregar', [
                'idSala' => $this->sala->idSala,
                'idTipo' => $this->tipo->idTipo,
                'idEstado' => $this->estado->idEstado,
                'codigoPatrimonial' => $indice === 1 ? 'S/N' : null,
                'color' => null,
                'descripcion' => 'Bien nullable ' . $indice,
            ])->assertOk();
        }

        $this->postJson('/bien/agregar', [
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'codigoPatrimonial' => 'PATR-DUPLICADO',
            'descripcion' => 'Bien duplicado A',
        ])->assertOk();
        $this->postJson('/bien/agregar', [
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'codigoPatrimonial' => 'PATR-DUPLICADO',
            'descripcion' => 'Bien duplicado B',
        ])->assertOk();

        $this->assertDatabaseCount('bienes', 4);
        $this->assertDatabaseHas('bienes', ['descripcion' => 'Bien nullable 1', 'codigoPatrimonial' => null, 'color' => null]);
        $this->assertSame(2, Bien::whereNull('codigoPatrimonial')->count());
        $this->assertSame(2, Bien::where('codigoPatrimonial', 'PATR-DUPLICADO')->count());
    }

    public function test_api_rechaza_longitudes_excesivas_de_codigo_patrimonial_y_color(): void
    {
        $this->withAuthenticatedSession([
            'nomRol' => 'Administrador',
            'programas' => [$this->programa->idProgramaEstudio],
        ]);

        $this->postJson('/bien/agregar', [
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'codigoPatrimonial' => str_repeat('P', 31),
            'color' => str_repeat('C', 61),
            'descripcion' => 'Bien inválido',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigoPatrimonial', 'color']);

        $bien = $this->crearBien();
        $this->postJson('/bien/editar', [
            'id' => $bien->idBien,
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'descripcion' => $bien->descripcion,
            'codigoPatrimonial' => str_repeat('P', 31),
            'color' => str_repeat('C', 61),
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigoPatrimonial', 'color']);
    }

    public function test_referencias_se_registran_y_se_consultan_solo_en_el_programa_autorizado(): void
    {
        $bien = $this->crearBien();
        $otroPrograma = Programa_Estudio::create([
            'idInstitucion' => $this->programa->idInstitucion,
            'nombre' => 'Programa fuera de alcance',
        ]);
        $otraSala = Sala::create([
            'idProgramaEstudio' => $otroPrograma->idProgramaEstudio,
            'nombre' => 'Sala fuera de alcance',
        ]);
        $bienAjeno = Bien::create([
            'idSala' => $otraSala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'descripcion' => 'Bien fuera de alcance',
        ]);

        $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador de Area',
            'programas' => [$this->programa->idProgramaEstudio],
        ]);

        foreach (['00004567', 'S/N', 'S/C'] as $valor) {
            $this->postJson('/bien/referencia-historica/agregar', [
                'idBien' => $bien->idBien,
                'anioReferencia' => 2025,
                'valorOriginal' => $valor,
                'hojaOrigen' => 'MODULO I',
                'filaOrigen' => 16,
            ])->assertOk();
        }

        $this->getJson('/bien/obtener?id_bien=' . $bien->idBien)
            ->assertOk()
            ->assertJsonCount(3, 'bien.referencias_historicas')
            ->assertJsonFragment(['valorOriginal' => '00004567'])
            ->assertJsonFragment(['valorOriginal' => 'S/N'])
            ->assertJsonFragment(['valorOriginal' => 'S/C']);

        $this->getJson('/bien/obtener?id_bien=' . $bienAjeno->idBien)->assertForbidden();
        $this->postJson('/bien/referencia-historica/agregar', [
            'idBien' => $bienAjeno->idBien,
            'anioReferencia' => 2025,
            'valorOriginal' => 'S/N',
        ])->assertForbidden();
    }

    public function test_usuario_consulta_no_puede_agregar_referencias_historicas(): void
    {
        $bien = $this->crearBien();
        $this->withAuthenticatedSession([
            'nomRol' => 'Consulta',
            'programas' => [$this->programa->idProgramaEstudio],
        ]);

        $this->postJson('/bien/referencia-historica/agregar', [
            'idBien' => $bien->idBien,
            'anioReferencia' => 2025,
            'valorOriginal' => 'S/N',
        ])->assertForbidden();
    }

    public function test_asistente_puede_agregar_referencia_dentro_de_su_programa(): void
    {
        $bien = $this->crearBien();
        $this->withAuthenticatedSession([
            'nomRol' => 'Asistente de Sala',
            'programas' => [$this->programa->idProgramaEstudio],
        ]);

        $this->postJson('/bien/referencia-historica/agregar', [
            'idBien' => $bien->idBien,
            'anioReferencia' => 2025,
            'valorOriginal' => 'S/C',
        ])->assertOk();

        $this->assertDatabaseHas('referencias_historicas_bien', [
            'idBien' => $bien->idBien,
            'anioReferencia' => 2025,
            'valorOriginal' => 'S/C',
        ]);
    }

    private function crearBien(array $atributos = []): Bien
    {
        return Bien::create(array_merge([
            'idSala' => $this->sala->idSala,
            'idTipo' => $this->tipo->idTipo,
            'idEstado' => $this->estado->idEstado,
            'descripcion' => 'Bien de prueba',
        ], $atributos));
    }
}
