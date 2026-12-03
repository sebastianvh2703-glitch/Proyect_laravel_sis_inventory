<?php

namespace Tests\Feature;

use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PerfilContactoTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_actualiza_su_correo_y_telefono(): void
    {
        $usuario = $this->crearUsuario();
        $this->autenticar($usuario);

        $this->postJson('/perfil/contacto', [
            'email' => 'propio@example.test',
            'telefono' => '999111222',
        ])->assertOk()
            ->assertJsonPath('perfil.email', 'propio@example.test')
            ->assertJsonPath('perfil.telefono', '999111222');

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $usuario->idPersonal,
            'email' => 'propio@example.test',
            'telefono' => '999111222',
            'idUsuarioModifica' => $usuario->idUsuario,
        ]);
    }

    public function test_consulta_de_perfil_devuelve_solo_los_datos_de_contacto_del_usuario_actual(): void
    {
        $usuario = $this->crearUsuario();
        $usuario->personal->update(['email' => 'propio@example.test', 'telefono' => '900000000']);
        $this->autenticar($usuario);

        $this->getJson('/perfil/contacto')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['perfil' => ['email' => 'propio@example.test', 'telefono' => '900000000']]);
    }

    public function test_correo_propio_no_produce_un_falso_conflicto_de_unicidad(): void
    {
        $usuario = $this->crearUsuario();
        $usuario->personal->update(['email' => 'propio@example.test']);
        $this->autenticar($usuario);

        $this->postJson('/perfil/contacto', ['email' => ' propio@example.test '])
            ->assertOk()
            ->assertJsonPath('perfil.email', 'propio@example.test');
    }

    public function test_correo_invalido_o_duplicado_se_rechaza_sin_cambios(): void
    {
        $usuario = $this->crearUsuario();
        $otro = $this->crearUsuario();
        $usuario->personal->update(['email' => 'inicial@example.test', 'telefono' => '900000001']);
        $otro->personal->update(['email' => 'ocupado@example.test']);
        $this->autenticar($usuario);

        $this->postJson('/perfil/contacto', [
            'email' => 'no-es-correo',
            'telefono' => '900000002',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/perfil/contacto', [
            'email' => 'ocupado@example.test',
            'telefono' => '900000003',
        ])->assertUnprocessable()->assertJsonValidationErrors('email')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $usuario->idPersonal,
            'email' => 'inicial@example.test',
            'telefono' => '900000001',
        ]);
    }

    public function test_email_de_personal_eliminado_logicamente_sigue_reservado(): void
    {
        $usuario = $this->crearUsuario();
        $reservante = $this->crearUsuario();
        $reservante->personal->update(['email' => 'reservado@example.test']);
        $reservante->personal->delete();
        $this->autenticar($usuario);

        $this->postJson('/perfil/contacto', [
            'email' => 'reservado@example.test',
            'telefono' => '900000011',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseHas('personales', ['idPersonal' => $usuario->idPersonal, 'email' => null, 'telefono' => null]);
        $this->assertSoftDeleted('personales', ['idPersonal' => $reservante->idPersonal]);
    }

    public function test_longitudes_maximas_y_campos_vacios_se_validan_sin_actualizaciones_parciales(): void
    {
        $usuario = $this->crearUsuario();
        $usuario->personal->update(['email' => 'antes@example.test', 'telefono' => '900000012']);
        $this->autenticar($usuario);
        $emailLargo = str_repeat('a', 63) . '@' . str_repeat('b', 30) . '.' . str_repeat('c', 10) . '.test';

        $this->postJson('/perfil/contacto', ['email' => $emailLargo, 'telefono' => '900000013'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/perfil/contacto', ['email' => 'valido@example.test', 'telefono' => str_repeat('9', 21)])
            ->assertUnprocessable()->assertJsonValidationErrors('telefono');

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $usuario->idPersonal,
            'email' => 'antes@example.test',
            'telefono' => '900000012',
        ]);

        $this->postJson('/perfil/contacto', ['email' => '   ', 'telefono' => '   '])
            ->assertOk()->assertJsonPath('perfil.email', null)->assertJsonPath('perfil.telefono', null);
        $this->assertDatabaseHas('personales', ['idPersonal' => $usuario->idPersonal, 'email' => null, 'telefono' => null]);
    }

    public function test_valores_no_escalares_se_rechazan_sin_cambios_parciales(): void
    {
        $usuario = $this->crearUsuario();
        $usuario->personal->update(['email' => 'antes@example.test', 'telefono' => '900000014']);
        $this->autenticar($usuario);

        $this->postJson('/perfil/contacto', ['email' => ['malicioso@example.test'], 'telefono' => ['900000015']])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'telefono'])
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $usuario->idPersonal,
            'email' => 'antes@example.test',
            'telefono' => '900000014',
        ]);
    }

    public function test_payload_solo_con_campos_prohibidos_se_rechaza_sin_cambios(): void
    {
        $usuario = $this->crearUsuario();
        $usuario->personal->update(['email' => 'antes@example.test', 'telefono' => '900000016']);
        $this->autenticar($usuario);

        $this->postJson('/perfil/contacto', [
            'idUsuario' => $usuario->idUsuario,
            'idPersonal' => $usuario->idPersonal,
            'nombre' => 'No permitido',
            'direccion' => 'No permitida',
            'st_registro' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('perfil')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $usuario->idPersonal,
            'email' => 'antes@example.test',
            'telefono' => '900000016',
            'nombre' => 'Prueba',
            'direccion' => null,
            'st_registro' => true,
        ]);
    }

    public function test_colision_sqlite_del_indice_email_devuelve_error_seguro_y_revierte_la_transaccion(): void
    {
        $usuario = $this->crearUsuario();
        $otro = $this->crearUsuario();
        $this->autenticar($usuario);
        $nombreTrigger = 'perfil_contacto_colision_email';
        $idObjetivo = (int) $usuario->idPersonal;
        $idOtro = (int) $otro->idPersonal;
        DB::statement("CREATE TRIGGER {$nombreTrigger} BEFORE UPDATE OF email ON personales WHEN NEW.idPersonal = {$idObjetivo} BEGIN UPDATE personales SET email = NEW.email WHERE idPersonal = {$idOtro}; END");

        try {
            $respuesta = $this->postJson('/perfil/contacto', [
                'email' => 'correo-privado@example.test',
                'telefono' => '900000017',
            ]);

            $respuesta->assertUnprocessable()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('errors.email.0', 'Este correo electrónico ya está registrado.')
                ->assertDontSee('correo-privado@example.test')
                ->assertDontSee('UNIQUE constraint failed');

            $this->assertDatabaseHas('personales', ['idPersonal' => $idObjetivo, 'email' => null, 'telefono' => null]);
            $this->assertDatabaseHas('personales', ['idPersonal' => $idOtro, 'email' => null]);
        } finally {
            DB::statement("DROP TRIGGER IF EXISTS {$nombreTrigger}");
        }
    }

    public function test_ids_y_campos_protegidos_enviados_por_el_navegador_no_alteran_otros_datos(): void
    {
        $usuario = $this->crearUsuario();
        $otro = $this->crearUsuario();
        $datosAntes = $usuario->personal->only(['nombre', 'apellido', 'direccion', 'st_registro', 'dni']);
        $documentoAntes = $usuario->personal->documentoIdentidad->only(['idTipoDocumento', 'numeroDocumento']);
        $this->autenticar($usuario);

        $this->postJson('/perfil/contacto', [
            'idUsuario' => $otro->idUsuario,
            'idPersonal' => $otro->idPersonal,
            'email' => 'actualizado@example.test',
            'telefono' => '900000004',
            'nombre' => 'Nombre manipulado',
            'apellido' => 'Apellido manipulado',
            'direccion' => 'Dirección manipulada',
            'dni' => '11111111',
            'idTipoDocumento' => 2,
            'numeroDocumento' => 'AB-999',
            'st_registro' => false,
            'idRol' => $otro->idRol,
            'permisos' => ['administrar'],
            'programas' => [999999],
        ])->assertOk();

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $usuario->idPersonal,
            'email' => 'actualizado@example.test',
            'telefono' => '900000004',
            'nombre' => $datosAntes['nombre'],
            'apellido' => $datosAntes['apellido'],
            'direccion' => $datosAntes['direccion'],
            'st_registro' => $datosAntes['st_registro'],
        ]);
        $this->assertDatabaseHas('personales', [
            'idPersonal' => $otro->idPersonal,
            'email' => null,
            'telefono' => null,
        ]);
        $this->assertSame($documentoAntes, $usuario->personal->fresh()->documentoIdentidad->only(['idTipoDocumento', 'numeroDocumento']));
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $usuario->idUsuario, 'idPersonal' => $usuario->idPersonal, 'idRol' => $usuario->idRol]);
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $otro->idUsuario, 'idPersonal' => $otro->idPersonal, 'idRol' => $otro->idRol]);
    }

    public function test_cuenta_o_personal_inactivo_o_eliminado_no_puede_actualizar_perfil(): void
    {
        foreach (['usuario_inactivo', 'usuario_eliminado', 'personal_inactivo', 'personal_eliminado', 'rol_inactivo', 'rol_eliminado'] as $caso) {
            $usuario = $this->crearUsuario();
            $personal = $usuario->personal;
            $this->withSession(['idUsuario' => $usuario->idUsuario]);

            match ($caso) {
                'usuario_inactivo' => $usuario->update(['st_registro' => false]),
                'usuario_eliminado' => $usuario->delete(),
                'personal_inactivo' => $personal->update(['st_registro' => false]),
                'personal_eliminado' => $personal->delete(),
                'rol_inactivo' => $usuario->rol->update(['st_registro' => false]),
                'rol_eliminado' => $usuario->rol->delete(),
            };

            $this->postJson('/perfil/contacto', [
                'email' => $caso . '@example.test',
                'telefono' => '900000005',
            ])->assertRedirect('/');

            $this->assertDatabaseMissing('personales', [
                'idPersonal' => $usuario->idPersonal,
                'email' => $caso . '@example.test',
            ]);
        }
    }

    public function test_usuario_habilitado_sin_personal_vigente_no_crea_ni_restaura_personal(): void
    {
        $usuario = $this->crearUsuario();
        $personal = $usuario->personal;
        $this->autenticar($usuario);
        $personal->delete();

        $this->postJson('/perfil/contacto', [
            'email' => 'no-restaurar@example.test',
            'telefono' => '900000006',
        ])->assertRedirect('/');

        $this->assertSoftDeleted('personales', ['idPersonal' => $personal->idPersonal]);
        $this->assertDatabaseMissing('personales', ['email' => 'no-restaurar@example.test']);
    }

    public function test_perfil_no_amplia_el_acceso_del_coordinador_al_modulo_personal(): void
    {
        $coordinador = $this->crearUsuario('Coordinador de Area');
        $this->autenticar($coordinador);

        $this->postJson('/perfil/contacto', [
            'email' => 'coordinador@example.test',
            'telefono' => '900000007',
        ])->assertOk();

        $this->postJson('/personal/editar', [
            'id' => $coordinador->idPersonal,
            'email' => 'desde-crud@example.test',
            'apellido' => $coordinador->personal->apellido,
            'nombre' => $coordinador->personal->nombre,
        ])->assertForbidden();

        $this->assertDatabaseHas('personales', [
            'idPersonal' => $coordinador->idPersonal,
            'email' => 'coordinador@example.test',
        ]);
    }

    public function test_asistente_puede_editar_su_perfil_sin_acceder_al_modulo_personal(): void
    {
        foreach (['Asistente de Sala', 'Consulta'] as $rol) {
            $usuario = $this->crearUsuario($rol);
            $this->withSession(['idUsuario' => $usuario->idUsuario]);

            $this->postJson('/perfil/contacto', ['telefono' => '900000008'])->assertOk();
            $this->getJson('/personal/listar')->assertOk()->assertJsonPath('listar', []);
        }
    }

    public function test_cierre_de_sesion_y_login_existentes_no_se_alteran_por_el_perfil(): void
    {
        $usuario = $this->crearUsuario();
        $this->autenticar($usuario);
        $this->get('/salir')->assertRedirect('/');
        $this->get('/home')->assertRedirect('/');
    }

    public function test_respuesta_de_sesion_no_autorizada_tambien_es_no_store(): void
    {
        $this->getJson('/perfil/contacto')
            ->assertRedirect('/')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    private function crearUsuario(string $nombreRol = 'Administrador'): Usuario
    {
        static $dni = 87000000;
        $rol = Rol::firstOrCreate(
            ['nombreRol' => $nombreRol],
            ['descripcion' => 'Rol de prueba de perfil', 'st_registro' => true]
        );
        $personal = Personal::create([
            'apellido' => 'Perfil',
            'nombre' => 'Prueba',
            'dni' => (string) $dni++,
            'st_registro' => true,
        ]);

        return Usuario::create([
            'nickname' => 'perfil' . $personal->idPersonal,
            'password' => 'password-de-prueba',
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => true,
        ]);
    }

    private function autenticar(Usuario $usuario): void
    {
        $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
    }
}
