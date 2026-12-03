<?php

namespace Tests\Feature;

use App\Models\Dependencia;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Sala;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReporteResponsablesScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_conserva_responsables_snapshot_completos_en_reporte(): void
    {
        $datos = $this->crearEscenario();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $respuesta = $this->getJson('/reporte/inventarios?id_inventario=' . $datos['inventario']->idInventario)
            ->assertOk();

        $respuesta->assertJsonPath('listar.0.idCoordinadorArea', $datos['autorizado']->idPersonal)
            ->assertJsonPath('listar.0.nombreCoordinadorArea', 'Responsable autorizado visible')
            ->assertJsonPath('listar.0.idAsistenteAreaT1', $datos['ajeno']->idPersonal)
            ->assertJsonPath('listar.0.nombreAsistenteAreaT1', 'Responsable de otro programa privado')
            ->assertJsonPath('listar.0.idAsistenteAreaT2', $datos['sinAmbito']->idPersonal)
            ->assertJsonPath('listar.0.nombreAsistenteAreaT2', 'Responsable sin ámbito privado');
    }

    public function test_roles_no_admin_reciben_solo_responsables_verificables_y_salidas_reutilizadas_las_redactan(): void
    {
        $datos = $this->crearEscenario();

        foreach (['COORDINADOR DE AREA', 'ASISTENTE DE SALA', 'CONSULTA'] as $rol) {
            $actor = $this->crearActor($rol, $datos['programa']);
            $this->withAuthenticatedSession(['idUsuario' => $actor->idUsuario]);

            $response = $this->getJson('/reporte/inventarios');
            $response->assertOk()->assertJsonCount(2, 'listar');

            $filas = collect($response->json('listar'))->keyBy('idInventario');
            $filaAutorizada = $filas->get($datos['inventario']->idInventario);
            $this->assertNotNull($filaAutorizada);
            $this->assertSame((int) $datos['autorizado']->idPersonal, (int) $filaAutorizada['idCoordinadorArea']);
            $this->assertSame('Responsable autorizado visible', $filaAutorizada['nombreCoordinadorArea']);
            $this->assertSnapshotPersonalRedactado($filaAutorizada, [
                'idAsistenteAreaT1' => 'nombreAsistenteAreaT1',
                'idAsistenteAreaT2' => 'nombreAsistenteAreaT2',
            ]);
            $this->assertPersonalIdAusente($filaAutorizada, $datos['ajeno']->idPersonal);
            $this->assertPersonalIdAusente($filaAutorizada, $datos['sinAmbito']->idPersonal);

            $filaAmbigua = $filas->get($datos['inventarioAmbiguo']->idInventario);
            $this->assertNotNull($filaAmbigua);
            $this->assertSnapshotPersonalRedactado($filaAmbigua, [
                'idCoordinadorArea' => 'nombreCoordinadorArea',
            ]);
            $this->assertPersonalIdAusente($filaAmbigua, $datos['ambiguo']->idPersonal);
            $this->assertStringNotContainsString('Responsable de otro programa privado', $response->getContent());
            $this->assertStringNotContainsString('Responsable sin ámbito privado', $response->getContent());
            $this->assertStringNotContainsString('Responsable en sala ambigua privado', $response->getContent());

            // The same sanitized inventory payload feeds both report formats.
            $this->get('/reporte/imprimir?id_inventario=' . $datos['inventario']->idInventario)
                ->assertOk()
                ->assertSee('Responsable autorizado visible')
                ->assertDontSee('Responsable de otro programa privado')
                ->assertDontSee('Responsable sin ámbito privado');

            $excel = $this->get('/reporte/excel?id_inventario=' . $datos['inventario']->idInventario)->assertOk();
            $archivo = tempnam(sys_get_temp_dir(), 'reporte_responsables_scope_');
            try {
                file_put_contents($archivo, $excel->getContent());
                $zip = new \ZipArchive();
                $this->assertTrue($zip->open($archivo) === true);
                $strings = (string) $zip->getFromName('xl/sharedStrings.xml');
                $zip->close();
                $this->assertStringContainsString('Responsable autorizado visible', $strings);
                $this->assertStringNotContainsString('Responsable de otro programa privado', $strings);
                $this->assertStringNotContainsString('Responsable sin ámbito privado', $strings);
            } finally {
                if (is_file($archivo)) unlink($archivo);
            }

            $this->getJson('/reporte/inventarios?id_sala=' . $datos['salaAjena']->idSala)->assertNotFound();
        }

        // Redaction affects only the response, never the persisted snapshot.
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $datos['inventario']->idInventario,
            'idCoordinadorArea' => $datos['autorizado']->idPersonal,
            'nombreCoordinadorArea' => 'Responsable autorizado visible',
            'idAsistenteAreaT1' => $datos['ajeno']->idPersonal,
            'nombreAsistenteAreaT1' => 'Responsable de otro programa privado',
            'idAsistenteAreaT2' => $datos['sinAmbito']->idPersonal,
            'nombreAsistenteAreaT2' => 'Responsable sin ámbito privado',
        ]);
        $this->assertDatabaseHas('inventarios', [
            'idInventario' => $datos['inventarioAmbiguo']->idInventario,
            'idCoordinadorArea' => $datos['ambiguo']->idPersonal,
            'nombreCoordinadorArea' => 'Responsable en sala ambigua privado',
        ]);
    }

    private function assertSnapshotPersonalRedactado(array $inventario, array $campos): void
    {
        foreach ($campos as $campoId => $campoNombre) {
            $this->assertArrayHasKey($campoId, $inventario);
            $this->assertArrayHasKey($campoNombre, $inventario);
            $this->assertNull($inventario[$campoId], "{$campoId} debe quedar nulo.");
            $this->assertNull($inventario[$campoNombre], "{$campoNombre} debe quedar nulo.");
        }
    }

    private function assertPersonalIdAusente(array $datos, int $idPersonal): void
    {
        $valores = [];
        $this->recopilarValoresEscalares($datos, $valores);
        $this->assertNotContains($idPersonal, $valores, "El identificador personal oculto {$idPersonal} aparece en otra propiedad.");
        $this->assertNotContains((string) $idPersonal, $valores, "El identificador personal oculto {$idPersonal} aparece como texto en otra propiedad.");
    }

    private function recopilarValoresEscalares(array $datos, array &$valores): void
    {
        foreach ($datos as $valor) {
            if (is_array($valor)) {
                $this->recopilarValoresEscalares($valor, $valores);
            } elseif (is_scalar($valor)) {
                $valores[] = $valor;
            }
        }
    }

    private function crearEscenario(): array
    {
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución reporte ámbito ' . Str::random(8),
            'st_registro' => true,
        ]);
        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa autorizado ' . Str::random(8),
            'st_registro' => true,
        ]);
        $programaAjeno = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa ajeno ' . Str::random(8),
            'st_registro' => true,
        ]);
        $dependenciaAjena = Dependencia::create([
            'nombre' => 'Dependencia ajena ' . Str::random(8),
            'st_registro' => true,
        ]);
        $sala = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala autorizada ' . Str::random(8),
            'st_registro' => true,
        ]);
        $salaAjena = Sala::create([
            'idProgramaEstudio' => $programaAjeno->idProgramaEstudio,
            'nombre' => 'Sala ajena ' . Str::random(8),
            'st_registro' => true,
        ]);
        $salaAmbigua = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idDependencia' => $dependenciaAjena->idDependencia,
            'nombre' => 'Sala ambigua ' . Str::random(8),
            'st_registro' => true,
        ]);

        $autorizado = $this->crearPersonal('Responsable autorizado visible');
        $ajeno = $this->crearPersonal('Responsable de otro programa privado');
        $sinAmbito = $this->crearPersonal('Responsable sin ámbito privado');
        $ambiguo = $this->crearPersonal('Responsable en sala ambigua privado');
        $programa->update(['idCoordinadorArea' => $autorizado->idPersonal]);
        $programaAjeno->update(['idCoordinadorArea' => $ajeno->idPersonal]);

        $inventario = $this->crearInventario($programa, $sala, '00000101', [
            'idCoordinadorArea' => $autorizado->idPersonal,
            'nombreCoordinadorArea' => 'Responsable autorizado visible',
            'idAsistenteAreaT1' => $ajeno->idPersonal,
            'nombreAsistenteAreaT1' => 'Responsable de otro programa privado',
            'idAsistenteAreaT2' => $sinAmbito->idPersonal,
            'nombreAsistenteAreaT2' => 'Responsable sin ámbito privado',
        ]);
        $inventarioAmbiguo = $this->crearInventario($programa, $sala, '00000102', [
            'idCoordinadorArea' => $ambiguo->idPersonal,
            'nombreCoordinadorArea' => 'Responsable en sala ambigua privado',
        ]);

        // This is a real Personal relationship, but its only inventory-based
        // scope link is through a room with both organizational assignments.
        $this->crearInventario($programa, $salaAmbigua, '00000103', [
            'idDependencia' => $dependenciaAjena->idDependencia,
            'idCoordinadorArea' => $ambiguo->idPersonal,
            'nombreCoordinadorArea' => 'Responsable en sala ambigua privado',
        ]);

        return compact(
            'institucion', 'programa', 'programaAjeno', 'dependenciaAjena', 'sala', 'salaAjena', 'salaAmbigua',
            'autorizado', 'ajeno', 'sinAmbito', 'ambiguo', 'inventario', 'inventarioAmbiguo'
        );
    }

    private function crearPersonal(string $nombre): Personal
    {
        return Personal::create([
            // Use high synthetic IDs so recursive response checks can reliably
            // detect a leaked Personal identifier without matching other tables.
            'idPersonal' => random_int(700000000, 900000000),
            'apellido' => 'Prueba',
            'nombre' => $nombre,
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);
    }

    private function crearActor(string $rolNombre, Programa_Estudio $programa): Usuario
    {
        $personal = $this->crearPersonal('Actor ' . $rolNombre . ' ' . Str::random(6));
        $rol = Rol::firstOrCreate(
            ['nombreRol' => $rolNombre],
            ['descripcion' => 'Rol sintético para pruebas de reportes', 'st_registro' => true]
        );
        $usuario = Usuario::create([
            'nickname' => Str::lower(Str::random(16)),
            'password' => Str::random(24),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => true,
        ]);
        $usuario->usuarioProgramaEstudios()->create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'acceso' => true,
        ]);

        return $usuario;
    }

    private function crearInventario(Programa_Estudio $programa, Sala $sala, string $numero, array $snapshot): Inventario
    {
        return Inventario::create(array_merge([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-II',
            'numero' => $numero,
            'fechaEntrega' => now()->toDateString(),
            'st_inventario' => 'CERRADO',
            'st_registro' => true,
        ], $snapshot));
    }
}
