<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\AdministradorInicialService;
use Database\Seeders\AdministradorInicialSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class AdministradorInicialSeederTest extends TestCase
{
    use RefreshDatabase;

    private const PROGRAMAS = [
        'Administración de Empresas',
        'Contabilidad',
        'Desarrollo de Sistemas de Información',
        'Asistencia Administrativa',
        'Electricidad Industrial',
        'Mecatrónica Automotriz',
        'Mecánica de Producción Industrial',
    ];

    public function test_database_seeder_en_local_prepara_programas_y_pide_admin_sin_exponer_password(): void
    {
        $this->app['env'] = 'local';
        config(['app.env' => 'local']);
        $password = 'Local-' . Str::random(28) . '!';

        $this->artisan('db:seed')
            ->expectsQuestion('Nombre real del Administrador', 'Admin Local')
            ->expectsQuestion('Apellido real del Administrador', 'Inicial')
            ->expectsQuestion('DNI real (8 dígitos)', '12345678')
            ->expectsQuestion('Nombre de usuario (máximo 20 caracteres)', 'admin-local')
            ->expectsQuestion('Contraseña nueva (mínimo 12 caracteres)', $password)
            ->expectsQuestion('Repita la contraseña', $password)
            ->expectsConfirmation('¿Crear esta cuenta inicial de Administrador?', 'yes')
            ->doesntExpectOutputToContain($password)
            ->assertExitCode(0);

        $institucion = Institucion::where('ruc', '20125969012')->firstOrFail();
        $programas = self::PROGRAMAS;
        sort($programas);
        $this->assertSame($programas, Programa_Estudio::where('idInstitucion', $institucion->idInstitucion)
            ->orderBy('nombre')->pluck('nombre')->all());
        $usuario = Usuario::with(['personal', 'rol'])->where('nickname', 'admin-local')->firstOrFail();
        $this->assertSame('Admin Local', $usuario->personal->nombre);
        $this->assertSame('Inicial', $usuario->personal->apellido);
        $this->assertSame('Administrador', $usuario->rol->nombreRol);
        $this->assertTrue(Hash::check($password, $usuario->password));
        $this->assertNotSame($password, $usuario->password);
        $this->assertSame(0, \App\Models\Bien::count());
        $this->assertSame(0, \App\Models\Sala::count());
    }

    public function test_admin_existente_se_conserva_y_la_segunda_ejecucion_no_duplica(): void
    {
        $this->app['env'] = 'local';
        config(['app.env' => 'local']);
        $password = 'Local-' . Str::random(28) . '!';

        $this->artisan('db:seed')
            ->expectsQuestion('Nombre real del Administrador', 'Admin Local')
            ->expectsQuestion('Apellido real del Administrador', 'Inicial')
            ->expectsQuestion('DNI real (8 dígitos)', '12345678')
            ->expectsQuestion('Nombre de usuario (máximo 20 caracteres)', 'admin-local')
            ->expectsQuestion('Contraseña nueva (mínimo 12 caracteres)', $password)
            ->expectsQuestion('Repita la contraseña', $password)
            ->expectsConfirmation('¿Crear esta cuenta inicial de Administrador?', 'yes')
            ->assertExitCode(0);

        $usuario = Usuario::where('nickname', 'admin-local')->firstOrFail();
        $hash = $usuario->password;
        $estadoAnterior = [
            'nickname' => $usuario->nickname,
            'password' => $usuario->password,
            'idPersonal' => $usuario->idPersonal,
            'idRol' => $usuario->idRol,
            'st_registro' => $usuario->st_registro,
            'nombre' => $usuario->personal->nombre,
            'apellido' => $usuario->personal->apellido,
            'dni' => $usuario->personal->dni,
            'personal_activo' => $usuario->personal->st_registro,
        ];

        $this->artisan('db:seed')
            ->expectsOutputToContain('Ya existe un Administrador activo')
            ->assertExitCode(0);

        $this->assertSame($hash, $usuario->fresh()->password);
        $usuarioActual = Usuario::with('personal')->whereKey($usuario->idUsuario)->firstOrFail();
        $this->assertSame($estadoAnterior, [
            'nickname' => $usuarioActual->nickname,
            'password' => $usuarioActual->password,
            'idPersonal' => $usuarioActual->idPersonal,
            'idRol' => $usuarioActual->idRol,
            'st_registro' => $usuarioActual->st_registro,
            'nombre' => $usuarioActual->personal->nombre,
            'apellido' => $usuarioActual->personal->apellido,
            'dni' => $usuarioActual->personal->dni,
            'personal_activo' => $usuarioActual->personal->st_registro,
        ]);
        $this->assertDatabaseCount('usuarios', 1);
        $this->assertDatabaseCount('personales', 1);
    }

    public function test_local_no_interactivo_no_crea_credenciales(): void
    {
        $this->app['env'] = 'local';
        config(['app.env' => 'local']);

        $this->artisan('db:seed', ['--no-interaction' => true])
            ->assertExitCode(1);

        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseCount('personales', 0);
    }

    public function test_production_no_crea_admin_automaticamente(): void
    {
        $this->app['env'] = 'production';
        config(['app.env' => 'production']);

        (new DatabaseSeeder())->run();

        $this->assertDatabaseCount('usuarios', 0);
        $this->assertSame(7, Programa_Estudio::count());
    }

    public function test_rol_administrador_inactivo_impide_el_alta(): void
    {
        $this->app['env'] = 'local';
        config(['app.env' => 'local']);
        Rol::create(['nombreRol' => 'Administrador', 'st_registro' => false, 'pcTerminalCrea' => 'TEST']);

        try {
            (new AdministradorInicialSeeder())->run();
            $this->fail('Se esperaba que un rol Administrador inactivo bloquee el alta.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('No existe un rol Administrador activo', $e->getMessage());
        }

        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseCount('personales', 0);
    }

    public function test_rol_administrador_inexistente_impide_el_alta(): void
    {
        $this->app['env'] = 'local';
        config(['app.env' => 'local']);

        try {
            (new AdministradorInicialSeeder())->run();
            $this->fail('Se esperaba bloquear el alta si el rol Administrador no existe.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('No existe un rol Administrador activo', $e->getMessage());
        }

        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseCount('personales', 0);
    }

    public function test_administrador_inactivo_bloquea_crear_otro_y_conserva_todos_sus_datos(): void
    {
        $this->app['env'] = 'local';
        config(['app.env' => 'local']);
        (new \Database\Seeders\InstitucionalSeeder())->run();

        $rol = Rol::where('nombreRol', 'Administrador')->firstOrFail();
        $personal = Personal::create([
            'nombre' => 'Admin Inactivo', 'apellido' => 'Existente', 'dni' => '87654321', 'st_registro' => false,
            'pcTerminalCrea' => 'TEST',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'admin-inactivo', 'password' => Hash::make('HashExistente123!'),
            'idPersonal' => $personal->idPersonal, 'idRol' => $rol->idRol, 'st_registro' => false,
            'pcTerminalCrea' => 'TEST',
        ]);
        $estadoUsuario = (array) DB::table('usuarios')->where('idUsuario', $usuario->idUsuario)->first();
        $estadoPersonal = (array) DB::table('personales')->where('idPersonal', $personal->idPersonal)->first();

        try {
            (new AdministradorInicialSeeder())->run();
            $this->fail('Una cuenta Administrador inactiva debe bloquear la creación de otra.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('inactiva o eliminada', $e->getMessage());
        }

        $this->assertSame($estadoUsuario, (array) DB::table('usuarios')->where('idUsuario', $usuario->idUsuario)->first());
        $this->assertSame($estadoPersonal, (array) DB::table('personales')->where('idPersonal', $personal->idPersonal)->first());
        $this->assertDatabaseCount('usuarios', 1);
        $this->assertDatabaseCount('personales', 1);
    }

    public function test_cancelar_el_alta_desde_database_seeder_no_deja_personal_parcial(): void
    {
        $this->app['env'] = 'local';
        config(['app.env' => 'local']);

        $this->artisan('db:seed')
            ->expectsQuestion('Nombre real del Administrador', 'Admin Local')
            ->expectsQuestion('Apellido real del Administrador', 'Inicial')
            ->expectsQuestion('DNI real (8 dígitos)', '12345678')
            ->expectsQuestion('Nombre de usuario (máximo 20 caracteres)', 'admin-local')
            ->expectsQuestion('Contraseña nueva (mínimo 12 caracteres)', 'ContrasenaSegura123!')
            ->expectsQuestion('Repita la contraseña', 'ContrasenaSegura123!')
            ->expectsConfirmation('¿Crear esta cuenta inicial de Administrador?', 'no')
            ->assertExitCode(1);

        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseCount('personales', 0);
    }

    public function test_colision_de_dni_no_crea_una_cuenta_incorrecta(): void
    {
        $this->crearDatosInstitucionales();
        Personal::create([
            'nombre' => 'Otra Persona', 'apellido' => 'Existente', 'dni' => '12345678', 'pcTerminalCrea' => 'TEST',
        ]);

        try {
            app(AdministradorInicialService::class)->crear([
                'nombre' => 'Nombre Solicitado', 'apellido' => 'Apellido Solicitado', 'dni' => '12345678',
                'nickname' => 'admin-colision', 'password' => 'ContrasenaSegura123!', 'confirmacion' => 'ContrasenaSegura123!',
            ]);
            $this->fail('Se esperaba rechazar la identidad incompatible.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('no coincide', $e->getMessage());
        }

        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseHas('personales', ['dni' => '12345678', 'nombre' => 'Otra Persona']);
    }

    public function test_colision_de_nickname_revierte_tambien_el_personal_nuevo(): void
    {
        $this->crearDatosInstitucionales();
        $rol = Rol::where('nombreRol', 'Consulta')->firstOrFail();
        $personal = Personal::create([
            'nombre' => 'Admin Existente', 'apellido' => 'Inicial', 'dni' => '87654321', 'pcTerminalCrea' => 'TEST',
        ]);
        Usuario::create([
            'nickname' => 'admin-ocupado', 'password' => Hash::make('HashExistente123!'),
            'idPersonal' => $personal->idPersonal, 'idRol' => $rol->idRol, 'pcTerminalCrea' => 'TEST',
        ]);

        try {
            app(AdministradorInicialService::class)->crear([
                'nombre' => 'Admin Nuevo', 'apellido' => 'Inicial', 'dni' => '11223344',
                'nickname' => 'admin-ocupado', 'password' => 'ContrasenaSegura123!', 'confirmacion' => 'ContrasenaSegura123!',
            ]);
            $this->fail('Se esperaba rechazar el nickname ocupado.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ya está ocupado', $e->getMessage());
        }

        $this->assertDatabaseCount('usuarios', 1);
        $this->assertDatabaseMissing('personales', ['dni' => '11223344']);
    }

    public function test_administrador_tiene_alcance_global_sin_pivotes(): void
    {
        $this->crearDatosInstitucionales();
        $institucion = Institucion::where('ruc', '20125969012')->firstOrFail();
        foreach (self::PROGRAMAS as $nombre) {
            Programa_Estudio::firstOrCreate(['idInstitucion' => $institucion->idInstitucion, 'nombre' => $nombre]);
        }
        $rol = Rol::where('nombreRol', 'Administrador')->firstOrFail();
        $personal = Personal::create([
            'nombre' => 'Admin', 'apellido' => 'Global', 'dni' => '99887766', 'pcTerminalCrea' => 'TEST',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'admin-global', 'password' => Hash::make('HashExistente123!'),
            'idPersonal' => $personal->idPersonal, 'idRol' => $rol->idRol, 'pcTerminalCrea' => 'TEST',
        ]);

        $idsPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);

        $this->assertCount(7, $idsPermitidos);
        $this->assertDatabaseCount('usuario_programaestudios', 0);
    }

    private function crearDatosInstitucionales(): void
    {
        $this->app['env'] = 'testing';
        config(['app.env' => 'testing']);
        (new \Database\Seeders\InstitucionalSeeder())->run();
    }
}
