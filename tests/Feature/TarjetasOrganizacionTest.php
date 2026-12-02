<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Dependencia;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario_Programaestudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TarjetasOrganizacionTest extends TestCase
{
    use RefreshDatabase;

    private Programa_Estudio $programa;
    private Programa_Estudio $programaAjeno;
    private Dependencia $dependencia;
    private Dependencia $dependenciaAjena;
    private Sala $sala;
    private Grupo $grupo;
    private Bien $bien;

    protected function setUp(): void
    {
        parent::setUp();

        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de tarjetas ' . Str::random(8),
        ]);
        $this->programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de tarjetas ' . Str::random(8),
        ]);
        $this->programaAjeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno de tarjetas ' . Str::random(8),
        ]);
        $this->dependencia = Dependencia::create([
            'nombre' => 'Dependencia de tarjetas ' . Str::random(8),
            'descripcion' => 'Descripción sintética para verificar las tarjetas.',
            'st_registro' => true,
        ]);
        $this->dependenciaAjena = Dependencia::create([
            'nombre' => 'Dependencia ajena ' . Str::random(8),
            'st_registro' => true,
        ]);
        $this->sala = Sala::create([
            'idProgramaEstudio' => $this->programa->idProgramaEstudio,
            'nombre' => 'Sala para tarjetas ' . Str::random(8),
            'ubicacion' => 'Pabellón de prueba',
            'st_registro' => true,
        ]);
        $this->grupo = Grupo::create([
            'idSala' => $this->sala->idSala,
            'nombre' => 'Grupo para tarjetas ' . Str::random(8),
            'observacion' => 'Descripción del grupo de prueba.',
            'st_registro' => true,
        ]);
        $tipo = Tipo::create(['nombre' => 'Tipo de tarjeta ' . Str::random(6), 'st_registro' => true]);
        $estado = Estado::create(['nombre' => 'Estado de tarjeta ' . Str::random(6), 'st_registro' => true]);
        $this->bien = Bien::create([
            'idSala' => $this->sala->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'cbi' => 'CARD-' . Str::upper(Str::random(8)),
            'codigoPatrimonial' => 'PAT-' . Str::upper(Str::random(8)),
            'descripcion' => 'Bien relacionado de prueba',
            'st_registro' => true,
        ]);
        $this->bien->grupos()->attach($this->grupo->idGrupo);
    }

    public function test_listas_y_detalles_incluyen_conteos_y_bienes_sin_multiplicar_registros(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $salas = $this->getJson('/sala/listar')->assertOk()->json('listar');
        $sala = collect($salas)->firstWhere('idSala', $this->sala->idSala);
        $this->assertSame(1, $sala['bienes_count']);
        $this->assertSame(1, $sala['grupos_count']);

        $grupos = $this->getJson('/grupo/listar')->assertOk()->json('listar');
        $grupo = collect($grupos)->firstWhere('idGrupo', $this->grupo->idGrupo);
        $this->assertSame(1, $grupo['bienes_count']);

        $dependencias = $this->getJson('/dependencia/listar?incluir_inactivos=1')->assertOk()->json('listar');
        $dependencia = collect($dependencias)->firstWhere('idDependencia', $this->dependencia->idDependencia);
        $this->assertSame(0, $dependencia['salas_count']);
        $this->assertSame(0, $dependencia['bienes_count']);

        $this->getJson('/sala/obtener?id_sala=' . $this->sala->idSala)
            ->assertOk()
            ->assertJsonCount(1, 'sala.bienes')
            ->assertJsonCount(1, 'sala.grupos')
            ->assertJsonPath('sala.bienes.0.descripcion', 'Bien relacionado de prueba');

        $this->getJson('/sala/listar?id_programa_estudio=' . $this->programa->idProgramaEstudio)
            ->assertOk()->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.programa_estudio.idProgramaEstudio', $this->programa->idProgramaEstudio)
            ->assertJsonPath('listar.0.programa_estudio.nombre', $this->programa->nombre);
        $this->getJson('/grupo/listar?id_sala=' . $this->sala->idSala)
            ->assertOk()->assertJsonCount(1, 'listar');
        $this->getJson('/bien/listar?idSala=' . $this->sala->idSala)
            ->assertOk()->assertJsonCount(1, 'listar');
        $this->getJson('/bien/listar?idGrupo=' . $this->grupo->idGrupo)
            ->assertOk()->assertJsonCount(1, 'listar');

        $this->getJson('/grupo/obtener?id_grupo=' . $this->grupo->idGrupo)
            ->assertOk()
            ->assertJsonCount(1, 'grupo.bienes')
            ->assertJsonPath('grupo.bienes.0.idBien', $this->bien->idBien);

        $this->getJson('/dependencia/obtener?idDependencia=' . $this->dependencia->idDependencia)
            ->assertOk()
            ->assertJsonPath('dependencia.bienes_count', 0);
    }

    public function test_dependencia_muestra_bienes_de_sus_salas_y_respeta_el_alcance_del_coordinador(): void
    {
        $salaDependencia = Sala::create([
            'idDependencia' => $this->dependencia->idDependencia,
            'nombre' => 'Sala de dependencia ' . Str::random(8),
            'ubicacion' => 'Área administrativa',
            'st_registro' => true,
        ]);
        $bienDependencia = Bien::create([
            'idSala' => $salaDependencia->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'cbi' => 'DEP-' . Str::upper(Str::random(8)),
            'descripcion' => 'Bien de sala administrativa',
            'st_registro' => true,
        ]);
        $this->dependencia->refresh();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $dependencias = $this->getJson('/dependencia/listar?incluir_inactivos=1')->assertOk()->json('listar');
        $filaDependencia = collect($dependencias)->firstWhere('idDependencia', $this->dependencia->idDependencia);
        $this->assertSame(1, $filaDependencia['bienes_count']);
        $this->getJson('/dependencia/obtener?idDependencia=' . $this->dependencia->idDependencia)
            ->assertOk()
            ->assertJsonPath('dependencia.salas_count', 1)
            ->assertJsonPath('dependencia.bienes_count', 1);

        $dniCoordinador = (string) random_int(10000000, 99999999);
        $personal = Personal::create([
            'apellido' => 'Pruebas',
            'nombre' => 'Coordinador',
            'dni' => $dniCoordinador,
            'st_registro' => true,
        ]);
        $coordinador = $this->createUserForPersonal($personal, 'Coordinador de Area', [$this->programa->idProgramaEstudio]);
        \Illuminate\Support\Facades\DB::table('usuario_dependencias')->insert([
            'idUsuario' => $coordinador->idUsuario,
            'idDependencia' => $this->dependencia->idDependencia,
            'acceso' => true,
        ]);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);

        $this->getJson('/dependencia/listar')->assertOk()->assertJsonCount(1, 'listar');
        $this->getJson('/dependencia/obtener?idDependencia=' . $this->dependencia->idDependencia)->assertOk();
        $this->getJson('/dependencia/obtener?idDependencia=' . $this->dependenciaAjena->idDependencia)->assertNotFound();

        $salaAjena = Sala::create([
            'idProgramaEstudio' => $this->programaAjeno->idProgramaEstudio,
            'nombre' => 'Sala ajena ' . Str::random(8),
            'st_registro' => true,
        ]);
        $this->getJson('/sala/listar?id_programa_estudio=' . $this->programaAjeno->idProgramaEstudio)->assertNotFound();
        $this->getJson('/grupo/listar?id_sala=' . $salaAjena->idSala)->assertForbidden();
        $this->getJson('/bien/listar?idSala=' . $salaAjena->idSala)->assertForbidden();
    }

    public function test_vistas_entregan_el_listado_de_tarjetas_y_conservan_capacidades_por_rol(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        foreach ([['/modulo/salas', 'listaSalas'], ['/modulo/grupos', 'listaGrupos'], ['/modulo/dependencias', 'listaDependencias'], ['/modulo/programas', 'listaProgramasEstudio']] as [$ruta, $id]) {
            $this->get($ruta)->assertOk()->assertSee('data-card-list', false)->assertSee('id="' . $id . '"', false);
        }
        $this->get('/modulo/programas')->assertOk()->assertSee('data-card-filter="institucion.idInstitucion"', false)->assertSee('data-card-filter="st_registro"', false)->assertDontSee('id="dtProgramaEstudio"', false);

        $this->withAuthenticatedSession(['nomRol' => 'Consulta']);
        $this->get('/modulo/salas')->assertOk()->assertSee('window.puedeEditar = false;', false);
        $this->get('/modulo/grupos')->assertOk()->assertSee('window.puedeEditar = false;', false);
        $this->get('/modulo/dependencias')->assertForbidden();
        $this->get('/modulo/programas')->assertOk()->assertSee('window.puedeEditar = false;', false);
    }

    public function test_filtros_de_navegacion_rechazan_identificadores_malformados(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->getJson('/sala/listar?id_programa_estudio=no-es-id')->assertUnprocessable();
        $this->getJson('/sala/listar?id_dependencia=0')->assertUnprocessable();
        $this->getJson('/grupo/listar?id_sala=no-es-id')->assertUnprocessable();
        $this->getJson('/bien/listar?idSala=no-es-id')->assertUnprocessable();
        $this->getJson('/bien/listar?idGrupo=0')->assertUnprocessable();
    }

    public function test_detalle_de_programa_entrega_solo_los_datos_de_responsables_que_muestra_la_interfaz(): void
    {
        $personal = Personal::create([
            'apellido' => 'Visible',
            'nombre' => 'Responsable',
            'dni' => '98765432',
            'st_registro' => true,
        ]);
        $this->programa->update(['idCoordinadorArea' => $personal->idPersonal]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $respuesta = $this->getJson('/programaestudio/obtener?id_programa_estudio=' . $this->programa->idProgramaEstudio)
            ->assertOk()
            ->assertJsonPath('programa.coordinador_area.nombre', 'Responsable')
            ->assertJsonPath('programa.coordinador_area.apellido', 'Visible');

        $this->assertStringNotContainsString('98765432', $respuesta->getContent());
        $this->assertArrayNotHasKey('dni', $respuesta->json('programa.coordinador_area'));
    }

    public function test_tarjetas_de_programa_incluyen_previsualizaciones_limitadas_y_conteos_reales_dentro_del_ambito(): void
    {
        for ($indice = 2; $indice <= 4; $indice++) {
            $sala = Sala::create([
                'idProgramaEstudio' => $this->programa->idProgramaEstudio,
                'nombre' => 'Sala de vista previa ' . $indice,
                'st_registro' => true,
            ]);
            Bien::create([
                'idSala' => $sala->idSala,
                'idTipo' => $this->bien->idTipo,
                'idEstado' => $this->bien->idEstado,
                'cbi' => 'PREVIEW-' . Str::upper(Str::random(8)),
                'descripcion' => 'Bien de vista previa ' . $indice,
                'st_registro' => true,
            ]);
        }

        $salaAjena = Sala::create([
            'idProgramaEstudio' => $this->programaAjeno->idProgramaEstudio,
            'nombre' => 'Sala fuera del alcance',
            'st_registro' => true,
        ]);
        Bien::create([
            'idSala' => $salaAjena->idSala,
            'idTipo' => $this->bien->idTipo,
            'idEstado' => $this->bien->idEstado,
            'cbi' => 'FOREIGN-' . Str::upper(Str::random(8)),
            'descripcion' => 'Bien fuera del alcance',
            'st_registro' => true,
        ]);

        $dniCoordinador = (string) random_int(10000000, 99999999);
        $personal = Personal::create([
            'apellido' => 'Pruebas',
            'nombre' => 'Coordinador',
            'dni' => $dniCoordinador,
            'st_registro' => true,
        ]);
        $coordinador = $this->createUserForPersonal($personal, 'Coordinador de Area', [$this->programa->idProgramaEstudio]);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);

        $respuesta = $this->getJson('/programaestudio/listar')->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idProgramaEstudio', $this->programa->idProgramaEstudio)
            ->assertJsonPath('listar.0.salas_count', 4)
            ->assertJsonPath('listar.0.bienes_count', 4);

        $programa = $respuesta->json('listar.0');
        $this->assertCount(3, $programa['salas']);
        $this->assertNotContains('Sala fuera del alcance', array_column($programa['salas'], 'nombre'));
        $this->assertSame(1, $programa['salas'][0]['bienes_count']);
        foreach ($programa['salas'] as $sala) {
            $this->assertCount(1, $sala['bienes']);
            $this->assertStringContainsString('Bien de vista previa', $sala['bienes'][0]['descripcion']);
        }
        $this->assertStringNotContainsString('Bien fuera del alcance', $respuesta->getContent());
        $this->assertStringNotContainsString($dniCoordinador, $respuesta->getContent());
    }

    public function test_filtro_de_bienes_por_programa_respeta_alcance_y_relacion_real_de_sala(): void
    {
        $personal = Personal::create([
            'apellido' => 'Pruebas',
            'nombre' => 'Coordinador',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);
        $coordinador = $this->createUserForPersonal($personal, 'Coordinador de Area', [$this->programa->idProgramaEstudio]);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);

        $this->getJson('/bien/listar?idProgramaEstudio=' . $this->programa->idProgramaEstudio)
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.sala.programa_estudio.idProgramaEstudio', $this->programa->idProgramaEstudio);

        $this->getJson('/bien/listar?idProgramaEstudio=' . $this->programaAjeno->idProgramaEstudio)
            ->assertNotFound();
        $this->getJson('/bien/listar?idProgramaEstudio=no-es-id')->assertUnprocessable();
    }
}
