<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramaInstitucionListadoTest extends TestCase
{
    use RefreshDatabase;

    public function test_lista_de_instituciones_conserva_campos_orden_y_registros_inactivos(): void
    {
        $segunda = Institucion::create([
            'ruc' => '20123456789',
            'nombre' => 'Institución Zeta',
            'director' => 'Dirección de prueba',
            'st_registro' => false,
        ]);
        $primera = Institucion::create([
            'ruc' => '20987654321',
            'nombre' => 'Institución Alfa',
            'director' => 'Responsable de prueba',
            'st_registro' => true,
        ]);

        $response = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/institucion/listar')
            ->assertOk();

        $filas = $response->json('listar');
        $this->assertSame([$primera->idInstitucion, $segunda->idInstitucion], array_column($filas, 'idInstitucion'));
        $response->assertJsonPath('listar.0.ruc', '20987654321')
            ->assertJsonPath('listar.0.nombre', 'Institución Alfa')
            ->assertJsonPath('listar.0.director', 'Responsable de prueba')
            ->assertJsonPath('listar.1.st_registro', false);
    }

    public function test_lista_de_programas_conserva_institucion_responsable_y_orden(): void
    {
        $institucion = Institucion::create([
            'ruc' => '20123456789',
            'nombre' => 'Institución para programas',
        ]);
        $responsable = Personal::create([
            'apellido' => 'Responsable Prueba',
            'nombre' => 'Coordinador',
            'dni' => (string) random_int(10000000, 99999999),
        ]);
        $zeta = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa Zeta',
            'idCoordinadorArea' => $responsable->idPersonal,
            'st_registro' => false,
        ]);
        $alfa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa Alfa',
            'idCoordinadorArea' => $responsable->idPersonal,
            'st_registro' => true,
        ]);

        $response = $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->getJson('/programaestudio/listar')
            ->assertOk();

        $filas = $response->json('listar');
        $this->assertSame([$alfa->idProgramaEstudio, $zeta->idProgramaEstudio], array_column($filas, 'idProgramaEstudio'));
        $response->assertJsonPath('listar.0.institucion.nombre', 'Institución para programas')
            ->assertJsonPath('listar.0.coordinador_area.idPersonal', $responsable->idPersonal)
            ->assertJsonPath('listar.0.coordinador_area.nombre', 'Coordinador')
            ->assertJsonPath('listar.1.st_registro', false);
    }

    public function test_lista_de_programas_respeta_el_alcance_y_roles_sin_acceso_a_instituciones(): void
    {
        $institucion = Institucion::create([
            'ruc' => '20123456789',
            'nombre' => 'Institución para alcance',
        ]);
        $permitido = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa permitido',
        ]);
        Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno',
        ]);

        $this->withAuthenticatedSession([
            'nomRol' => 'Consulta',
            'programas' => [$permitido->idProgramaEstudio],
        ])->getJson('/programaestudio/listar')->assertOk()
            ->assertJsonCount(1, 'listar')
            ->assertJsonPath('listar.0.idProgramaEstudio', $permitido->idProgramaEstudio);

        $this->getJson('/institucion/listar')->assertForbidden();
    }

    public function test_filtros_de_inventarios_en_reportes_rechazan_identificadores_invalidos(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $this->getJson('/reporte/inventarios?id_programa_estudio=no-es-id')->assertUnprocessable();
        $this->getJson('/reporte/inventarios?id_sala=0')->assertUnprocessable();
        $this->getJson('/reporte/inventarios?id_dependencia=999999')->assertUnprocessable();
        $this->getJson('/reporte/inventarios?id_inventario=999999')->assertUnprocessable();
    }
}
