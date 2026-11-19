<?php

namespace Tests\Feature;

use App\Models\Estado;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Sala;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\InstitucionalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InstitucionalSeederTest extends TestCase
{
    use RefreshDatabase;

    private const RUC = '20125969012';
    private const NOMBRE_INSTITUCION = 'Instituto de Educación Superior Tecnológico Público Julio César Tello';
    private const PROGRAMAS = [
        'Administración de Empresas',
        'Contabilidad',
        'Desarrollo de Sistemas de Información',
        'Asistencia Administrativa',
        'Electricidad Industrial',
        'Mecatrónica Automotriz',
        'Mecánica de Producción Industrial',
    ];

    public function test_institucional_seeder_es_idempotente_y_no_crea_salas_ni_bienes(): void
    {
        $seeder = new InstitucionalSeeder();
        $seeder->run();
        $seeder->run();

        $this->assertSame(1, Institucion::where('ruc', self::RUC)->count());
        $this->assertSame(self::NOMBRE_INSTITUCION, Institucion::where('ruc', self::RUC)->value('nombre'));
        $esperados = self::PROGRAMAS;
        sort($esperados);
        $this->assertSame($esperados, Programa_Estudio::where('idInstitucion', Institucion::where('ruc', self::RUC)->value('idInstitucion'))
            ->orderBy('nombre')->pluck('nombre')->all());
        $this->assertSame(7, Programa_Estudio::where('idInstitucion', Institucion::where('ruc', self::RUC)->value('idInstitucion'))->count());
        $this->assertSame(4, Estado::whereIn('nombre', ['NUEVO', 'BUENO', 'REGULAR', 'MALO'])->count());
        $this->assertDatabaseCount('salas', 0);
        $this->assertDatabaseCount('grupos', 0);
        $this->assertDatabaseCount('bienes', 0);
        $this->assertDatabaseCount('usuarios', 0);
    }

    public function test_actualiza_solo_el_nombre_de_la_institucion_si_ruc_y_alias_coinciden_y_preserva_admin_e_ingenieria(): void
    {
        $institucion = Institucion::create([
            'ruc' => self::RUC,
            'nombre' => 'IST JULIO C TELLO',
            'direccion' => 'Dirección preexistente',
            'st_registro' => true,
            'pcTerminalCrea' => 'EXISTENTE',
        ]);
        $terminalOrigen = $institucion->pcTerminalCrea;
        $otraInstitucion = Institucion::create([
            'ruc' => '20999999999', 'nombre' => 'Institución de demostración', 'st_registro' => true,
            'pcTerminalCrea' => 'TEST',
        ]);
        $ingenieria = Programa_Estudio::create([
            'idInstitucion' => $otraInstitucion->idInstitucion,
            'nombre' => 'Ingeniería de Sistemas',
            'descripcion' => 'Registro histórico que debe permanecer intacto.',
            'pcTerminalCrea' => 'EXISTENTE',
        ]);
        $rol = Rol::create(['nombreRol' => 'Administrador', 'pcTerminalCrea' => 'TEST']);
        $personal = Personal::create([
            'nombre' => 'Administrador', 'apellido' => 'Existente', 'dni' => '12345678', 'pcTerminalCrea' => 'TEST',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'admin-existente', 'password' => Hash::make('PasswordConservada123!'),
            'idPersonal' => $personal->idPersonal, 'idRol' => $rol->idRol, 'pcTerminalCrea' => 'TEST',
        ]);
        $hashExistente = $usuario->password;

        (new InstitucionalSeeder())->run();

        $this->assertDatabaseHas('instituciones', [
            'idInstitucion' => $institucion->idInstitucion,
            'ruc' => self::RUC,
            'nombre' => self::NOMBRE_INSTITUCION,
            'direccion' => 'Dirección preexistente',
            'pcTerminalCrea' => $terminalOrigen,
        ]);
        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $ingenieria->idProgramaEstudio,
            'nombre' => 'Ingeniería de Sistemas',
            'descripcion' => 'Registro histórico que debe permanecer intacto.',
        ]);
        $this->assertSame($hashExistente, $usuario->fresh()->password);
        $this->assertDatabaseCount('usuarios', 1);
    }

    public function test_db_seeder_usa_datos_institucionales_y_no_carga_el_seeder_demo(): void
    {
        (new DatabaseSeeder())->run();

        $this->assertDatabaseHas('instituciones', ['ruc' => self::RUC, 'nombre' => self::NOMBRE_INSTITUCION]);
        $this->assertDatabaseCount('bienes', 0);
        $this->assertDatabaseCount('salas', 0);
        $this->assertDatabaseCount('usuarios', 0);
    }

    public function test_conflicto_de_identidad_de_institucion_revierte_todo_y_preserva_el_registro(): void
    {
        $otra = Institucion::create([
            'ruc' => '20999999999',
            'nombre' => self::NOMBRE_INSTITUCION,
            'direccion' => 'No modificar',
            'pcTerminalCrea' => 'EXISTENTE',
        ]);

        try {
            (new InstitucionalSeeder())->run();
            $this->fail('Se esperaba que el conflicto de RUC detuviera el seeder.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('roles', 0);
            $this->assertDatabaseCount('estados', 0);
            $this->assertDatabaseCount('programa_estudios', 0);
            $this->assertDatabaseHas('instituciones', [
                'idInstitucion' => $otra->idInstitucion,
                'ruc' => '20999999999',
                'nombre' => self::NOMBRE_INSTITUCION,
                'direccion' => 'No modificar',
            ]);
        }
    }

    public function test_no_reactiva_estado_inactivo_y_revierte_las_nuevas_filas(): void
    {
        Estado::create(['nombre' => 'BUENO', 'st_registro' => false, 'pcTerminalCrea' => 'EXISTENTE']);

        try {
            (new InstitucionalSeeder())->run();
            $this->fail('Se esperaba el rechazo del estado inactivo.');
        } catch (\RuntimeException) {
            $this->assertSame(0, Institucion::count());
            $this->assertSame(0, Rol::count());
            $this->assertSame(0, Programa_Estudio::count());
            $this->assertSame(1, Estado::count());
            $this->assertFalse((bool) Estado::where('nombre', 'BUENO')->value('st_registro'));
        }
    }

    public function test_transicion_legacy_a_dsi_preserva_id_relaciones_historial_y_permiso(): void
    {
        $institucion = Institucion::create([
            'ruc' => self::RUC,
            'nombre' => self::NOMBRE_INSTITUCION,
            'direccion' => 'Dirección confirmada',
            'pcTerminalCrea' => 'EXISTENTE',
        ]);
        $coordinador = Personal::create([
            'nombre' => 'Personal', 'apellido' => 'Coordinador', 'dni' => '12345678', 'pcTerminalCrea' => 'TEST',
        ]);
        $asistente = Personal::create([
            'nombre' => 'Personal', 'apellido' => 'Asistente', 'dni' => '87654321', 'pcTerminalCrea' => 'TEST',
        ]);
        $legacy = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Computación e Informática',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'pcTerminalCrea' => 'EXISTENTE',
        ]);
        $sala = Sala::create([
            'idProgramaEstudio' => $legacy->idProgramaEstudio,
            'nombre' => 'Sala histórica',
            'pcTerminalCrea' => 'TEST',
        ]);
        $inventario = Inventario::create([
            'idProgramaEstudio' => $legacy->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-II',
            'numero' => '00000001',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'st_inventario' => 'CERRADO',
            'pcTerminalCrea' => 'TEST',
        ]);
        $rolConsulta = Rol::create(['nombreRol' => 'Consulta', 'pcTerminalCrea' => 'TEST']);
        $personalConsulta = Personal::create([
            'nombre' => 'Usuario', 'apellido' => 'Consulta', 'dni' => '11223344', 'pcTerminalCrea' => 'TEST',
        ]);
        $usuario = Usuario::create([
            'nickname' => 'consulta-dsi', 'password' => Hash::make('ContrasenaPrueba123!'),
            'idPersonal' => $personalConsulta->idPersonal, 'idRol' => $rolConsulta->idRol, 'pcTerminalCrea' => 'TEST',
        ]);
        $asignacion = Usuario_Programaestudio::create([
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $legacy->idProgramaEstudio,
            'acceso' => true,
            'pcTerminalCrea' => 'TEST',
        ]);

        (new InstitucionalSeeder())->run();
        (new InstitucionalSeeder())->run();

        $this->assertSame(1, Programa_Estudio::where('nombre', 'Desarrollo de Sistemas de Información')->count());
        $this->assertSame(0, Programa_Estudio::where('nombre', 'Computación e Informática')->count());
        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $legacy->idProgramaEstudio,
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Desarrollo de Sistemas de Información',
            'observacion' => 'Denominación anterior: Computación e Informática.',
            'idCoordinadorArea' => $coordinador->idPersonal,
        ]);
        $this->assertSame($legacy->idProgramaEstudio, $sala->fresh()->idProgramaEstudio);
        $this->assertSame($legacy->idProgramaEstudio, $inventario->fresh()->idProgramaEstudio);
        $this->assertSame($legacy->idProgramaEstudio, $asignacion->fresh()->idProgramaEstudio);
        $this->assertTrue($usuario->fresh()->tieneAccesoPrograma((int) $legacy->idProgramaEstudio));
        $this->assertSame(7, Programa_Estudio::where('idInstitucion', $institucion->idInstitucion)->count());
    }

    public function test_si_ya_existen_ambos_nombres_detiene_sin_fusionar_ni_modificar(): void
    {
        $institucion = Institucion::create([
            'ruc' => self::RUC,
            'nombre' => self::NOMBRE_INSTITUCION,
            'direccion' => 'Dirección confirmada',
            'pcTerminalCrea' => 'EXISTENTE',
        ]);
        $legacy = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Computación e Informática',
            'observacion' => 'Observación original',
            'pcTerminalCrea' => 'EXISTENTE',
        ]);
        $vigente = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Desarrollo de Sistemas de Información',
            'observacion' => 'DSI preexistente',
            'pcTerminalCrea' => 'EXISTENTE',
        ]);

        try {
            (new InstitucionalSeeder())->run();
            $this->fail('La presencia de ambos programas debe requerir resolución manual.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('No se fusionaron ni modificaron', $e->getMessage());
        }

        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $legacy->idProgramaEstudio,
            'nombre' => 'Computación e Informática',
            'observacion' => 'Observación original',
        ]);
        $this->assertDatabaseHas('programa_estudios', [
            'idProgramaEstudio' => $vigente->idProgramaEstudio,
            'nombre' => 'Desarrollo de Sistemas de Información',
            'observacion' => 'DSI preexistente',
        ]);
        $this->assertDatabaseCount('programa_estudios', 2);
        $this->assertDatabaseCount('estados', 0);
        $this->assertDatabaseCount('roles', 0);
    }
}
