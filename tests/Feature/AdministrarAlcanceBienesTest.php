<?php

namespace Tests\Feature;

use App\Models\Dependencia;
use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdministrarAlcanceBienesTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $administrador;
    private Usuario $usuarioDestino;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $this->administrador = Usuario::with(['personal', 'rol'])->findOrFail((int) session('idUsuario'));
        $this->usuarioDestino = $this->crearUsuarioDestino();
    }

    public function test_guardar_conserva_relacion_historica_inactiva_sin_acceso_operativo(): void
    {
        $dependencia = $this->crearDependencia(false);
        $this->crearRelacion($dependencia, true, '2026-01-02 03:04:05');

        $this->guardar([])->assertOk();

        $this->assertDatabaseHas('usuario_dependencias', [
            'idUsuario' => $this->usuarioDestino->idUsuario,
            'idDependencia' => $dependencia->idDependencia,
            'acceso' => false,
            'idUsuarioCrea' => $this->administrador->idUsuario,
            'fechaCrea' => '2026-01-02 03:04:05',
        ]);
        $this->assertNotContains($dependencia->idDependencia, app(\App\Services\AlcanceOrganizacional::class)->idsDependencias($this->usuarioDestino));
    }

    public function test_guardar_conserva_relacion_de_dependencia_eliminada_logicamente_sin_acceso_operativo(): void
    {
        $dependencia = $this->crearDependencia();
        $this->crearRelacion($dependencia, true, '2026-02-03 04:05:06');
        $dependencia->delete();

        $this->guardar([])->assertOk();

        $this->assertDatabaseHas('usuario_dependencias', [
            'idUsuario' => $this->usuarioDestino->idUsuario,
            'idDependencia' => $dependencia->idDependencia,
            'acceso' => false,
            'idUsuarioCrea' => $this->administrador->idUsuario,
            'fechaCrea' => '2026-02-03 04:05:06',
        ]);
        $this->assertNotContains($dependencia->idDependencia, app(\App\Services\AlcanceOrganizacional::class)->idsDependencias($this->usuarioDestino));
    }

    public function test_revocacion_de_dependencia_activa_se_conserva_y_no_sobrescribe_auditoria_de_creacion(): void
    {
        $dependencia = $this->crearDependencia();
        $this->crearRelacion($dependencia, true, '2026-03-04 05:06:07');

        $this->guardar([])->assertOk();

        $this->assertDatabaseHas('usuario_dependencias', [
            'idUsuario' => $this->usuarioDestino->idUsuario,
            'idDependencia' => $dependencia->idDependencia,
            'acceso' => false,
            'idUsuarioCrea' => $this->administrador->idUsuario,
            'fechaCrea' => '2026-03-04 05:06:07',
        ]);
    }

    public function test_nueva_relacion_activa_registra_el_actor_y_la_fecha_de_creacion(): void
    {
        $dependencia = $this->crearDependencia();

        $this->guardar([$dependencia->idDependencia])->assertOk();

        $this->assertDatabaseHas('usuario_dependencias', [
            'idUsuario' => $this->usuarioDestino->idUsuario,
            'idDependencia' => $dependencia->idDependencia,
            'acceso' => true,
            'idUsuarioCrea' => $this->administrador->idUsuario,
            'pcTerminalCrea' => '127.0.0.1',
        ]);
        $fecha = DB::table('usuario_dependencias')
            ->where('idUsuario', $this->usuarioDestino->idUsuario)
            ->where('idDependencia', $dependencia->idDependencia)
            ->value('fechaCrea');
        $this->assertNotNull($fecha);
    }

    public function test_consulta_muestra_solo_dependencias_activas_como_autorizaciones_vigentes(): void
    {
        $activa = $this->crearDependencia();
        $inactiva = $this->crearDependencia(false);
        $eliminada = $this->crearDependencia();
        $eliminada->delete();
        $this->crearRelacion($activa, true);
        $this->crearRelacion($inactiva, true);
        $this->crearRelacion($eliminada, true);

        $this->getJson('/alcances-bienes/obtener?idUsuario=' . $this->usuarioDestino->idUsuario)
            ->assertOk()
            ->assertJsonPath('dependencias', [$activa->idDependencia]);
    }

    public function test_no_se_puede_guardar_una_dependencia_inactiva_como_autorizacion(): void
    {
        $inactiva = $this->crearDependencia(false);

        $this->guardar([$inactiva->idDependencia])->assertUnprocessable();
        $this->assertDatabaseMissing('usuario_dependencias', [
            'idUsuario' => $this->usuarioDestino->idUsuario,
            'idDependencia' => $inactiva->idDependencia,
        ]);
    }

    public function test_respuesta_conserva_el_contrato_ajax_y_agrega_nombres_y_estado_de_relaciones(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678901',
            'nombre' => 'Institución de prueba del panel',
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de asignación visible',
            'st_registro' => true,
        ]);
        Usuario_Programaestudio::create([
            'idUsuario' => $this->usuarioDestino->idUsuario,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'acceso' => true,
            'idUsuarioCrea' => $this->administrador->idUsuario,
            'pcTerminalCrea' => 'fixture',
        ]);
        $activa = $this->crearDependencia();
        $historica = $this->crearDependencia(false);
        $this->crearRelacion($activa, true);
        $this->crearRelacion($historica, true);
        DB::table('usuario_permisos_bienes')->insert([
            'idUsuario' => $this->usuarioDestino->idUsuario,
            'accion' => 'prestar',
            'permitido' => true,
        ]);

        $this->getJson('/alcances-bienes/obtener?idUsuario=' . $this->usuarioDestino->idUsuario)
            ->assertOk()
            ->assertJsonPath('dependencias', [$activa->idDependencia])
            ->assertJsonPath('acciones', ['prestar'])
            ->assertJsonPath('programas', [$programa->idProgramaEstudio])
            ->assertJsonPath('programasAsignados', [$programa->idProgramaEstudio])
            ->assertJsonPath('programasDetalle.0.nombre', 'Programa de asignación visible')
            ->assertJsonPath('programasDetalle.0.estado', 'Activo')
            ->assertJsonPath('dependenciasHistoricas.0.nombre', $historica->nombre)
            ->assertJsonPath('dependenciasHistoricas.0.estado', 'Inactiva')
            ->assertJsonPath('cuentaHabilitada', true)
            ->assertJsonPath('rol', 'Asistente de Sala');
    }

    public function test_programas_detallados_del_administrador_son_asignaciones_reales_y_no_su_alcance_implicito(): void
    {
        $institucion = Institucion::create([
            'ruc' => '10987654321',
            'nombre' => 'Institución para alcance implícito',
        ]);
        $asignado = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa asignado al administrador',
            'st_registro' => true,
        ]);
        $sinAsignar = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa sin asignación individual',
            'st_registro' => true,
        ]);
        Usuario_Programaestudio::create([
            'idUsuario' => $this->administrador->idUsuario,
            'idProgramaEstudio' => $asignado->idProgramaEstudio,
            'acceso' => true,
            'idUsuarioCrea' => $this->administrador->idUsuario,
            'pcTerminalCrea' => 'fixture',
        ]);

        $respuesta = $this->getJson('/alcances-bienes/obtener?idUsuario=' . $this->administrador->idUsuario)
            ->assertOk()
            ->assertJsonPath('programasAsignados', [$asignado->idProgramaEstudio])
            ->assertJsonPath('programasDetalle.0.nombre', 'Programa asignado al administrador')
            ->assertJsonMissingPath('programasDetalle.1');

        $this->assertContains($asignado->idProgramaEstudio, $respuesta->json('programas'));
        $this->assertContains($sinAsignar->idProgramaEstudio, $respuesta->json('programas'));
    }

    public function test_endpoint_de_usuarios_publica_el_estado_real_de_cuenta_sin_cambiar_el_acceso(): void
    {
        $this->getJson('/alcances-bienes/usuarios')
            ->assertOk()
            ->assertJsonFragment([
                'idUsuario' => $this->administrador->idUsuario,
                'cuentaHabilitada' => true,
            ]);
    }

    public function test_panel_renderiza_la_estructura_accesible_y_los_grupos_de_acciones_existentes(): void
    {
        $this->get('/modulo/alcances-bienes')
            ->assertOk()
            ->assertSee('Ámbitos organizacionales y permisos funcionales')
            ->assertSee('Programas académicos')
            ->assertSee('Dependencias administrativas')
            ->assertSee('Bienes y movimientos')
            ->assertSee('Préstamos')
            ->assertSee('Incidencias y correcciones')
            ->assertSee('Confirmar y guardar')
            ->assertSee('aria-live="polite"', false);
    }

    private function guardar(array $dependencias)
    {
        return $this->postJson('/alcances-bienes/guardar', [
            'idUsuario' => $this->usuarioDestino->idUsuario,
            'dependencias' => $dependencias,
            'acciones' => [],
        ]);
    }

    private function crearUsuarioDestino(): Usuario
    {
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Alcance',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);

        return $this->createUserForPersonal($personal, 'Asistente de Sala', []);
    }

    private function crearDependencia(bool $activa = true): Dependencia
    {
        return Dependencia::create([
            'nombre' => 'Dependencia de prueba ' . Str::lower(Str::random(12)),
            'descripcion' => 'Fixture aislado de autorizaciones',
            'st_registro' => $activa,
        ]);
    }

    private function crearRelacion(Dependencia $dependencia, bool $acceso, string $fecha = '2026-01-01 00:00:00'): void
    {
        DB::table('usuario_dependencias')->insert([
            'idUsuario' => $this->usuarioDestino->idUsuario,
            'idDependencia' => $dependencia->idDependencia,
            'acceso' => $acceso,
            'idUsuarioCrea' => $this->administrador->idUsuario,
            'fechaCrea' => $fecha,
            'pcTerminalCrea' => 'fixture',
        ]);
    }
}
