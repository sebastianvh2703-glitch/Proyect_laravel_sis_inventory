<?php

namespace Tests\Feature;

use App\Mail\CredencialesUsuario;
use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class UsuarioAccesosCorreoTest extends TestCase
{
    use RefreshDatabase;

    private array $roles = [];
    private Programa_Estudio $programa;
    private Programa_Estudio $ajeno;
    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Administrador', 'Coordinador', 'Asistente', 'Consulta'] as $nombre) {
            $this->roles[$nombre] = Rol::create(['nombreRol' => $nombre]);
        }
        $institucion = Institucion::create(['ruc' => '12345678999', 'nombre' => 'Institución de accesos']);
        $this->programa = Programa_Estudio::create(['idInstitucion' => $institucion->idInstitucion, 'nombre' => 'Programa propio']);
        $this->ajeno = Programa_Estudio::create(['idInstitucion' => $institucion->idInstitucion, 'nombre' => 'Programa ajeno']);
        $this->admin = $this->usuario('Administrador', 'admin-accesos');
    }

    private function personal(?string $email = null): Personal
    {
        static $n = 0;
        $n++;

        return Personal::create(['nombre' => 'Persona', 'apellido' => "Número $n", 'dni' => str_pad((string) (40000000 + $n), 8, '0'), 'email' => $email]);
    }

    private function usuario(string $rol, string $nickname): Usuario
    {
        return Usuario::create([
            'nickname' => $nickname,
            'password' => Hash::make('clave-segura'),
            'idPersonal' => $this->personal()->idPersonal,
            'idRol' => $this->roles[$rol]->idRol,
            'st_registro' => true,
        ]);
    }

    private function como(Usuario $usuario): static
    {
        return $this->withSession(['idUsuario' => $usuario->idUsuario, 'nomRol' => $usuario->rol->nombreRol, 'rol' => $usuario->rol->nombreRol]);
    }

    private function alta(array $extra = []): array
    {
        return array_merge([
            'nickname' => 'cuenta-nueva',
            'password' => 'Temporal-2026',
            'idPersonal' => $this->personal('nuevo@example.test')->idPersonal,
            'idRol' => $this->roles['Asistente']->idRol,
        ], $extra);
    }

    public function test_administrador_crea_sin_accesos_y_envia_las_credenciales(): void
    {
        Mail::fake();

        $this->como($this->admin)->postJson('/usuario/agregar', $this->alta(['enviarCredenciales' => 1]))
            ->assertOk()->assertJsonPath('correo.estado', 'enviado');

        $nuevo = Usuario::where('nickname', 'cuenta-nueva')->firstOrFail();
        $this->assertTrue($nuevo->debe_cambiar_password);
        $this->assertSame(0, DB::table('usuario_catalogos')->where('idUsuario', $nuevo->idUsuario)->where('puede_editar', true)->count());
        Mail::assertSent(CredencialesUsuario::class, fn ($correo) => $correo->hasTo('nuevo@example.test') && $correo->nickname === 'cuenta-nueva');
        $this->assertStringContainsString('Temporal-2026', (new CredencialesUsuario('Persona', 'cuenta-nueva', 'Temporal-2026'))->render());
    }

    public function test_con_transporte_log_no_escribe_la_clave_ni_la_da_por_enviada(): void
    {
        config(['mail.default' => 'log']);
        Mail::fake();

        $this->como($this->admin)->postJson('/usuario/agregar', $this->alta(['enviarCredenciales' => 1]))
            ->assertOk()->assertJsonPath('correo.estado', 'no_configurado');
        Mail::assertNothingSent();
    }

    public function test_no_permite_enviar_si_el_personal_no_tiene_correo(): void
    {
        $this->como($this->admin)
            ->postJson('/usuario/agregar', $this->alta(['enviarCredenciales' => 1, 'idPersonal' => $this->personal()->idPersonal]))
            ->assertStatus(422)->assertJsonValidationErrors('enviarCredenciales');
    }

    public function test_editar_datos_conserva_programas_y_catalogos(): void
    {
        $destino = $this->usuario('Coordinador', 'coord-editado');
        Usuario_Programaestudio::create(['idUsuario' => $destino->idUsuario, 'idProgramaEstudio' => $this->programa->idProgramaEstudio, 'acceso' => true]);
        DB::table('usuario_catalogos')->insert(['idUsuario' => $destino->idUsuario, 'catalogo' => 'marca', 'puede_editar' => true]);

        $this->como($this->admin)->postJson('/usuario/editar', [
            'id' => $destino->idUsuario, 'nickname' => 'coord-renombrado',
            'idPersonal' => $destino->idPersonal, 'idRol' => $destino->idRol,
        ])->assertOk();

        $this->assertDatabaseHas('usuario_programaestudios', ['idUsuario' => $destino->idUsuario, 'acceso' => true]);
        $this->assertDatabaseHas('usuario_catalogos', ['idUsuario' => $destino->idUsuario, 'catalogo' => 'marca', 'puede_editar' => true]);
    }

    public function test_administrador_guarda_todos_los_accesos_en_un_paso(): void
    {
        $destino = $this->usuario('Coordinador', 'coord-accesos');

        $this->como($this->admin)->postJson('/usuario/accesos', [
            'idUsuario' => $destino->idUsuario,
            'programas' => [$this->programa->idProgramaEstudio],
            'dependencias' => [],
            'catalogos' => ['marca', 'rol'],
            'acciones' => ['trasladar'],
        ])->assertOk();

        $this->assertDatabaseHas('usuario_catalogos', ['idUsuario' => $destino->idUsuario, 'catalogo' => 'marca', 'puede_editar' => true]);
        $this->assertDatabaseHas('usuario_catalogos', ['idUsuario' => $destino->idUsuario, 'catalogo' => 'rol', 'puede_editar' => false]);
        $this->assertDatabaseHas('usuario_permisos_bienes', ['idUsuario' => $destino->idUsuario, 'accion' => 'trasladar', 'permitido' => true]);
        $this->como($this->admin)->getJson('/usuario/accesos?idUsuario=' . $destino->idUsuario)
            ->assertOk()->assertJsonPath('puedeAvanzado', true)->assertJsonPath('acciones', ['trasladar']);
    }

    public function test_coordinador_solo_asigna_programas_de_su_ambito(): void
    {
        $coordinador = $this->usuario('Coordinador', 'coord-limitado');
        $destino = $this->usuario('Asistente', 'asistente-limitado');
        foreach ([$coordinador, $destino] as $cuenta) {
            Usuario_Programaestudio::create(['idUsuario' => $cuenta->idUsuario, 'idProgramaEstudio' => $this->programa->idProgramaEstudio, 'acceso' => true]);
        }
        $base = ['idUsuario' => $destino->idUsuario, 'programas' => [$this->programa->idProgramaEstudio]];

        $this->como($coordinador)->getJson('/usuario/accesos?idUsuario=' . $destino->idUsuario)
            ->assertOk()->assertJsonPath('puedeAvanzado', false)->assertJsonCount(1, 'programas');
        $this->como($coordinador)->postJson('/usuario/accesos', $base + ['acciones' => ['trasladar']])->assertForbidden();
        $this->como($coordinador)->postJson('/usuario/accesos', $base + ['catalogos' => ['marca']])->assertForbidden();
        $this->como($coordinador)->postJson('/usuario/accesos', ['idUsuario' => $destino->idUsuario, 'programas' => [$this->ajeno->idProgramaEstudio]])
            ->assertStatus(422);
        $this->como($coordinador)->postJson('/usuario/accesos', ['idUsuario' => $this->admin->idUsuario, 'programas' => []])->assertForbidden();
        $this->como($coordinador)->postJson('/usuario/accesos', $base)->assertOk();
    }

    public function test_la_clave_enviada_obliga_a_cambiarla_antes_de_usar_el_sistema(): void
    {
        $usuario = $this->usuario('Asistente', 'primer-ingreso');
        $usuario->update(['debe_cambiar_password' => true]);

        $this->como($usuario)->get('/home')->assertRedirect(route('password.cambiar'));
        $this->como($usuario)->getJson('/notificaciones')->assertForbidden();
        $this->como($usuario)->get('/cambiar-contrasena')->assertOk();
        $this->como($usuario)->post('/cambiar-contrasena', ['actual' => 'otra', 'password' => 'Nueva-Clave-2026', 'password_confirmation' => 'Nueva-Clave-2026'])
            ->assertSessionHasErrors('actual');
        $this->como($usuario)->post('/cambiar-contrasena', ['actual' => 'clave-segura', 'password' => 'Nueva-Clave-2026', 'password_confirmation' => 'Nueva-Clave-2026'])
            ->assertRedirect('/home');

        $usuario->refresh();
        $this->assertFalse($usuario->debe_cambiar_password);
        $this->assertTrue(Hash::check('Nueva-Clave-2026', $usuario->password));
    }
}
