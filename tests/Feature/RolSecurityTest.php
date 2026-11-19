<?php

namespace Tests\Feature;

use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RolSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_coordinador_puede_consultar_roles_pero_no_realizar_ninguna_escritura(): void
    {
        $rolObjetivo = Rol::create(['nombreRol' => 'Rol de prueba']);
        $this->withAuthenticatedSession(['nomRol' => 'Coordinador de Area'])
            ->getJson('/rol/listar')
            ->assertOk()
            ->assertJsonFragment(['idRol' => $rolObjetivo->idRol]);

        $this->withAuthenticatedSession(['nomRol' => 'Coordinador de Area'])
            ->getJson('/rol/obtener?idRol=' . $rolObjetivo->idRol)
            ->assertOk();

        $this->assertEscriturasRechazadas('Coordinador de Area', $rolObjetivo);
        $this->assertDatabaseHas('roles', ['idRol' => $rolObjetivo->idRol, 'nombreRol' => 'Rol de prueba', 'st_registro' => true]);
    }

    public function test_asistente_y_consulta_solo_pueden_listar_roles(): void
    {
        $rolObjetivo = Rol::create(['nombreRol' => 'Rol de lectura']);

        foreach (['Asistente de Sala', 'Consulta'] as $rolUsuario) {
            $this->withAuthenticatedSession(['nomRol' => $rolUsuario])
                ->getJson('/rol/listar')
                ->assertOk()
                ->assertJsonFragment(['idRol' => $rolObjetivo->idRol]);

            $this->postJson('/rol/agregar', [
                'nombreRol' => 'No autorizado ' . Str::random(5),
                'descripcion' => 'No debe crearse',
            ])->assertForbidden();
            $this->postJson('/rol/editar', [
                'idRol' => $rolObjetivo->idRol,
                'nombreRol' => 'Rol modificado',
                'descripcion' => 'No debe cambiar',
            ])->assertForbidden();
            $this->postJson('/rol/eliminar', ['idRol' => $rolObjetivo->idRol])->assertForbidden();
        }

        $this->assertDatabaseHas('roles', ['idRol' => $rolObjetivo->idRol, 'nombreRol' => 'Rol de lectura', 'st_registro' => true]);
    }

    public function test_administrador_puede_crear_editar_y_desactivar_rol_personalizado_no_asignado(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $this->postJson('/rol/agregar', [
                'nombreRol' => 'Rol personalizado',
                'descripcion' => 'Rol administrable',
            ])->assertOk();

        $rol = Rol::where('nombreRol', 'Rol personalizado')->firstOrFail();

        $this->postJson('/rol/editar', [
                'idRol' => $rol->idRol,
                'nombreRol' => 'Rol personalizado editado',
                'descripcion' => 'Actualizado',
            ])->assertOk();

        $this->postJson('/rol/eliminar', ['idRol' => $rol->idRol])->assertOk();

        $this->assertDatabaseHas('roles', [
            'idRol' => $rol->idRol,
            'nombreRol' => 'Rol personalizado editado',
            'st_registro' => false,
        ]);
    }

    public function test_administrador_no_puede_modificar_ni_desactivar_roles_del_sistema(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        foreach ([
            'Administrador',
            'Coordinador de Area',
            'Asistente de Sala',
            'Consulta',
        ] as $nombre) {
            $rol = Rol::firstOrCreate(['nombreRol' => $nombre], ['st_registro' => true]);

            $this->postJson('/rol/editar', [
                    'idRol' => $rol->idRol,
                    'nombreRol' => $nombre . ' renombrado',
                    'descripcion' => 'Intento de cambio',
                ])->assertStatus(409);

            $this->postJson('/rol/eliminar', ['idRol' => $rol->idRol])->assertStatus(409);

            $this->assertDatabaseHas('roles', [
                'idRol' => $rol->idRol,
                'nombreRol' => $nombre,
                'st_registro' => true,
            ]);
        }
    }

    public function test_administrador_no_puede_modificar_ni_desactivar_rol_asignado_a_cuenta_activa(): void
    {
        $rol = Rol::create(['nombreRol' => 'Rol asignado']);
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Cuenta activa',
            'dni' => (string) random_int(10000000, 99999999),
        ]);
        $usuario = Usuario::create([
            'nickname' => Str::lower(Str::random(16)),
            'password' => Str::random(24),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/rol/editar', [
                'idRol' => $rol->idRol,
                'nombreRol' => 'Rol reasignado',
                'descripcion' => 'No debe cambiar',
            ])->assertStatus(409);

        $this->postJson('/rol/eliminar', ['idRol' => $rol->idRol])->assertStatus(409);

        $this->assertDatabaseHas('roles', ['idRol' => $rol->idRol, 'nombreRol' => 'Rol asignado', 'st_registro' => true]);
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $usuario->idUsuario, 'st_registro' => true]);
    }

    public function test_ids_manipulados_y_nombres_reservados_no_permiten_eludir_protecciones(): void
    {
        $sistema = Rol::create(['nombreRol' => 'Administrador']);
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Cuenta activa',
            'dni' => (string) random_int(10000000, 99999999),
        ]);
        Usuario::create([
            'nickname' => Str::lower(Str::random(16)),
            'password' => Str::random(24),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $sistema->idRol,
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/rol/editar', [
                'idRol' => 999999,
                'nombreRol' => 'Otro rol',
            ])->assertNotFound();

        $this->postJson('/rol/eliminar', ['idRol' => 999999])->assertNotFound();

        foreach (['Administrador', 'COORDINADOR', 'Asistente de Sala', 'Consulta'] as $nombre) {
            $this->postJson('/rol/agregar', [
                    'nombreRol' => ' ' . $nombre . ' ',
                    'descripcion' => 'Nombre reservado',
                ])->assertUnprocessable()
                ->assertJsonValidationErrors('nombreRol');
        }

        $this->assertDatabaseHas('roles', ['idRol' => $sistema->idRol, 'nombreRol' => 'Administrador', 'st_registro' => true]);
    }

    private function assertEscriturasRechazadas(string $rolUsuario, Rol $rol): void
    {
        $this->withAuthenticatedSession(['nomRol' => $rolUsuario]);
        $this->postJson('/rol/agregar', [
                'nombreRol' => 'No autorizado ' . Str::random(5),
                'descripcion' => 'No debe crearse',
            ])->assertForbidden();

        $this->postJson('/rol/editar', [
                'idRol' => $rol->idRol,
                'nombreRol' => 'Rol modificado',
                'descripcion' => 'No debe cambiar',
            ])->assertForbidden();

        $this->postJson('/rol/eliminar', ['idRol' => $rol->idRol])->assertForbidden();

        $this->postJson('/rol/editar', [
            'idRol' => 999999,
            'nombreRol' => 'ID manipulado',
            'descripcion' => 'No debe procesarse',
        ])->assertForbidden();
        $this->postJson('/rol/eliminar', ['idRol' => 999999])->assertForbidden();
    }
}
