<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Detalle_Inventario;
use App\Models\Estado;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use App\Services\ReporteBienesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReporteTiposTest extends TestCase
{
    use RefreshDatabase;

    private Programa_Estudio $programa;
    private Programa_Estudio $ajeno;
    private Sala $sala;
    private Tipo $tipo;
    private Estado $malo;

    protected function setUp(): void
    {
        parent::setUp();
        $inst = Institucion::create(['ruc' => (string) random_int(10000000000, 99999999999), 'nombre' => 'Instituto de Educación Superior Tecnológico Público Prueba', 'st_registro' => true]);
        $this->programa = Programa_Estudio::create(['idInstitucion' => $inst->idInstitucion, 'nombre' => 'Computación e Informática', 'st_registro' => true]);
        $this->ajeno = Programa_Estudio::create(['idInstitucion' => $inst->idInstitucion, 'nombre' => 'Mecánica', 'st_registro' => true]);
        $this->sala = Sala::create(['idProgramaEstudio' => $this->programa->idProgramaEstudio, 'nombre' => 'Laboratorio 02', 'st_registro' => true]);
        $this->tipo = Tipo::create(['nombre' => 'Equipo']);
        $this->malo = Estado::create(['nombre' => 'MALO']);
    }

    private function bien(array $c = []): Bien
    {
        return Bien::create($c + [
            'idSala' => $this->sala->idSala, 'idTipo' => $this->tipo->idTipo, 'idEstado' => $this->malo->idEstado,
            'cbi' => 'C' . random_int(1000, 9999), 'descripcion' => 'MONITOR', 'st_registro' => true,
        ]);
    }

    private function actor(string $rol, Programa_Estudio $programa): Usuario
    {
        $personal = Personal::create(['apellido' => 'Actor', 'nombre' => Str::random(5), 'dni' => (string) random_int(10000000, 99999999), 'st_registro' => true]);
        $r = Rol::firstOrCreate(['nombreRol' => $rol], ['descripcion' => 'x', 'st_registro' => true]);
        $u = Usuario::create(['nickname' => Str::lower(Str::random(12)), 'password' => Str::random(20), 'idPersonal' => $personal->idPersonal, 'idRol' => $r->idRol, 'st_registro' => true]);
        $u->usuarioProgramaEstudios()->create(['idProgramaEstudio' => $programa->idProgramaEstudio, 'acceso' => true]);

        return $u;
    }

    public function test_bajas_agrupa_por_motivo_con_s_n_s_m_leyenda_y_firmas_del_programa(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $this->bien(['st_registro' => false, 'motivoBaja' => 'DETERIORO', 'tramiteBaja' => 'PENDIENTE', 'fechaBaja' => now(), 'cbi' => null]);
        $this->bien(['st_registro' => false, 'motivoBaja' => 'ROBO', 'tramiteBaja' => 'PENDIENTE', 'fechaBaja' => now()]);
        $this->bien(['st_registro' => false, 'motivoBaja' => 'ROBO', 'tramiteBaja' => 'ENVIADO', 'fechaBaja' => now(), 'cbi' => 'YA-ENVIADO']);
        $this->bien(['cbi' => 'ACTIVO-NO-ENTRA']);

        $r = $this->get('/reporte/imprimir?tipo=bajas&id_programa_estudio=' . $this->programa->idProgramaEstudio)->assertOk();
        $r->assertSee('BIENES DE BAJA')->assertSee('BAJA POR DETERIORO O MAL ESTADO')->assertSee('BAJA POR ROBO')
            ->assertSee('Coordinador del Área Académica de Computación e Informática')->assertSee('Turno Nocturno')->assertSee('Turno Diurno')
            ->assertSee('S/N')->assertSee('S/M')->assertSee($this->malo->idEstado . '= MALO')->assertDontSee('YA-ENVIADO')->assertDontSee('ACTIVO-NO-ENTRA');

        $this->get('/reporte/imprimir?tipo=bajas&tramite=TODOS&id_programa_estudio=' . $this->programa->idProgramaEstudio)->assertSee('YA-ENVIADO');
        $this->get('/reporte/excel?tipo=bajas&id_programa_estudio=' . $this->programa->idProgramaEstudio)->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_marcar_bajas_enviadas_pide_oficio_y_solo_toca_pendientes_del_filtro(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $pendiente = $this->bien(['st_registro' => false, 'motivoBaja' => 'OBSOLESCENCIA', 'tramiteBaja' => 'PENDIENTE', 'fechaBaja' => now()]);
        $otra = Sala::create(['idProgramaEstudio' => $this->ajeno->idProgramaEstudio, 'nombre' => 'Taller', 'st_registro' => true]);
        $fuera = $this->bien(['idSala' => $otra->idSala, 'st_registro' => false, 'motivoBaja' => 'DETERIORO', 'tramiteBaja' => 'PENDIENTE', 'fechaBaja' => now()]);
        $f = ['id_programa_estudio' => $this->programa->idProgramaEstudio];

        $this->postJson('/reporte/bajas/enviar', $f)->assertUnprocessable()->assertJsonValidationErrors('oficio');
        $this->postJson('/reporte/bajas/enviar', $f + ['oficio' => 'OF-045-2026'])->assertOk()->assertJsonPath('cantidad', 1);
        $this->assertSame('ENVIADO', $pendiente->fresh()->tramiteBaja);
        $this->assertSame('OF-045-2026', $pendiente->fresh()->oficioBaja);
        $this->assertSame('PENDIENTE', $fuera->fresh()->tramiteBaja);
        $this->postJson('/reporte/bajas/enviar', $f + ['oficio' => 'OF-046'])->assertUnprocessable();
    }

    public function test_mal_estado_responsable_y_resumen(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $b = $this->bien(['cbi' => 'MALO-01']);
        $buena = Estado::create(['nombre' => 'BUENO']);
        $this->bien(['cbi' => 'BUENO-01', 'idEstado' => $buena->idEstado]);
        $p = Personal::create(['apellido' => 'Quispe', 'nombre' => 'Ana', 'dni' => '12345678', 'st_registro' => true]);
        $b->custodias()->create(['idPersonal' => $p->idPersonal, 'vigente' => true, 'fechaInicio' => now(), 'fechaRegistro' => now()]);
        $q = '?id_programa_estudio=' . $this->programa->idProgramaEstudio;

        $this->get('/reporte/imprimir' . $q . '&tipo=mal-estado')->assertSee('MALO-01')->assertDontSee('BUENO-01');
        $this->get('/reporte/imprimir' . $q . '&tipo=responsable')->assertSee('QUISPE, ANA')->assertSee('SIN RESPONSABLE ASIGNADO')->assertSee('BUENO-01');
        $this->getJson('/reporte/resumen' . $q . '&tipo=responsable&id_personal=' . $p->idPersonal)->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('opciones.responsables.0.nombre', 'Quispe, Ana');
        $this->get('/reporte/imprimir' . $q . '&tipo=incidencias')->assertOk();
        $this->get('/reporte/imprimir' . $q . '&tipo=prestamos')->assertOk();
    }

    public function test_exige_unidad_y_respeta_el_alcance_del_usuario(): void
    {
        $this->get('/reporte/imprimir?tipo=bajas')->assertStatus(302);
        $actor = $this->actor('COORDINADOR DE AREA', $this->programa);
        $this->withAuthenticatedSession(['idUsuario' => $actor->idUsuario]);
        $this->get('/reporte/imprimir?tipo=bajas')->assertStatus(422);
        $this->get('/reporte/imprimir?tipo=bajas&id_programa_estudio=' . $this->ajeno->idProgramaEstudio)->assertNotFound();
        $this->get('/reporte/imprimir?tipo=bajas&id_programa_estudio=' . $this->programa->idProgramaEstudio)->assertOk();
        $this->get('/reporte/imprimir?tipo=inexistente&id_programa_estudio=' . $this->programa->idProgramaEstudio)->assertStatus(302);
    }

    public function test_grupos_en_orden_natural_y_sin_grupo_al_final(): void
    {
        $s = app(ReporteBienesService::class);
        $f = fn ($g) => ['grupo' => $g, 'x' => 1];
        $r = $s->seccionar(collect([$f('MAQUINA 10'), $f(null), $f('MAQUINA 2'), $f('Maquina 1')]));
        $this->assertSame(['MAQUINA 1', 'MAQUINA 2', 'MAQUINA 10', 'OTROS EQUIPOS'], array_column($r, 'titulo'));
        $this->assertSame([1, 2, 3, 4], [$r[0]['filas'][0]['n'], $r[1]['filas'][0]['n'], $r[2]['filas'][0]['n'], $r[3]['filas'][0]['n']]);
    }
}
