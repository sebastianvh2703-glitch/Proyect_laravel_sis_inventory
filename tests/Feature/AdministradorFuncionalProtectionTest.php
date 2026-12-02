<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdministradorFuncionalProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrador_no_puede_desactivar_su_personal_si_es_el_ultimo_funcional(): void
    {
        $administrador = $this->crearUsuario('Administrador');
        $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario])
            ->postJson('/personal/eliminar', ['id_personal' => $administrador->idPersonal])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La operación no se puede completar porque dejaría el sistema sin un Administrador funcional.');

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $administrador->idPersonal,
            'st_registro' => true,
        ]);
        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administrador->idUsuario,
            'st_registro' => true,
        ]);
    }

    public function test_no_se_puede_cambiar_el_rol_del_ultimo_administrador_por_peticion_directa(): void
    {
        $administrador = $this->crearUsuario('Administrador');
        $programa = $this->crearPrograma();
        $coordinador = $this->crearRol('Coordinador de Area');
        $asistente = $this->crearRol('Asistente de Sala');
        $consulta = $this->crearRol('Consulta');
        $sesion = $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario]);

        foreach ([$coordinador, $asistente, $consulta] as $rol) {
            $sesion->postJson('/usuario/editar', [
                'id' => $administrador->idUsuario,
                'nickname' => $administrador->nickname,
                'idPersonal' => $administrador->idPersonal,
                'idRol' => $rol->idRol,
                'programas' => [$programa->idProgramaEstudio],
            ])
                ->assertStatus(422)
                ->assertJsonPath('message', 'La operación no se puede completar porque dejaría el sistema sin un Administrador funcional.');

            $this->assertDatabaseHas('usuarios', [
                'idUsuario' => $administrador->idUsuario,
                'idRol' => $administrador->idRol,
                'st_registro' => true,
            ]);
        }
    }

    public function test_no_se_puede_desactivar_el_ultimo_administrador_desde_usuarios(): void
    {
        $administrador = $this->crearUsuario('Administrador');
        $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario])
            ->postJson('/usuario/eliminar', ['id_usuario' => $administrador->idUsuario])
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se puede desactivar el último Administrador activo.');

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administrador->idUsuario,
            'st_registro' => true,
        ]);
    }

    public function test_se_puede_desactivar_un_administrador_si_permanece_otro_funcional(): void
    {
        $administradorActual = $this->crearUsuario('Administrador');
        $administradorObjetivo = $this->crearUsuario('Administrador');

        $this->withAuthenticatedSession(['idUsuario' => $administradorActual->idUsuario])
            ->postJson('/usuario/eliminar', ['id_usuario' => $administradorObjetivo->idUsuario])
            ->assertOk()
            ->assertJsonPath('activo', false);

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administradorActual->idUsuario,
            'st_registro' => true,
        ]);
        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administradorObjetivo->idUsuario,
            'st_registro' => false,
        ]);
    }

    public function test_se_puede_desactivar_el_personal_de_un_administrador_si_otro_funcional_permanece(): void
    {
        $administradorActual = $this->crearUsuario('Administrador');
        $administradorObjetivo = $this->crearUsuario('Administrador');

        $this->withAuthenticatedSession(['idUsuario' => $administradorActual->idUsuario])
            ->postJson('/personal/eliminar', ['id_personal' => $administradorObjetivo->idPersonal])
            ->assertOk()
            ->assertJsonPath('activo', false);

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $administradorObjetivo->idPersonal,
            'st_registro' => false,
        ]);
        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administradorObjetivo->idUsuario,
            'st_registro' => false,
        ]);
        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administradorActual->idUsuario,
            'st_registro' => true,
        ]);
    }

    public function test_se_puede_cambiar_el_rol_de_un_administrador_si_permanece_otro_funcional(): void
    {
        $administradorActual = $this->crearUsuario('Administrador');
        $administradorObjetivo = $this->crearUsuario('Administrador');
        $programa = $this->crearPrograma();
        $coordinador = $this->crearRol('Coordinador de Area');

        $this->withAuthenticatedSession(['idUsuario' => $administradorActual->idUsuario])
            ->postJson('/usuario/editar', [
                'id' => $administradorObjetivo->idUsuario,
                'nickname' => $administradorObjetivo->nickname,
                'idPersonal' => $administradorObjetivo->idPersonal,
                'idRol' => $coordinador->idRol,
                'programas' => [$programa->idProgramaEstudio],
            ])
            ->assertOk();

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administradorObjetivo->idUsuario,
            'idRol' => $coordinador->idRol,
            'st_registro' => true,
        ]);
        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administradorActual->idUsuario,
            'idRol' => $administradorActual->idRol,
            'st_registro' => true,
        ]);
    }

    public function test_cuentas_inactivas_o_borradas_no_cuentan_como_administradores_funcionales(): void
    {
        $administrador = $this->crearUsuario('Administrador');

        $usuarioInactivo = $this->crearUsuario('Administrador');
        $usuarioInactivo->update(['st_registro' => false]);

        $personalInactivo = $this->crearUsuario('Administrador');
        $personalInactivo->personal->update(['st_registro' => false]);

        $personalEliminado = $this->crearUsuario('Administrador');
        $personalEliminado->personal->delete();

        $usuarioEliminado = $this->crearUsuario('Administrador');
        $usuarioEliminado->delete();

        $rolInactivo = $this->crearRol('administrador');
        $rolInactivo->update(['st_registro' => false]);
        $this->crearUsuarioConRol($rolInactivo);

        $rolEliminado = $this->crearRol('ADMINISTRADOR ');
        $rolEliminado->delete();
        $this->crearUsuarioConRol($rolEliminado);

        $this->withAuthenticatedSession(['idUsuario' => $administrador->idUsuario])
            ->postJson('/usuario/eliminar', ['id_usuario' => $administrador->idUsuario])
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se puede desactivar el último Administrador activo.');

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $administrador->idUsuario,
            'st_registro' => true,
        ]);
    }

    private function crearUsuario(string $nombreRol): Usuario
    {
        return $this->crearUsuarioConRol($this->crearRol($nombreRol));
    }

    private function crearUsuarioConRol(Rol $rol): Usuario
    {
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Usuario ' . Str::random(6),
            'st_registro' => true,
        ]);

        return Usuario::create([
            'nickname' => Str::lower(Str::random(16)),
            'password' => Str::random(24),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => true,
        ]);
    }

    private function crearRol(string $nombre): Rol
    {
        return Rol::firstOrCreate(
            ['nombreRol' => $nombre],
            ['descripcion' => 'Rol de prueba', 'st_registro' => true]
        );
    }

    private function crearPrograma(): Programa_Estudio
    {
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución de prueba ' . Str::random(6),
        ]);

        return Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de prueba ' . Str::random(6),
            'st_registro' => true,
        ]);
    }
}
