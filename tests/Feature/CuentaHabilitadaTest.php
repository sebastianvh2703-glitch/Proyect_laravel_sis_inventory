<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CuentaHabilitadaTest extends TestCase
{
    use RefreshDatabase;

    public function test_cuenta_habilitada_inicia_sesion_y_administrador_conserva_acceso_global(): void
    {
        [$usuario, $password] = $this->crearCuenta('Administrador');
        $programa = $this->crearPrograma();

        $this->iniciarSesion($usuario, $password)
            ->assertOk()
            ->assertJsonPath('success', 'exito');

        $this->get('/modulo/personales')->assertOk();
        $this->getJson('/programaestudio/obtener?id_programa_estudio=' . $programa->idProgramaEstudio)
            ->assertOk()
            ->assertJsonPath('programa.idProgramaEstudio', $programa->idProgramaEstudio);
    }

    public function test_coordinador_conserva_el_acceso_al_programa_asignado_y_no_accede_a_otro(): void
    {
        [$usuario, $password] = $this->crearCuenta('Coordinador de Area');
        $permitido = $this->crearPrograma('Programa permitido');
        $ajeno = $this->crearPrograma('Programa ajeno');
        Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $permitido->idProgramaEstudio,
            'acceso' => true,
        ]);

        $this->iniciarSesion($usuario, $password)
            ->assertOk()
            ->assertJsonPath('success', 'exito');

        $this->getJson('/programaestudio/obtener?id_programa_estudio=' . $permitido->idProgramaEstudio)
            ->assertOk();
        $this->getJson('/programaestudio/obtener?id_programa_estudio=' . $ajeno->idProgramaEstudio)
            ->assertForbidden();
    }

    public function test_usuario_inactivo_no_inicia_sesion_y_la_sesion_se_revoca_en_su_siguiente_peticion(): void
    {
        [$usuario, $password] = $this->crearCuenta('Administrador');
        $this->iniciarSesion($usuario, $password)->assertJsonPath('success', 'exito');

        $usuario->update(['st_registro' => false]);

        $this->get('/modulo/personales')->assertRedirect('/');
        $this->iniciarSesion($usuario, $password)
            ->assertJsonPath('success', "Tu usuario est\u{00E1} desactivado. Comun\u{00ED}cate con el administrador del sistema para solicitar su activaci\u{00F3}n.");
    }

    public function test_usuario_eliminado_logicamente_no_inicia_sesion_ni_conserva_sesion_existente(): void
    {
        [$usuario, $password] = $this->crearCuenta('Administrador');
        $this->iniciarSesion($usuario, $password)->assertJsonPath('success', 'exito');

        $usuario->delete();

        $this->get('/modulo/personales')->assertRedirect('/');
        $this->iniciarSesion($usuario, $password)
            ->assertJsonPath('success', "Tu usuario est\u{00E1} desactivado. Comun\u{00ED}cate con el administrador del sistema para solicitar su activaci\u{00F3}n.");
    }

    public function test_personal_inactivo_no_inicia_sesion_ni_conserva_sesion_existente(): void
    {
        [$usuario, $password, $personal] = $this->crearCuenta('Administrador');
        $this->iniciarSesion($usuario, $password)->assertJsonPath('success', 'exito');

        $personal->update(['st_registro' => false]);

        $this->get('/modulo/personales')->assertRedirect('/');
        $this->iniciarSesion($usuario, $password)
            ->assertJsonPath('success', "Tu usuario, rol o personal est\u{00E1} inactivo. Comun\u{00ED}cate con el administrador del sistema.");
    }

    public function test_personal_eliminado_logicamente_no_inicia_sesion_ni_conserva_sesion_existente(): void
    {
        [$usuario, $password, $personal] = $this->crearCuenta('Administrador');
        $this->iniciarSesion($usuario, $password)->assertJsonPath('success', 'exito');

        $personal->delete();

        $this->get('/modulo/personales')->assertRedirect('/');
        $this->iniciarSesion($usuario, $password)
            ->assertJsonPath('success', "Tu usuario, rol o personal est\u{00E1} inactivo. Comun\u{00ED}cate con el administrador del sistema.");
    }

    public function test_rol_inactivo_no_inicia_sesion_ni_conserva_sesion_existente(): void
    {
        [$usuario, $password, , $rol] = $this->crearCuenta('Administrador');
        $this->iniciarSesion($usuario, $password)->assertJsonPath('success', 'exito');

        $rol->update(['st_registro' => false]);

        $this->get('/modulo/personales')->assertRedirect('/');
        $this->iniciarSesion($usuario, $password)
            ->assertJsonPath('success', "Tu usuario, rol o personal est\u{00E1} inactivo. Comun\u{00ED}cate con el administrador del sistema.");
    }

    public function test_rol_eliminado_logicamente_no_inicia_sesion_ni_conserva_sesion_existente(): void
    {
        [$usuario, $password, , $rol] = $this->crearCuenta('Administrador');
        $this->iniciarSesion($usuario, $password)->assertJsonPath('success', 'exito');

        $rol->delete();

        $this->get('/modulo/personales')->assertRedirect('/');
        $this->iniciarSesion($usuario, $password)
            ->assertJsonPath('success', "Tu usuario, rol o personal est\u{00E1} inactivo. Comun\u{00ED}cate con el administrador del sistema.");
    }

    private function crearCuenta(string $nombreRol): array
    {
        $rol = Rol::create([
            'nombreRol' => $nombreRol,
            'descripcion' => 'Rol de prueba',
            'st_registro' => true,
        ]);
        $personal = Personal::create([
            'apellido' => 'Pruebas',
            'nombre' => 'Cuenta',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);
        $password = Str::random(24);
        $usuario = Usuario::create([
            'nickname' => Str::lower(Str::random(16)),
            'password' => $password,
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => true,
        ]);

        return [$usuario, $password, $personal, $rol];
    }

    private function crearPrograma(string $nombre = 'Programa de prueba'): Programa_Estudio
    {
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de prueba ' . Str::random(6),
        ]);

        return Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => $nombre . ' ' . Str::random(6),
        ]);
    }

    private function iniciarSesion(Usuario $usuario, string $password)
    {
        return $this->postJson('/login-usuario', [
            'nickname' => $usuario->nickname,
            'password' => $password,
        ]);
    }
}
