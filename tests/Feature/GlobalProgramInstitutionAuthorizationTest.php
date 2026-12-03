<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Programa_Estudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GlobalProgramInstitutionAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_solo_administrador_puede_crear_programas_y_coordinador_conserva_gestion_asignada(): void
    {
        $institucion = $this->crearInstitucion();

        foreach (['Coordinador', 'Asistente de Sala', 'Consulta'] as $rol) {
            $nombre = 'Programa denegado ' . Str::random(8);
            $this->withAuthenticatedSession(['nomRol' => $rol])
                ->postJson('/programaestudio/agregar', $this->datosPrograma($institucion, $nombre))
                ->assertForbidden();
            $this->assertDatabaseMissing('programa_estudios', ['nombre' => $nombre]);
        }

        $nombreCreado = 'Programa administrador ' . Str::random(8);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/programaestudio/agregar', $this->datosPrograma($institucion, $nombreCreado))
            ->assertOk();
        $this->assertDatabaseHas('programa_estudios', ['nombre' => $nombreCreado]);

        $asignado = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa asignado ' . Str::random(8),
            'st_registro' => true,
        ]);
        $ajeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno ' . Str::random(8),
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador',
            'programas' => [$asignado->idProgramaEstudio],
        ]);
        $this->get('/modulo/programas')->assertOk()
            ->assertSee('window.puedeEditar = true;')
            ->assertSee('window.puedeCrearPrograma = false;')
            ->assertDontSee('data-bs-target="#agregarProgramaEstudio"');

        $this->postJson('/programaestudio/editar', [
            'id' => $asignado->idProgramaEstudio,
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa asignado editado ' . Str::random(8),
        ])->assertOk();

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $asignado->idProgramaEstudio,
            'idInstitucion' => $institucion->idInstitucion,
        ]);

        $this->postJson('/programaestudio/editar', [
            'id' => $ajeno->idProgramaEstudio,
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Intento ajeno ' . Str::random(8),
        ])->assertForbidden();

        $this->getJson('/programaestudio/listar')->assertOk()
            ->assertJsonFragment(['idProgramaEstudio' => $asignado->idProgramaEstudio])
            ->assertJsonMissing(['idProgramaEstudio' => $ajeno->idProgramaEstudio]);
    }

    public function test_solo_administrador_puede_crear_editar_y_desactivar_instituciones(): void
    {
        $datos = $this->datosInstitucion();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/institucion/agregar', $datos)
            ->assertOk();

        $institucion = Institucion::where('ruc', $datos['ruc'])->firstOrFail();
        $this->postJson('/institucion/editar', array_merge($this->datosInstitucion(), [
            'id' => $institucion->idInstitucion,
        ]))->assertOk();

        $institucion->refresh();
        $this->assertNotSame($datos['nombre'], $institucion->nombre);
        $this->assertTrue($institucion->st_registro);

        $this->postJson('/institucion/eliminar', ['id_institucion' => $institucion->idInstitucion])
            ->assertOk();
        $this->assertFalse($institucion->fresh()->st_registro);
    }

    public function test_coordinador_asistente_y_consulta_no_pueden_escribir_instituciones_ni_alterar_registros(): void
    {
        $institucion = $this->crearInstitucion();
        $antes = $institucion->only(['ruc', 'nombre', 'st_registro']);

        foreach (['Coordinador', 'Asistente de Sala', 'Consulta'] as $rol) {
            $this->withAuthenticatedSession(['nomRol' => $rol]);
            $this->postJson('/institucion/agregar', $this->datosInstitucion())->assertForbidden();
            $this->postJson('/institucion/editar', array_merge($this->datosInstitucion(), [
                'id' => $institucion->idInstitucion,
            ]))->assertForbidden();
            $this->postJson('/institucion/eliminar', [
                'id_institucion' => $institucion->idInstitucion,
            ])->assertForbidden();

            $institucion->refresh();
            $this->assertSame($antes['ruc'], $institucion->ruc);
            $this->assertSame($antes['nombre'], $institucion->nombre);
            $this->assertTrue($institucion->st_registro);
        }

        $this->withAuthenticatedSession(['nomRol' => 'Coordinador'])
            ->get('/modulo/instituciones')->assertOk()
            ->assertSee('window.puedeAdministrarInstituciones = false;')
            ->assertDontSee('data-bs-target="#agregarInstitucion"');
        $this->getJson('/institucion/listar')->assertOk();
        $this->getJson('/programaestudio/listar')->assertOk();
    }

    public function test_cambiar_metodo_http_no_abre_rutas_alternativas_de_escritura(): void
    {
        $institucion = $this->crearInstitucion();
        $this->withAuthenticatedSession(['nomRol' => 'Coordinador']);

        foreach (['putJson', 'patchJson', 'deleteJson'] as $metodo) {
            $respuesta = $this->{$metodo}('/institucion/editar', [
                'id' => $institucion->idInstitucion,
                'nombre' => 'Cambio por método alternativo',
            ]);
            $this->assertFalse($respuesta->isSuccessful());
        }

        $this->assertSame($institucion->nombre, $institucion->fresh()->nombre);
    }

    public function test_asistente_y_consulta_solo_listan_programas_de_su_ambito(): void
    {
        $institucion = $this->crearInstitucion();
        $asignado = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa asignado lectura ' . Str::random(8), 'st_registro' => true,
        ]);
        $ajeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno lectura ' . Str::random(8), 'st_registro' => true,
        ]);

        foreach (['Asistente de Sala', 'Consulta'] as $rol) {
            $respuesta = $this->withAuthenticatedSession([
                'nomRol' => $rol,
                'programas' => [$asignado->idProgramaEstudio],
            ])->getJson('/programaestudio/listar')->assertOk();
            $ids = array_column($respuesta->json('listar'), 'idProgramaEstudio');
            $this->assertContains($asignado->idProgramaEstudio, $ids);
            $this->assertNotContains($ajeno->idProgramaEstudio, $ids);
        }
    }

    public function test_coordinador_no_puede_desactivar_un_programa_ajeno_por_id_directo(): void
    {
        $institucion = $this->crearInstitucion();
        $asignado = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa propio ' . Str::random(8), 'st_registro' => true,
        ]);
        $ajeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno para desactivar ' . Str::random(8), 'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Coordinador', 'programas' => [$asignado->idProgramaEstudio]])
            ->postJson('/programaestudio/eliminar', ['id_programa_estudio' => $ajeno->idProgramaEstudio])
            ->assertForbidden();
        $this->assertTrue($ajeno->fresh()->st_registro);
    }

    public function test_metodos_http_alternativos_no_escriben_en_programas_ni_instituciones(): void
    {
        $institucion = $this->crearInstitucion();
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa HTTP alternativo ' . Str::random(8), 'st_registro' => true,
        ]);
        $nombreNuevoPrograma = 'Programa HTTP no creado ' . Str::random(8);
        $endpoints = [
            ['/institucion/agregar', ['ruc' => (string) random_int(10000000000, 99999999999), 'nombre' => 'Institución HTTP']],
            ['/institucion/editar', ['id' => $institucion->idInstitucion, 'nombre' => 'Institución alterada']],
            ['/institucion/eliminar', ['id_institucion' => $institucion->idInstitucion]],
            ['/programaestudio/agregar', ['idInstitucion' => $institucion->idInstitucion, 'nombre' => $nombreNuevoPrograma]],
            ['/programaestudio/editar', ['id' => $programa->idProgramaEstudio, 'idInstitucion' => $institucion->idInstitucion, 'nombre' => 'Programa alterado']],
            ['/programaestudio/eliminar', ['id_programa_estudio' => $programa->idProgramaEstudio]],
        ];

        $this->withAuthenticatedSession(['nomRol' => 'Coordinador']);
        foreach ($endpoints as [$ruta, $datos]) {
            foreach (['GET', 'PUT', 'PATCH', 'DELETE'] as $metodo) {
                $respuesta = $this->call($metodo, $ruta, $datos);
                $this->assertFalse($respuesta->isSuccessful(), "$metodo $ruta no debe ejecutar una escritura.");
            }
        }

        $this->assertSame($institucion->nombre, $institucion->fresh()->nombre);
        $this->assertTrue($institucion->fresh()->st_registro);
        $this->assertSame($programa->nombre, $programa->fresh()->nombre);
        $this->assertTrue($programa->fresh()->st_registro);
        $this->assertDatabaseMissing('programa_estudios', ['nombre' => $nombreNuevoPrograma]);
    }

    private function crearInstitucion(): Institucion
    {
        return Institucion::create($this->datosInstitucion());
    }

    private function datosInstitucion(): array
    {
        return [
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de prueba ' . Str::random(8),
            'st_registro' => true,
        ];
    }

    private function datosPrograma(Institucion $institucion, string $nombre): array
    {
        return [
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => $nombre,
        ];
    }
}
