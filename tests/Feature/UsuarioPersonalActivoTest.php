<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\DocumentoPersonal;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsuarioPersonalActivoTest extends TestCase
{
    use RefreshDatabase;

    private Programa_Estudio $programa;
    private Rol $rolConsulta;

    protected function setUp(): void
    {
        parent::setUp();

        $institucion = Institucion::create([
            'ruc' => '20987654321',
            'nombre' => 'Institución de prueba de asociación',
        ]);
        $this->programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa de prueba de asociación',
        ]);
        $this->rolConsulta = Rol::firstOrCreate(
            ['nombreRol' => 'Consulta'],
            ['descripcion' => 'Solo lectura para pruebas', 'st_registro' => true]
        );
    }

    public function test_crear_usuario_permite_personal_activo_y_no_eliminado(): void
    {
        $personal = $this->crearPersonal();
        $this->autenticarAdministrador();

        $this->postJson('/usuario/agregar', $this->payloadCrear($personal))
            ->assertOk();

        $this->assertDatabaseHas('usuarios', ['idPersonal' => $personal->idPersonal]);
    }

    public function test_crear_usuario_rechaza_personal_inactivo(): void
    {
        $personal = $this->crearPersonal(['st_registro' => false]);
        $this->autenticarAdministrador();

        $this->postJson('/usuario/agregar', $this->payloadCrear($personal))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idPersonal');

        $this->assertDatabaseMissing('usuarios', ['idPersonal' => $personal->idPersonal]);
    }

    public function test_crear_usuario_rechaza_personal_eliminado_aunque_conserve_estado_activo(): void
    {
        $personal = $this->crearPersonal();
        $personal->delete();
        $this->assertTrue((bool) $personal->getRawOriginal('st_registro'));
        $this->autenticarAdministrador();

        $this->postJson('/usuario/agregar', $this->payloadCrear($personal))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idPersonal');

        $this->assertDatabaseMissing('usuarios', ['idPersonal' => $personal->idPersonal]);
    }

    public function test_editar_usuario_permite_conservar_personal_activo(): void
    {
        $usuario = $this->crearUsuario();
        $this->autenticarAdministrador();

        $this->postJson('/usuario/editar', $this->payloadEditar($usuario, $usuario->idPersonal))
            ->assertOk();

        $this->assertDatabaseHas('usuarios', [
            'idUsuario' => $usuario->idUsuario,
            'idPersonal' => $usuario->idPersonal,
            'nickname' => $usuario->nickname,
        ]);
    }

    public function test_editar_usuario_rechaza_personal_eliminado_o_inactivo_sin_cambiar_la_asociacion(): void
    {
        $usuario = $this->crearUsuario();
        $personalEliminado = $this->crearPersonal();
        $personalEliminado->delete();
        $personalInactivo = $this->crearPersonal(['st_registro' => false]);
        $this->autenticarAdministrador();

        foreach ([$personalEliminado, $personalInactivo] as $personalRechazado) {
            $this->postJson('/usuario/editar', $this->payloadEditar($usuario, $personalRechazado->idPersonal))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('idPersonal');

            $this->assertDatabaseHas('usuarios', [
                'idUsuario' => $usuario->idUsuario,
                'idPersonal' => $usuario->idPersonal,
                'nickname' => $usuario->nickname,
            ]);
        }
    }

    public function test_listado_personal_devuelve_solo_campos_de_tabla_y_documento_minimo_autorizado(): void
    {
        $personal = $this->crearPersonal([
            'dni' => null,
            'email' => 'persona-prueba@example.test',
            'telefono' => '5550100',
            'direccion' => 'Dirección de prueba',
        ]);
        $tipo = TipoDocumento::where('codigo', 'DNI')->firstOrFail();
        DocumentoPersonal::create([
            'idPersonal' => $personal->idPersonal,
            'idTipoDocumento' => $tipo->idTipoDocumento,
            'numeroDocumento' => '87654321',
        ]);
        $this->autenticarAdministrador();

        $fila = collect($this->getJson('/personal/listar?incluir_documento=1')
            ->assertOk()
            ->json('listar'))
            ->firstWhere('idPersonal', $personal->idPersonal);

        $this->assertNotNull($fila);

        $this->assertSame([
            'idPersonal', 'apellido', 'nombre', 'email', 'st_registro',
            'puede_editar', 'puede_desactivar', 'documento',
        ], array_keys($fila));
        $this->assertSame(['codigo', 'nombre', 'numero'], array_keys($fila['documento']));
        $this->assertSame('87654321', $fila['documento']['numero']);
        $this->assertArrayNotHasKey('telefono', $fila);
        $this->assertArrayNotHasKey('direccion', $fila);
    }

    public function test_listado_de_usuarios_serializa_relaciones_con_solo_campos_consumidos(): void
    {
        $usuario = $this->crearUsuario();
        $this->autenticarAdministrador();

        $fila = collect($this->getJson('/usuario/listar')->assertOk()->json('listar'))
            ->firstWhere('idUsuario', $usuario->idUsuario);

        $this->assertNotNull($fila);
        $this->assertSame(['idUsuario', 'nickname', 'personal', 'rol', 'st_registro', 'sinAccesos', 'bloqueo', 'pidioClave', 'permisos'], array_keys($fila));
        $this->assertSame(['apellido', 'nombre'], array_keys($fila['personal']));
        $this->assertSame(['nombreRol'], array_keys($fila['rol']));
        $this->assertArrayNotHasKey('dni', $fila['personal']);
        $this->assertArrayNotHasKey('email', $fila['personal']);
        $this->assertArrayNotHasKey('telefono', $fila['personal']);
        $this->assertArrayNotHasKey('direccion', $fila['personal']);
        $this->assertArrayNotHasKey('password', $fila);
        $this->assertArrayNotHasKey('deleted_at', $fila);
    }

    public function test_detalle_de_usuario_conserva_el_contrato_de_edicion_sin_serializar_relaciones_completas(): void
    {
        $usuario = $this->crearUsuario();
        $this->autenticarAdministrador();

        $datos = $this->getJson('/usuario/obtener?id_usuario=' . $usuario->idUsuario)
            ->assertOk()
            ->json('usuario');

        $this->assertSame([
            'idUsuario', 'nickname', 'idPersonal', 'idRol', 'st_registro',
            'rol', 'usuario_programa_estudios', 'permisosCatalogos',
        ], array_keys($datos));
        $this->assertSame(['idRol', 'nombreRol'], array_keys($datos['rol']));
        $this->assertSame(1, count($datos['usuario_programa_estudios']));
        $this->assertSame(['idProgramaEstudio', 'acceso'], array_keys($datos['usuario_programa_estudios'][0]));
        $this->assertArrayNotHasKey('personal', $datos);
        $this->assertArrayNotHasKey('password', $datos);
        $this->assertArrayNotHasKey('deleted_at', $datos);
    }

    private function autenticarAdministrador(): void
    {
        $this->withAuthenticatedSession([
            'nomRol' => 'Administrador',
            'programas' => [$this->programa->idProgramaEstudio],
        ]);
    }

    private function crearPersonal(array $atributos = []): Personal
    {
        static $dni = 88000000;

        return Personal::create(array_merge([
            'apellido' => 'Prueba',
            'nombre' => 'Personal asociación',
            'dni' => (string) $dni++,
            'st_registro' => true,
        ], $atributos));
    }

    private function crearUsuario(): Usuario
    {
        $personal = $this->crearPersonal();

        return $this->createUserForPersonal($personal, 'Consulta', [$this->programa->idProgramaEstudio]);
    }

    private function payloadCrear(Personal $personal): array
    {
        return [
            'nickname' => 'consulta_' . $personal->idPersonal,
            'password' => 'prueba-segura-123',
            'idPersonal' => $personal->idPersonal,
            'idRol' => $this->rolConsulta->idRol,
            'programas' => [$this->programa->idProgramaEstudio],
        ];
    }

    private function payloadEditar(Usuario $usuario, int $idPersonal): array
    {
        return [
            'id' => $usuario->idUsuario,
            'nickname' => $usuario->nickname,
            'idPersonal' => $idPersonal,
            'idRol' => $this->rolConsulta->idRol,
            'programas' => [$this->programa->idProgramaEstudio],
        ];
    }
}
