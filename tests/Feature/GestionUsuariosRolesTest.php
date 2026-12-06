<?php

namespace Tests\Feature;

use App\Mail\CredencialesUsuario;
use App\Models\Dependencia;
use App\Models\Institucion;
use App\Models\NotificacionEntrega;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\SolicitudClave;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GestionUsuariosRolesTest extends TestCase
{
    use RefreshDatabase;

    private array $roles = [];
    private Programa_Estudio $p1;
    private Programa_Estudio $p2;
    private Usuario $admin;
    private Usuario $coord;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Administrador', 'Coordinador', 'Asistente', 'Consulta'] as $n) {
            $this->roles[$n] = Rol::create(['nombreRol' => $n]);
        }
        $inst = Institucion::create(['ruc' => '12345678998', 'nombre' => 'Inst']);
        $this->p1 = Programa_Estudio::create(['idInstitucion' => $inst->idInstitucion, 'nombre' => 'P1']);
        $this->p2 = Programa_Estudio::create(['idInstitucion' => $inst->idInstitucion, 'nombre' => 'P2']);
        $this->admin = $this->u('Administrador', 'adm');
        $this->coord = $this->u('Coordinador', 'coord', [$this->p1]);
    }

    private function u(string $rol, string $nick, array $programas = []): Usuario
    {
        static $n = 0;
        $n++;
        $u = Usuario::create([
            'nickname' => $nick, 'password' => Hash::make('clave-segura'), 'st_registro' => true,
            'idRol' => $this->roles[$rol]->idRol,
            'idPersonal' => Personal::create(['nombre' => 'N', 'apellido' => "A$n", 'dni' => str_pad((string) (50000000 + $n), 8, '0')])->idPersonal,
        ]);
        foreach ($programas as $p) {
            \App\Models\Usuario_Programaestudio::create(['idUsuario' => $u->idUsuario, 'idProgramaEstudio' => $p->idProgramaEstudio, 'acceso' => true]);
        }

        return $u;
    }

    private function como(Usuario $u): static
    {
        return $this->withSession(['idUsuario' => $u->idUsuario, 'nomRol' => $u->rol->nombreRol, 'rol' => $u->rol->nombreRol]);
    }

    private function alta(string $nick, array $extra = []): array
    {
        static $m = 0;
        $m++;

        return array_merge(['nickname' => $nick, 'password' => 'Temporal-2026', 'idRol' => $this->roles['Asistente']->idRol,
            'idPersonal' => Personal::create(['nombre' => 'X', 'apellido' => "Y$m", 'dni' => str_pad((string) (60000000 + $m), 8, '0')])->idPersonal], $extra);
    }

    public function test_coordinador_no_se_desactiva_ni_cambia_su_rol_ni_edita_sus_datos(): void
    {
        $this->como($this->coord)->postJson('/usuario/eliminar', ['id_usuario' => $this->coord->idUsuario])->assertForbidden();
        $this->como($this->coord)->postJson('/usuario/editar', ['id' => $this->coord->idUsuario, 'nickname' => 'x',
            'idPersonal' => $this->coord->idPersonal, 'idRol' => $this->coord->idRol])->assertForbidden();
        $fila = collect($this->como($this->coord)->getJson('/usuario/listar')->json('listar'))->firstWhere('idUsuario', $this->coord->idUsuario);
        $this->assertTrue($fila['permisos']['esPropio']);
        $this->assertNotSame('', $fila['permisos']['motivoEstado']);
    }

    public function test_administrador_no_se_desactiva_a_si_mismo_pero_si_a_otro_administrador(): void
    {
        $otro = $this->u('Administrador', 'adm2');
        $this->como($this->admin)->postJson('/usuario/eliminar', ['id_usuario' => $this->admin->idUsuario])->assertForbidden();
        $this->como($this->admin)->postJson('/usuario/eliminar', ['id_usuario' => $otro->idUsuario])->assertOk();
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $otro->idUsuario, 'st_registro' => false]);
        $this->como($this->admin)->postJson('/usuario/editar', ['id' => $this->admin->idUsuario, 'nickname' => 'adm',
            'idPersonal' => $this->admin->idPersonal, 'idRol' => $this->roles['Coordinador']->idRol])->assertStatus(422);
    }

    public function test_cuenta_compartida_no_se_edita_ni_desactiva_pero_se_le_quita_el_ambito_propio(): void
    {
        $compartida = $this->u('Asistente', 'comp', [$this->p1, $this->p2]);
        $this->como($this->coord)->postJson('/usuario/eliminar', ['id_usuario' => $compartida->idUsuario])->assertForbidden();
        $this->como($this->coord)->postJson('/usuario/accesos', ['idUsuario' => $compartida->idUsuario, 'programas' => []])->assertStatus(422);

        $this->como($this->coord)->postJson('/usuario/accesos', ['idUsuario' => $compartida->idUsuario,
            'programas' => [$this->p1->idProgramaEstudio]])->assertOk();
        // El programa ajeno se conserva.
        $this->assertDatabaseHas('usuario_programaestudios', ['idUsuario' => $compartida->idUsuario, 'idProgramaEstudio' => $this->p2->idProgramaEstudio, 'acceso' => true]);
    }

    public function test_coordinador_desactiva_y_cancela_pedidos_pendientes(): void
    {
        $asis = $this->u('Asistente', 'asis', [$this->p1]);
        SolicitudClave::create(['idUsuario' => $asis->idUsuario, 'estado' => 'PENDIENTE']);
        $this->como($this->coord)->postJson('/usuario/eliminar', ['id_usuario' => $asis->idUsuario])->assertOk();
        $this->assertDatabaseHas('solicitudes_clave', ['idUsuario' => $asis->idUsuario, 'estado' => 'DESCARTADA']);
    }

    public function test_limite_mensual_de_altas_del_coordinador(): void
    {
        config(['inventra.limite_altas_mensual' => 2]);
        foreach (['n1', 'n2'] as $n) {
            $this->como($this->coord)->postJson('/usuario/agregar', $this->alta($n, ['programas' => [$this->p1->idProgramaEstudio]]))->assertOk();
        }
        $this->como($this->coord)->postJson('/usuario/agregar', $this->alta('n3', ['programas' => [$this->p1->idProgramaEstudio]]))
            ->assertStatus(422)->assertJsonValidationErrors('limite');
        $this->assertSame(0, $this->como($this->coord)->getJson('/usuario/listar')->json('cupo.restantes'));

        $this->como($this->admin)->postJson('/usuario/accesos', ['idUsuario' => $this->coord->idUsuario,
            'programas' => [$this->p1->idProgramaEstudio], 'limiteAltas' => 3])->assertOk();
        $this->como($this->coord)->postJson('/usuario/agregar', $this->alta('n3', ['programas' => [$this->p1->idProgramaEstudio]]))->assertOk();
        $this->como($this->admin)->postJson('/usuario/agregar', $this->alta('n4', ['programas' => [$this->p1->idProgramaEstudio]]))->assertOk();
    }

    public function test_coordinador_solo_con_dependencia_puede_crear_con_ambito_de_dependencia(): void
    {
        $dep = Dependencia::create(['nombre' => 'Sala A', 'st_registro' => true]);
        $c = $this->u('Coordinador', 'coord-dep');
        DB::table('usuario_dependencias')->insert(['idUsuario' => $c->idUsuario, 'idDependencia' => $dep->idDependencia, 'acceso' => true, 'pcTerminalCrea' => 't', 'fechaCrea' => now(), 'idUsuarioCrea' => 1]);
        $this->como($c)->postJson('/usuario/agregar', $this->alta('con-dep', ['dependencias' => [$dep->idDependencia]]))->assertOk();
        $this->como($c)->postJson('/usuario/agregar', $this->alta('sin-ambito'))->assertStatus(422);
    }

    public function test_olvide_contrasena_avisa_al_coordinador_del_ambito_y_no_revela_si_existe(): void
    {
        $asis = $this->u('Asistente', 'asis', [$this->p1]);
        $respuesta = $this->postJson('/olvide-contrasena', ['nickname' => 'asis'])->assertOk()->json('men');
        $this->assertSame($respuesta, $this->postJson('/olvide-contrasena', ['nickname' => 'no-existe'])->assertOk()->json('men'));
        $this->postJson('/olvide-contrasena', ['nickname' => 'asis'])->assertOk();

        $this->assertSame(1, SolicitudClave::where('idUsuario', $asis->idUsuario)->count());
        $destinos = NotificacionEntrega::query()->pluck('idUsuario')->all();
        $this->assertSame([$this->coord->idUsuario], $destinos);
    }

    public function test_olvide_contrasena_sin_coordinador_va_a_administradores_y_se_restablece(): void
    {
        $sola = $this->u('Asistente', 'sola', [$this->p2]);
        $this->postJson('/olvide-contrasena', ['nickname' => 'sola'])->assertOk();
        $this->assertSame([$this->admin->idUsuario], NotificacionEntrega::query()->pluck('idUsuario')->all());

        $this->como($this->coord)->postJson('/usuario/restablecer', ['idUsuario' => $sola->idUsuario, 'password' => 'Nueva-Clave-1'])->assertForbidden();
        $this->como($this->admin)->postJson('/usuario/restablecer', ['idUsuario' => $sola->idUsuario, 'password' => 'Nueva-Clave-1'])->assertOk();
        $sola->refresh();
        $this->assertTrue(Hash::check('Nueva-Clave-1', $sola->password));
        $this->assertTrue($sola->debe_cambiar_password);
        $this->assertDatabaseHas('solicitudes_clave', ['idUsuario' => $sola->idUsuario, 'estado' => 'ATENDIDA']);
        $this->como($this->admin)->postJson('/usuario/restablecer', ['idUsuario' => $sola->idUsuario, 'password' => 'Otra-Clave-12'])->assertStatus(409);
    }

    public function test_asistente_y_consulta_no_gestionan_cuentas(): void
    {
        $a = $this->u('Asistente', 'a', [$this->p1]);
        $this->como($a)->getJson('/usuario/listar')->assertForbidden();
        $this->como($a)->postJson('/usuario/agregar', $this->alta('zz'))->assertForbidden();
    }
}
