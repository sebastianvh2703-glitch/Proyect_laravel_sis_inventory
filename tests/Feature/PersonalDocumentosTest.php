<?php

namespace Tests\Feature;

use App\Models\DocumentoPersonal;
use App\Models\Personal;
use App\Models\TipoDocumento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class PersonalDocumentosTest extends TestCase
{
    use RefreshDatabase;

    public function test_crea_personal_con_dni_ce_pasaporte_o_sin_documento(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach ([
            ['DNI', '01234567'],
            ['CE', 'AB-001234'],
            ['PASAPORTE', 'P0098765'],
            [null, null],
        ] as $indice => [$codigo, $numero]) {
            $tipo = $codigo ? TipoDocumento::where('codigo', $codigo)->firstOrFail() : null;
            $respuesta = $this->postJson('/personal/agregar', [
                'apellido' => 'Persona ' . $indice,
                'nombre' => 'Prueba',
                'idTipoDocumento' => $tipo?->idTipoDocumento,
                'numeroDocumento' => $numero,
            ])->assertOk();

            $personal = Personal::where('apellido', 'Persona ' . $indice)->firstOrFail();
            $this->assertSame($codigo === 'DNI' ? $numero : null, $personal->dni);
            $this->assertArrayNotHasKey('dni', $personal->toArray());
            if ($codigo) {
                $this->assertDatabaseHas('documentos_personal', [
                    'idPersonal' => $personal->idPersonal,
                    'idTipoDocumento' => $tipo->idTipoDocumento,
                    'numeroDocumento' => $numero,
                ]);
            } else {
                $this->assertDatabaseMissing('documentos_personal', ['idPersonal' => $personal->idPersonal]);
                $this->assertNull($personal->dni);
            }
        }
    }

    public function test_rechaza_dni_invalido_tipo_no_autorizado_y_documento_parcial(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $dni = TipoDocumento::where('codigo', 'DNI')->value('idTipoDocumento');

        $this->postJson('/personal/agregar', $this->datos($dni, '1234'))
            ->assertUnprocessable()->assertJsonValidationErrors('numeroDocumento');
        $this->postJson('/personal/agregar', $this->datos(99999, 'AB123'))
            ->assertUnprocessable()->assertJsonValidationErrors('idTipoDocumento');
        $this->postJson('/personal/agregar', $this->datos($dni, null))
            ->assertUnprocessable()->assertJsonValidationErrors('numeroDocumento');
        $this->postJson('/personal/agregar', $this->datos(null, 'AB123'))
            ->assertUnprocessable()->assertJsonValidationErrors('idTipoDocumento');

        $this->assertDatabaseCount('personales', 1); // Solo el Personal de autenticación de la prueba.
    }

    public function test_documento_duplicado_sigue_reservado_despues_del_borrado_logico(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipo = TipoDocumento::where('codigo', 'CE')->firstOrFail();
        $this->postJson('/personal/agregar', $this->datos($tipo->idTipoDocumento, 'ce-7788'))->assertOk();
        $personal = Personal::where('apellido', 'Prueba')->where('nombre', 'Nueva')->firstOrFail();
        $personal->delete();

        $this->postJson('/personal/agregar', $this->datos($tipo->idTipoDocumento, 'CE-7788'))
            ->assertUnprocessable()->assertJsonValidationErrors('numeroDocumento');

        $this->assertSame(1, DocumentoPersonal::where('numeroDocumento', 'CE-7788')->count());
        $this->assertSoftDeleted('personales', ['idPersonal' => $personal->idPersonal]);
    }

    public function test_actualiza_documento_y_conserva_relacion_usuario_por_id_personal(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipoDni = TipoDocumento::where('codigo', 'DNI')->firstOrFail();
        $tipoPasaporte = TipoDocumento::where('codigo', 'PASAPORTE')->firstOrFail();

        $this->postJson('/personal/agregar', $this->datos($tipoDni->idTipoDocumento, '00112233'))->assertOk();
        $personal = Personal::where('apellido', 'Prueba')->where('nombre', 'Nueva')->firstOrFail();
        $usuario = $this->createUserForPersonal($personal, 'Asistente de Sala', []);

        $this->postJson('/personal/editar', array_merge($this->datos($tipoPasaporte->idTipoDocumento, 'p-00123'), [
            'id' => $personal->idPersonal,
        ]))->assertOk();

        $this->assertSame($personal->idPersonal, $usuario->fresh()->idPersonal);
        $this->assertDatabaseHas('documentos_personal', [
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $tipoPasaporte->idTipoDocumento,
            'numeroDocumento' => 'P-00123',
        ]);
        $this->assertNull($personal->fresh()->dni);
    }

    public function test_alta_y_edicion_manual_de_personal_no_dependen_de_decolecta(): void
    {
        Http::fake();
        config(['services.decolecta.dni.enabled' => false]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipoDni = TipoDocumento::where('codigo', 'DNI')->firstOrFail();

        $this->postJson('/personal/agregar', [
            'apellido' => 'APELLIDO MANUAL',
            'nombre' => 'NOMBRE MANUAL',
            'idTipoDocumento' => $tipoDni->idTipoDocumento,
            'numeroDocumento' => '12345678',
        ])->assertOk();

        $personal = Personal::query()->where('apellido', 'APELLIDO MANUAL')->where('nombre', 'NOMBRE MANUAL')->firstOrFail();
        $this->postJson('/personal/editar', [
            'id' => $personal->idPersonal,
            'apellido' => 'APELLIDO ACTUALIZADO',
            'nombre' => 'NOMBRE ACTUALIZADO',
            'idTipoDocumento' => $tipoDni->idTipoDocumento,
            'numeroDocumento' => '12345678',
        ])->assertOk();

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $personal->idPersonal,
            'apellido' => 'APELLIDO ACTUALIZADO',
            'nombre' => 'NOMBRE ACTUALIZADO',
        ]);
        $this->assertDatabaseHas('documentos_personal', [
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $tipoDni->idTipoDocumento,
            'numeroDocumento' => '12345678',
        ]);
        Http::assertNothingSent();
    }

    public function test_actualizacion_no_permite_tomar_documento_de_otra_persona(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipo = TipoDocumento::where('codigo', 'CE')->firstOrFail();
        $this->postJson('/personal/agregar', $this->datos($tipo->idTipoDocumento, 'CE-1001'))->assertOk();
        $this->postJson('/personal/agregar', [
            'apellido' => 'Otra', 'nombre' => 'Persona',
        ])->assertOk();

        $personal = Personal::where('apellido', 'Otra')->firstOrFail();
        $this->postJson('/personal/editar', array_merge($this->datos($tipo->idTipoDocumento, 'CE-1001'), [
            'id' => $personal->idPersonal,
        ]))->assertUnprocessable()->assertJsonValidationErrors('numeroDocumento');

        $this->assertNull($personal->fresh()->dni);
        $this->assertDatabaseMissing('documentos_personal', ['idPersonal' => $personal->idPersonal]);
    }

    public function test_escritura_legacy_dni_no_reemplaza_un_documento_ce(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipo = TipoDocumento::where('codigo', 'CE')->firstOrFail();
        $this->postJson('/personal/agregar', $this->datos($tipo->idTipoDocumento, 'CE-2244'))->assertOk();
        $personal = Personal::where('apellido', 'Prueba')->where('nombre', 'Nueva')->firstOrFail();
        $personal->dni = '12345678';

        try {
            $personal->save();
            $this->fail('Una escritura legada DNI no debe reemplazar CE silenciosamente.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('otro tipo de documento', $exception->getMessage());
        }

        $this->assertNull($personal->fresh()->dni);
        $this->assertDatabaseHas('documentos_personal', [
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $tipo->idTipoDocumento,
            'numeroDocumento' => 'CE-2244',
        ]);
    }

    public function test_endpoint_de_seleccion_no_expone_documento_si_no_se_solicita(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $tipo = TipoDocumento::where('codigo', 'DNI')->firstOrFail();
        $this->postJson('/personal/agregar', $this->datos($tipo->idTipoDocumento, '98765432'))->assertOk();

        $respuesta = $this->getJson('/personal/listar')->assertOk();
        $this->assertArrayNotHasKey('documento', $respuesta->json('listar.0'));

        $detallado = $this->getJson('/personal/listar?incluir_documento=1')->assertOk();
        $documentado = collect($detallado->json('listar'))->firstWhere('apellido', 'Prueba');
        $this->assertSame('98765432', data_get($documentado, 'documento.numero'));
    }

    public function test_migracion_reintenta_backfill_de_dni_legado_incluidos_soft_deleted(): void
    {
        $id = DB::table('personales')->insertGetId([
            'apellido' => 'Histórico', 'nombre' => 'Prueba', 'dni' => '07654321',
            'st_registro' => 0, 'deleted_at' => now(), 'pcTerminalCrea' => 'TEST',
        ], 'idPersonal');

        DB::table('documentos_personal')->where('idPersonal', $id)->delete();
        $migracion = require database_path('migrations/2026_11_22_000001_create_personal_documents_table.php');
        $migracion->up();

        $tipoDni = TipoDocumento::where('codigo', 'DNI')->firstOrFail();
        $this->assertDatabaseHas('documentos_personal', [
            'idPersonal' => $id,
            'idTipoDocumento' => $tipoDni->idTipoDocumento,
            'numeroDocumento' => '07654321',
        ]);
        $this->assertDatabaseHas('personales', ['idPersonal' => $id, 'dni' => '07654321']);
    }

    public function test_migracion_rechaza_dni_historico_invalido_sin_modificarlo(): void
    {
        $id = DB::table('personales')->insertGetId([
            'apellido' => 'Histórico', 'nombre' => 'Inválido', 'dni' => '12A',
            'st_registro' => 0, 'deleted_at' => now(), 'pcTerminalCrea' => 'TEST',
        ], 'idPersonal');
        $cantidadDocumentos = DB::table('documentos_personal')->count();
        $migracion = require database_path('migrations/2026_11_22_000001_create_personal_documents_table.php');

        try {
            $migracion->up();
            $this->fail('La migración debía rechazar el DNI histórico inválido.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('formato histórico inválido', $exception->getMessage());
        }

        $this->assertSame('12A', DB::table('personales')->where('idPersonal', $id)->value('dni'));
        $this->assertSame($cantidadDocumentos, DB::table('documentos_personal')->count());
    }

    public function test_migracion_rechaza_duplicados_historicos_sin_modificarlos(): void
    {
        DB::statement('DROP INDEX personales_dni_unique');
        foreach ([['Uno', '01239876'], ['Dos', '01239876']] as [$nombre, $dni]) {
            DB::table('personales')->insert([
                'apellido' => $nombre, 'nombre' => 'Histórico', 'dni' => $dni,
                'st_registro' => 0, 'pcTerminalCrea' => 'TEST',
            ]);
        }
        $cantidadDocumentos = DB::table('documentos_personal')->count();
        $migracion = require database_path('migrations/2026_11_22_000001_create_personal_documents_table.php');

        try {
            $migracion->up();
            $this->fail('La migración debía rechazar los DNI históricos duplicados.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('valores duplicados', $exception->getMessage());
        }

        $this->assertSame(2, DB::table('personales')->where('dni', '01239876')->count());
        $this->assertSame($cantidadDocumentos, DB::table('documentos_personal')->count());
    }

    public function test_down_reanuda_el_cambio_nullable_tras_eliminar_tablas_documentales(): void
    {
        Schema::drop('documentos_personal');
        Schema::drop('tipos_documento');
        $migracion = require database_path('migrations/2026_11_22_000001_create_personal_documents_table.php');

        $migracion->down();

        $columnaDni = collect(Schema::getColumns('personales'))->firstWhere('name', 'dni');
        $this->assertFalse($columnaDni['nullable']);
        $this->assertFalse(Schema::hasTable('documentos_personal'));
        $this->assertFalse(Schema::hasTable('tipos_documento'));
    }

    public function test_down_se_detiene_si_solo_queda_el_catalogo_en_estado_parcial(): void
    {
        Schema::drop('documentos_personal');
        $migracion = require database_path('migrations/2026_11_22_000001_create_personal_documents_table.php');

        try {
            $migracion->down();
            $this->fail('La reversión debía detenerse ante un catálogo documental huérfano.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('existe el catálogo sin la tabla documental', $exception->getMessage());
        }

        $columnaDni = collect(Schema::getColumns('personales'))->firstWhere('name', 'dni');
        $this->assertTrue($columnaDni['nullable']);
        $this->assertTrue(Schema::hasTable('tipos_documento'));
    }

    private function datos(?int $idTipoDocumento, ?string $numeroDocumento): array
    {
        return [
            'apellido' => 'Prueba',
            'nombre' => 'Nueva',
            'idTipoDocumento' => $idTipoDocumento,
            'numeroDocumento' => $numeroDocumento,
        ];
    }
}
