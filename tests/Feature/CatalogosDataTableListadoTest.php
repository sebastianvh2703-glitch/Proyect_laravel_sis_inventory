<?php

namespace Tests\Feature;

use App\Models\Estado;
use App\Models\Bien;
use App\Models\Institucion;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogosDataTableListadoTest extends TestCase
{
    use RefreshDatabase;

    public function test_listados_de_tipo_marca_estado_y_modelo_conservan_filas_inactivas_y_orden(): void
    {
        $tipoZeta = Tipo::create(['nombre' => 'Tipo Zeta', 'st_registro' => true]);
        $tipoAlfa = Tipo::create(['nombre' => 'Tipo Alfa', 'st_registro' => false]);
        $marcaZeta = Marca::create(['nombre' => 'Marca Zeta', 'st_registro' => true]);
        $marcaAlfa = Marca::create(['nombre' => 'Marca Alfa', 'st_registro' => false]);
        $estadoZeta = Estado::create(['nombre' => 'Estado Zeta', 'st_registro' => true]);
        $estadoAlfa = Estado::create(['nombre' => 'Estado Alfa', 'st_registro' => false]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach ([
            ['/tipo/listar', 'Tipo Alfa', 'Tipo Zeta'],
            ['/marca/listar', 'Marca Alfa', 'Marca Zeta'],
            ['/estado/listar', 'Estado Alfa', 'Estado Zeta'],
        ] as [$ruta, $primero, $segundo]) {
            $response = $this->getJson($ruta)->assertOk();
            $this->assertSame([$primero, $segundo], array_column($response->json('listar'), 'nombre'));
            $response->assertJsonPath('listar.0.st_registro', false)
                ->assertJsonPath('listar.1.st_registro', true);
        }

        $this->assertSame([$tipoAlfa->idTipo, $tipoZeta->idTipo], array_column($this->getJson('/tipo/listar')->json('listar'), 'idTipo'));
        $this->assertSame([$marcaAlfa->idMarca, $marcaZeta->idMarca], array_column($this->getJson('/marca/listar')->json('listar'), 'idMarca'));
        $this->assertSame([$estadoAlfa->idEstado, $estadoZeta->idEstado], array_column($this->getJson('/estado/listar')->json('listar'), 'idEstado'));

        $marca = Marca::create(['nombre' => 'Marca de modelos']);
        $modeloZeta = Modelo::create([
            'idMarca' => $marca->idMarca,
            'nombre' => 'Modelo Zeta',
            'st_registro' => true,
        ]);
        $modeloAlfa = Modelo::create([
            'idMarca' => $marca->idMarca,
            'nombre' => 'Modelo Alfa',
            'st_registro' => false,
        ]);

        $modelos = $this->getJson('/modelo/listar')->assertOk();
        $this->assertSame([$modeloAlfa->idModelo, $modeloZeta->idModelo], array_column($modelos->json('listar'), 'idModelo'));
        $modelos->assertJsonPath('listar.0.marca.idMarca', $marca->idMarca)
            ->assertJsonPath('listar.0.idModelo', $modeloAlfa->idModelo)
            ->assertJsonPath('listar.0.marca.nombre', 'Marca de modelos')
            ->assertJsonPath('listar.0.st_registro', false)
            ->assertJsonPath('listar.1.st_registro', true);
    }

    public function test_filtros_de_selectores_siguen_limitando_catalogos_activos_y_modelos_a_su_marca(): void
    {
        $marcaActiva = Marca::create(['nombre' => 'Marca activa']);
        $marcaInactiva = Marca::create(['nombre' => 'Marca inactiva', 'st_registro' => false]);
        Tipo::create(['nombre' => 'Tipo activo']);
        Tipo::create(['nombre' => 'Tipo inactivo', 'st_registro' => false]);
        Marca::create(['nombre' => 'Marca activa auxiliar']);
        Estado::create(['nombre' => 'Estado activo']);
        Estado::create(['nombre' => 'Estado inactivo', 'st_registro' => false]);
        $modeloActivo = Modelo::create(['idMarca' => $marcaActiva->idMarca, 'nombre' => 'Modelo activo']);
        Modelo::create(['idMarca' => $marcaActiva->idMarca, 'nombre' => 'Modelo inactivo', 'st_registro' => false]);
        Modelo::create(['idMarca' => $marcaInactiva->idMarca, 'nombre' => 'Modelo de marca inactiva']);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach ([
            ['/tipo/listar?selector=1', ['Tipo activo']],
            ['/marca/listar?selector=1', ['Marca activa', 'Marca activa auxiliar']],
            ['/estado/listar?selector=1', ['Estado activo']],
        ] as [$ruta, $esperados]) {
            $response = $this->getJson($ruta)->assertOk();
            $this->assertSame($esperados, array_column($response->json('listar'), 'nombre'));
        }

        $this->getJson('/modelo/listar?selector=1&id_marca=' . $marcaActiva->idMarca)
            ->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idModelo', $modeloActivo->idModelo);
    }

    public function test_consulta_mantiene_acceso_de_solo_lectura_a_listados_de_catalogos(): void
    {
        $tipo = Tipo::create(['nombre' => 'Tipo lectura']);
        $marcaLectura = Marca::create(['nombre' => 'Marca lectura']);
        $estadoLectura = Estado::create(['nombre' => 'Estado lectura']);
        $marca = Marca::create(['nombre' => 'Marca modelo lectura']);
        $modelo = Modelo::create(['idMarca' => $marca->idMarca, 'nombre' => 'Modelo lectura']);
        $rol = Rol::create(['nombreRol' => 'Rol lectura', 'descripcion' => 'Solo consulta']);

        $this->withAuthenticatedSession(['nomRol' => 'Consulta']);

        foreach (['/tipo/listar', '/marca/listar', '/estado/listar', '/modelo/listar', '/rol/listar'] as $ruta) {
            $this->getJson($ruta)->assertOk();
        }
        $this->getJson('/tipo/obtener?id_tipo=' . $tipo->idTipo)->assertOk();
        $this->getJson('/marca/obtener?id_marca=' . $marcaLectura->idMarca)->assertOk();
        $this->getJson('/estado/obtener?id_estado=' . $estadoLectura->idEstado)->assertOk();
        $this->getJson('/modelo/obtener?id_modelo=' . $modelo->idModelo)->assertOk();
        $this->getJson('/rol/obtener?id_rol=' . $rol->idRol)->assertOk();

        $this->postJson('/tipo/agregar', ['nombre' => 'No permitido'])->assertForbidden();
        $this->postJson('/marca/agregar', ['nombre' => 'No permitido'])->assertForbidden();
        $this->postJson('/estado/agregar', ['nombre' => 'No permitido'])->assertForbidden();
        $this->postJson('/modelo/agregar', ['idMarca' => 1, 'nombre' => 'No permitido'])->assertForbidden();
        $this->postJson('/rol/agregar', ['nombreRol' => 'No permitido'])->assertForbidden();

        $this->withAuthenticatedSession(['nomRol' => 'Asistente de Sala']);
        foreach ([
            '/tipo/obtener?id_tipo=' . $tipo->idTipo,
            '/marca/obtener?id_marca=' . $marcaLectura->idMarca,
            '/modelo/obtener?id_modelo=' . $modelo->idModelo,
            '/estado/obtener?id_estado=' . $estadoLectura->idEstado,
            '/rol/obtener?id_rol=' . $rol->idRol,
        ] as $ruta) {
            $this->getJson($ruta)->assertOk();
        }
        $this->postJson('/tipo/agregar', ['nombre' => 'No permitido'])->assertForbidden();
    }

    public function test_lista_de_roles_conserva_contrato_orden_y_estado(): void
    {
        $inactivo = Rol::create(['nombreRol' => 'Rol Alfa', 'st_registro' => false]);
        $activo = Rol::create(['nombreRol' => 'Rol Zeta', 'st_registro' => true]);

        $response = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/rol/listar')
            ->assertOk();

        $filas = $response->json('listar');
        $nombres = array_column($filas, 'nombreRol');
        $ordenados = $nombres;
        sort($ordenados, SORT_NATURAL | SORT_FLAG_CASE);
        $this->assertSame($ordenados, $nombres);

        $porId = collect($filas)->keyBy('idRol');
        $this->assertTrue($porId->has($inactivo->idRol));
        $this->assertTrue($porId->has($activo->idRol));
        $this->assertFalse($porId[$inactivo->idRol]['st_registro']);
        $this->assertTrue($porId[$activo->idRol]['st_registro']);
        $this->assertSame('Rol Zeta', $porId[$activo->idRol]['nombreRol']);
    }

    public function test_detalles_de_los_cinco_catalogos_son_de_solo_lectura_y_muestran_datos_reales(): void
    {
        $tipo = Tipo::create(['nombre' => 'Tipo detalle']);
        $marca = Marca::create(['nombre' => 'Marca detalle']);
        $modelo = Modelo::create(['idMarca' => $marca->idMarca, 'nombre' => 'Modelo detalle']);
        $estado = Estado::create(['nombre' => 'Estado detalle', 'st_registro' => false]);
        $rol = Rol::create(['nombreRol' => 'Rol detalle', 'descripcion' => 'Descripción del rol']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->getJson('/tipo/obtener?id_tipo=' . $tipo->idTipo)
            ->assertOk()
            ->assertJsonPath('tipo.idTipo', $tipo->idTipo)
            ->assertJsonPath('tipo.nombre', 'Tipo detalle')
            ->assertJsonPath('tipo.st_registro', true)
            ->assertJsonMissingPath('tipo.descripcion');
        $this->assertDatabaseHas('tipos', ['idTipo' => $tipo->idTipo, 'nombre' => 'Tipo detalle']);

        $this->getJson('/marca/obtener?id_marca=' . $marca->idMarca)
            ->assertOk()
            ->assertJsonPath('marca.idMarca', $marca->idMarca)
            ->assertJsonPath('marca.nombre', 'Marca detalle')
            ->assertJsonPath('marca.st_registro', true);
        $this->assertDatabaseHas('marcas', ['idMarca' => $marca->idMarca, 'nombre' => 'Marca detalle']);

        $this->getJson('/modelo/obtener?id_modelo=' . $modelo->idModelo)
            ->assertOk()
            ->assertJsonPath('modelo.idModelo', $modelo->idModelo)
            ->assertJsonPath('modelo.nombre', 'Modelo detalle')
            ->assertJsonPath('modelo.marca.idMarca', $marca->idMarca)
            ->assertJsonPath('modelo.marca.nombre', 'Marca detalle');
        $this->assertDatabaseHas('modelos', ['idModelo' => $modelo->idModelo, 'idMarca' => $marca->idMarca, 'nombre' => 'Modelo detalle']);

        $this->getJson('/estado/obtener?id_estado=' . $estado->idEstado)
            ->assertOk()
            ->assertJsonPath('estado.idEstado', $estado->idEstado)
            ->assertJsonPath('estado.nombre', 'Estado detalle')
            ->assertJsonPath('estado.st_registro', false);
        $this->assertDatabaseHas('estados', ['idEstado' => $estado->idEstado, 'nombre' => 'Estado detalle', 'st_registro' => false]);

        $this->getJson('/rol/obtener?id_rol=' . $rol->idRol)
            ->assertOk()
            ->assertJsonPath('rol.idRol', $rol->idRol)
            ->assertJsonPath('rol.nombreRol', 'Rol detalle')
            ->assertJsonPath('rol.descripcion', 'Descripción del rol')
            ->assertJsonPath('rol.st_registro', true);
        $this->assertDatabaseHas('roles', ['idRol' => $rol->idRol, 'nombreRol' => 'Rol detalle', 'descripcion' => 'Descripción del rol']);
    }

    public function test_detalles_incluyen_conteos_reales_incluso_bienes_inactivos_y_ceros(): void
    {
        $tipo = Tipo::create(['nombre' => 'Tipo con bienes']);
        $tipoVacio = Tipo::create(['nombre' => 'Tipo vacío']);
        $marca = Marca::create(['nombre' => 'Marca con bienes']);
        $marcaVacia = Marca::create(['nombre' => 'Marca vacía']);
        $modelo = Modelo::create(['idMarca' => $marca->idMarca, 'nombre' => 'Modelo con bienes']);
        $modeloVacio = Modelo::create(['idMarca' => $marca->idMarca, 'nombre' => 'Modelo vacío']);
        $estado = Estado::create(['nombre' => 'Estado con bienes']);
        $estadoVacio = Estado::create(['nombre' => 'Estado vacío']);
        $rolConUsuarios = Rol::create(['nombreRol' => 'Rol con usuarios']);
        $rolVacio = Rol::create(['nombreRol' => 'Rol vacío']);

        Bien::create(['idTipo' => $tipo->idTipo, 'idMarca' => $marca->idMarca, 'idModelo' => $modelo->idModelo, 'idEstado' => $estado->idEstado, 'descripcion' => 'Bien activo']);
        Bien::create(['idTipo' => $tipo->idTipo, 'idMarca' => $marca->idMarca, 'idModelo' => $modelo->idModelo, 'idEstado' => $estado->idEstado, 'descripcion' => 'Bien inactivo', 'st_registro' => false]);
        $bienEliminado = Bien::create(['idTipo' => $tipo->idTipo, 'idMarca' => $marca->idMarca, 'idModelo' => $modelo->idModelo, 'idEstado' => $estado->idEstado, 'descripcion' => 'Bien eliminado lógicamente']);
        $bienEliminado->delete();

        $personal = Personal::create([
            'nombre' => 'Usuario',
            'apellido' => 'Sintético',
            'dni' => '90000001',
            'st_registro' => true,
        ]);
        Usuario::create([
            'nickname' => 'catalogo-conteo-' . uniqid(),
            'password' => 'password-seguro-de-prueba',
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rolConUsuarios->idRol,
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach ([
            ['/tipo/obtener?id_tipo=' . $tipo->idTipo, 'tipo', 2],
            ['/marca/obtener?id_marca=' . $marca->idMarca, 'marca', 2],
            ['/modelo/obtener?id_modelo=' . $modelo->idModelo, 'modelo', 2],
            ['/estado/obtener?id_estado=' . $estado->idEstado, 'estado', 2],
            ['/tipo/obtener?id_tipo=' . $tipoVacio->idTipo, 'tipo', 0],
            ['/marca/obtener?id_marca=' . $marcaVacia->idMarca, 'marca', 0],
            ['/modelo/obtener?id_modelo=' . $modeloVacio->idModelo, 'modelo', 0],
            ['/estado/obtener?id_estado=' . $estadoVacio->idEstado, 'estado', 0],
        ] as [$ruta, $clave, $esperado]) {
            $this->getJson($ruta)->assertOk()->assertJsonPath($clave . '.bienes_count', $esperado);
        }

        $this->getJson('/rol/obtener?id_rol=' . $rolConUsuarios->idRol)
            ->assertOk()
            ->assertJsonPath('rol.usuarios_count', 1)
            ->assertJsonMissingPath('rol.usuarios.0');
        $this->getJson('/rol/obtener?id_rol=' . $rolVacio->idRol)
            ->assertOk()
            ->assertJsonPath('rol.usuarios_count', 0);
    }

    public function test_conteos_de_bienes_y_usuarios_respetan_el_ambito_del_coordinador(): void
    {
        $institucion = Institucion::create(['ruc' => '20123456780', 'nombre' => 'Institución de alcance de catálogo']);
        $programaPermitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa permitido para conteos',
        ]);
        $programaAjeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno para conteos',
        ]);
        $salaPermitida = Sala::create([
            'idProgramaEstudio' => $programaPermitido->idProgramaEstudio,
            'nombre' => 'Sala de alcance permitida',
        ]);
        $salaAjena = Sala::create([
            'idProgramaEstudio' => $programaAjeno->idProgramaEstudio,
            'nombre' => 'Sala de alcance ajena',
        ]);
        $tipo = Tipo::create(['nombre' => 'Tipo con alcance']);
        $estado = Estado::create(['nombre' => 'Estado con alcance']);
        Bien::create(['idSala' => $salaPermitida->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado, 'descripcion' => 'Bien dentro del alcance']);
        Bien::create(['idSala' => $salaAjena->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado, 'descripcion' => 'Bien fuera del alcance']);

        $rolObjetivo = Rol::create(['nombreRol' => 'Rol de conteo limitado']);
        $personalPermitido = Personal::create([
            'apellido' => 'Prueba', 'nombre' => 'Permitido', 'dni' => (string) random_int(10000000, 99999999),
        ]);
        $personalAjeno = Personal::create([
            'apellido' => 'Prueba', 'nombre' => 'Ajeno', 'dni' => (string) random_int(10000000, 99999999),
        ]);
        $this->createUserForPersonal($personalPermitido, 'Rol de conteo limitado', [$programaPermitido->idProgramaEstudio]);
        $this->createUserForPersonal($personalAjeno, 'Rol de conteo limitado', [$programaAjeno->idProgramaEstudio]);

        $this->withAuthenticatedSession([
            'nomRol' => 'Coordinador de Area',
            'programas' => [$programaPermitido->idProgramaEstudio],
        ]);

        $this->getJson('/tipo/obtener?id_tipo=' . $tipo->idTipo)
            ->assertOk()
            ->assertJsonPath('tipo.bienes_count', 1);
        $this->getJson('/rol/obtener?id_rol=' . $rolObjetivo->idRol)
            ->assertOk()
            ->assertJsonPath('rol.usuarios_count', 1)
            ->assertJsonMissingPath('rol.usuarios');
    }

    public function test_detalles_rechazan_identificadores_invalidos_y_registros_inexistentes(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach ([
            ['/tipo/obtener', 'id_tipo'],
            ['/marca/obtener', 'id_marca'],
            ['/modelo/obtener', 'id_modelo'],
            ['/estado/obtener', 'id_estado'],
            ['/rol/obtener', 'id_rol'],
        ] as [$ruta, $parametro]) {
            $this->getJson($ruta . '?' . $parametro . '=999999')->assertNotFound();
            $this->getJson($ruta . '?' . $parametro . '%5B%5D=invalid')->assertUnprocessable();
        }
    }

    public function test_pantalla_unificada_de_catalogos_entrega_la_tabla_datatable_y_sus_cinco_pestanas(): void
    {
        $response = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->get('/modulo/catalogos')
            ->assertOk()
            ->assertSee('id="catalogTable"', false)
            ->assertSee('<th class="text-center">ID</th>', false)
            ->assertSee('id="catalogDataTableShell"', false)
            ->assertSee('id="catalogTableStatus"', false)
            ->assertSee('dataTables.bootstrap5.min.css', false);

        foreach (['tipo', 'marca', 'modelo', 'estado', 'rol'] as $catalogo) {
            $response->assertSee('data-catalog="' . $catalogo . '"', false);
        }
    }
}
