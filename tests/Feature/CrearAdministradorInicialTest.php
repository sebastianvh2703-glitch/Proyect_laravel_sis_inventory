<?php

namespace Tests\Feature;

use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\RolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CrearAdministradorInicialTest extends TestCase
{
    use RefreshDatabase;

    public function test_crea_una_cuenta_inicial_con_datos_reales_y_contrasena_oculta(): void
    {
        (new RolSeeder())->run();

        $this->artisan('inventra:crear-administrador')
            ->expectsQuestion('Nombre real del Administrador', 'Nombre Real')
            ->expectsQuestion('Apellido real del Administrador', 'Apellido Real')
            ->expectsQuestion('DNI real (8 dígitos)', '12345678')
            ->expectsQuestion('Nombre de usuario (máximo 20 caracteres)', 'admin-inicial')
            ->expectsQuestion('Contraseña nueva (mínimo 12 caracteres)', 'ContrasenaSegura123!')
            ->expectsQuestion('Repita la contraseña', 'ContrasenaSegura123!')
            ->expectsConfirmation('¿Crear esta cuenta inicial de Administrador?', 'yes')
            ->expectsOutput('Cuenta inicial de Administrador creada. La contraseña no se mostró ni se guardó en texto plano.')
            ->assertExitCode(0);

        $usuario = Usuario::with('personal', 'rol')->where('nickname', 'admin-inicial')->firstOrFail();
        $this->assertSame('Nombre Real', $usuario->personal->nombre);
        $this->assertSame('Apellido Real', $usuario->personal->apellido);
        $this->assertSame('12345678', $usuario->personal->dni);
        $this->assertSame('Administrador', $usuario->rol->nombreRol);
        $this->assertTrue(Hash::check('ContrasenaSegura123!', $usuario->password));
        $this->assertNotSame('ContrasenaSegura123!', $usuario->password);
    }

    public function test_no_modifica_ni_reemplaza_un_administrador_existente(): void
    {
        $rol = Rol::create(['nombreRol' => 'Administrador', 'pcTerminalCrea' => 'TEST']);
        $personal = Personal::create([
            'nombre' => 'Admin', 'apellido' => 'Existente', 'dni' => '87654321', 'pcTerminalCrea' => 'TEST',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'admin-existente', 'password' => Hash::make('HashOriginal123!'),
            'idPersonal' => $personal->idPersonal, 'idRol' => $rol->idRol, 'pcTerminalCrea' => 'TEST',
        ]);
        $hash = $usuario->password;

        $this->artisan('inventra:crear-administrador')
            ->expectsOutput('Ya existe una cuenta Administrador. No se realizaron cambios.')
            ->assertExitCode(1);

        $this->assertSame($hash, $usuario->fresh()->password);
        $this->assertDatabaseCount('usuarios', 1);
        $this->assertDatabaseCount('personales', 1);
    }

    public function test_rechaza_confirmacion_incorrecta_sin_crear_registros(): void
    {
        (new RolSeeder())->run();

        $this->artisan('inventra:crear-administrador')
            ->expectsQuestion('Nombre real del Administrador', 'Nombre Real')
            ->expectsQuestion('Apellido real del Administrador', 'Apellido Real')
            ->expectsQuestion('DNI real (8 dígitos)', '11223344')
            ->expectsQuestion('Nombre de usuario (máximo 20 caracteres)', 'admin-prueba')
            ->expectsQuestion('Contraseña nueva (mínimo 12 caracteres)', 'ContrasenaSegura123!')
            ->expectsQuestion('Repita la contraseña', 'OtraContrasena123!')
            ->expectsOutput('La contraseña no cumple el mínimo o la confirmación no coincide. No se realizaron cambios.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseCount('personales', 0);
    }
}
