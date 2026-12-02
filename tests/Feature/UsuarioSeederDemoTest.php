<?php

namespace Tests\Feature;

use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PersonalSeeder;
use Database\Seeders\RolSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class UsuarioSeederDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_demo_solicita_contrasena_oculta_y_guarda_solo_el_hash(): void
    {
        (new RolSeeder())->run();
        (new PersonalSeeder())->run();
        $password = 'Demo-' . Str::random(32) . '!';

        $this->artisan('db:seed', ['--class' => UsuarioSeeder::class])
            ->expectsQuestion('Contraseña para admin de demostración (mínimo 12 caracteres)', $password)
            ->expectsQuestion('Repita la contraseña de demostración', $password)
            ->expectsOutput('Cuenta admin de demostración creada; la contraseña no se mostró ni se guardó en texto plano.')
            ->assertExitCode(0);

        $usuario = Usuario::where('nickname', 'admin')->firstOrFail();
        $this->assertTrue(Hash::check($password, $usuario->password));
        $this->assertNotSame($password, $usuario->password);
        $this->assertSame(1, Usuario::count());
    }

    public function test_seeders_de_personal_demo_no_generan_documentos_ficticios(): void
    {
        (new RolSeeder())->run();
        (new PersonalSeeder())->run();
        $personal = Personal::where('nombre', 'Administrador')->where('apellido', 'Sistema')->firstOrFail();

        $this->assertNull($personal->dni);
        $this->assertDatabaseMissing('documentos_personal', ['idPersonal' => $personal->idPersonal]);
    }

    public function test_conserva_admin_demo_existente_sin_pedir_ni_cambiar_contrasena(): void
    {
        $rol = Rol::create(['nombreRol' => 'Administrador', 'pcTerminalCrea' => 'TEST']);
        $personal = Personal::create([
            'nombre' => 'Demo', 'apellido' => 'Admin', 'dni' => '12345678', 'pcTerminalCrea' => 'TEST',
        ]);
        $hash = Hash::make(Str::random(40));
        $usuario = Usuario::create([
            'nickname' => 'admin',
            'password' => $hash,
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'pcTerminalCrea' => 'TEST',
        ]);

        $this->artisan('db:seed', ['--class' => UsuarioSeeder::class])
            ->expectsOutput('La cuenta de demostración ya existe; no se modificó.')
            ->assertExitCode(0);

        $this->assertSame($hash, $usuario->fresh()->password);
        $this->assertSame(1, Usuario::count());
    }

    public function test_demo_seeder_sigue_preparando_la_base_desechable_con_password_ingresado(): void
    {
        $password = 'Demo-' . Str::random(32) . '!';

        $this->artisan('db:seed', ['--class' => DemoSeeder::class])
            ->expectsQuestion('Contraseña para admin de demostración (mínimo 12 caracteres)', $password)
            ->expectsQuestion('Repita la contraseña de demostración', $password)
            ->assertExitCode(0);

        $usuario = Usuario::where('nickname', 'admin')->firstOrFail();
        $this->assertTrue(Hash::check($password, $usuario->password));
        $this->assertGreaterThan(0, Rol::count());
        $this->assertGreaterThan(0, Personal::count());
    }
}
