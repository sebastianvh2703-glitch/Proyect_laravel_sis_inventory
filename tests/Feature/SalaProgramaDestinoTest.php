<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Bien;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\HistorialAdscripcionSala;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SalaProgramaDestinoTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrador_puede_mover_sala_a_cualquier_programa_activo(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $admin = $this->crearUsuario('Administrador', []);

        $this->sesion($admin)->postJson('/sala/editar', $this->datosEdicion($sala, $destino))
            ->assertOk();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $destino->idProgramaEstudio,
        ]);
    }

    public function test_coordinador_puede_mover_sala_a_programa_activo_asignado(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $coordinador = $this->crearUsuario('Coordinador de Area', [
            $origen->idProgramaEstudio,
            $destino->idProgramaEstudio,
        ]);

        $this->sesion($coordinador)->postJson('/sala/editar', $this->datosEdicion($sala, $destino))
            ->assertOk();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $destino->idProgramaEstudio,
        ]);
    }

    public function test_coordinador_no_puede_mover_sala_a_programa_activo_no_asignado(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $coordinador = $this->crearUsuario('Coordinador de Area', [$origen->idProgramaEstudio]);

        $this->sesion($coordinador)->postJson('/sala/editar', $this->datosEdicion($sala, $destino))
            ->assertForbidden();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $origen->idProgramaEstudio,
        ]);
    }

    public function test_asistente_no_puede_editar_sala_mediante_peticion_directa(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $asistente = $this->crearUsuario('Asistente de Sala', [
            $origen->idProgramaEstudio,
            $destino->idProgramaEstudio,
        ]);

        $this->sesion($asistente)->postJson('/sala/editar', $this->datosEdicion($sala, $destino))
            ->assertForbidden();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $origen->idProgramaEstudio,
        ]);
    }

    public function test_usuario_consulta_no_puede_editar_sala_mediante_peticion_directa(): void
    {
        [$programa] = $this->crearProgramas();
        $sala = $this->crearSala($programa);
        $consulta = $this->crearUsuario('Consulta', [$programa->idProgramaEstudio]);

        $this->sesion($consulta)->postJson('/sala/editar', $this->datosEdicion($sala, $programa))
            ->assertForbidden();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
        ]);
    }

    public function test_usuario_no_administrador_no_puede_usar_programa_inactivo_como_destino(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $destino->update(['st_registro' => false]);
        $sala = $this->crearSala($origen);
        $coordinador = $this->crearUsuario('Coordinador de Area', [
            $origen->idProgramaEstudio,
            $destino->idProgramaEstudio,
        ]);

        $this->sesion($coordinador)->postJson('/sala/editar', $this->datosEdicion($sala, $destino))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idProgramaEstudio');

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $origen->idProgramaEstudio,
        ]);
    }

    public function test_usuario_sin_acceso_a_sala_actual_no_puede_editarla_aunque_tenga_acceso_al_destino(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $coordinador = $this->crearUsuario('Coordinador de Area', [$destino->idProgramaEstudio]);

        $this->sesion($coordinador)->postJson('/sala/editar', $this->datosEdicion($sala, $destino))
            ->assertForbidden();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $origen->idProgramaEstudio,
        ]);
    }

    public function test_peticion_directa_manipulada_no_puede_cambiar_programa_almacenado(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $coordinador = $this->crearUsuario('Coordinador de Area', [$origen->idProgramaEstudio]);

        // Esta petición envía manualmente un ID fuera de las asignaciones de la sesión.
        $this->sesion($coordinador)->postJson('/sala/editar', [
            'id' => $sala->idSala,
            'idProgramaEstudio' => $destino->idProgramaEstudio,
            'nombre' => $sala->nombre,
        ])->assertForbidden();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $origen->idProgramaEstudio,
        ]);
    }

    public function test_puede_cambiar_programa_si_la_sala_no_tiene_dependencias(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $admin = $this->crearUsuario('Administrador', []);

        $this->sesion($admin)->postJson('/sala/editar', $this->datosEdicion($sala, $destino))
            ->assertOk();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $destino->idProgramaEstudio,
        ]);
    }

    public function test_cambio_de_adscripcion_conserva_grupos_activos_e_inactivos(): void
    {
        foreach ([true, false] as $activo) {
            [$origen, $destino] = $this->crearProgramas();
            $sala = $this->crearSala($origen);
            $grupo = Grupo::create([
                'idSala' => $sala->idSala,
                'nombre' => 'Grupo ' . Str::random(8),
                'st_registro' => $activo,
            ]);

            $this->cambiarAdscripcionConHistorial($sala, $origen, $destino);
            $this->assertDatabaseHas('grupos', ['idGrupo' => $grupo->idGrupo, 'idSala' => $sala->idSala, 'st_registro' => $activo]);
        }
    }

    public function test_cambio_de_adscripcion_conserva_bienes_activos_e_inactivos(): void
    {
        foreach ([true, false] as $activo) {
            [$origen, $destino] = $this->crearProgramas();
            $sala = $this->crearSala($origen);
            $bien = $this->crearBien($sala, null, $activo);

            $this->assertNull($bien->idGrupo);
            $this->cambiarAdscripcionConHistorial($sala, $origen, $destino);
            $this->assertDatabaseHas('bienes', ['idBien' => $bien->idBien, 'idSala' => $sala->idSala, 'st_registro' => $activo]);
        }
    }

    public function test_inventario_abierto_impide_cambiar_adscripcion(): void
    {
        $this->intentarCambioConInventarioAbierto();
    }

    public function test_inventario_cerrado_conserva_su_historial_al_cambiar_adscripcion(): void
    {
        $this->intentarCambioConInventario('CERRADO');
    }

    public function test_inventario_anulado_conserva_su_historial_al_cambiar_adscripcion(): void
    {
        $this->intentarCambioConInventario('ANULADO');
    }

    public function test_inventario_sin_detalles_conserva_su_historial_al_cambiar_adscripcion(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $inventario = $this->crearInventario($sala, 'CERRADO');

        $this->assertDatabaseMissing('detalle_inventarios', ['idInventario' => $inventario->idInventario]);
        $this->cambiarAdscripcionConHistorial($sala, $origen, $destino);
    }

    public function test_grupo_eliminado_logicamente_se_conserva_al_cambiar_adscripcion(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $grupo = Grupo::create([
            'idSala' => $sala->idSala,
            'nombre' => 'Grupo eliminado ' . Str::random(8),
            'st_registro' => false,
        ]);
        $grupo->delete();

        $this->cambiarAdscripcionConHistorial($sala, $origen, $destino);
        $this->assertDatabaseHas('grupos', ['idGrupo' => $grupo->idGrupo, 'idSala' => $sala->idSala]);
    }

    public function test_bien_eliminado_logicamente_se_conserva_al_cambiar_adscripcion(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $bien = $this->crearBien($sala, null, false);
        $bien->delete();

        $this->cambiarAdscripcionConHistorial($sala, $origen, $destino);
        $this->assertDatabaseHas('bienes', ['idBien' => $bien->idBien, 'idSala' => $sala->idSala]);
    }

    public function test_inventario_eliminado_logicamente_se_conserva_al_cambiar_adscripcion(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $inventario = $this->crearInventario($sala, 'ANULADO');
        $inventario->delete();

        $this->cambiarAdscripcionConHistorial($sala, $origen, $destino);
        $this->assertDatabaseHas('inventarios', ['idInventario' => $inventario->idInventario, 'idSala' => $sala->idSala]);
    }

    public function test_editar_otros_campos_permite_mantener_programa_con_dependencias(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $grupo = Grupo::create([
            'idSala' => $sala->idSala,
            'nombre' => 'Grupo conservado ' . Str::random(8),
            'st_registro' => true,
        ]);
        $admin = $this->crearUsuario('Administrador', []);

        $this->sesion($admin)->postJson('/sala/editar', [
            'id' => $sala->idSala,
            'idProgramaEstudio' => $origen->idProgramaEstudio,
            'nombre' => 'Sala editada',
            'ubicacion' => 'Segundo piso',
        ])->assertOk();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $origen->idProgramaEstudio,
            'nombre' => 'Sala editada',
            'ubicacion' => 'Segundo piso',
        ]);
    }

    public function test_admin_puede_dejar_sala_sin_adscripcion_conservando_historial(): void
    {
        [$origen] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $grupo = Grupo::create([
            'idSala' => $sala->idSala,
            'nombre' => 'Grupo con programa ' . Str::random(8),
            'st_registro' => true,
        ]);
        $admin = $this->crearUsuario('Administrador', []);

        $this->sesion($admin)->postJson('/sala/editar', [
            'id' => $sala->idSala,
            'idProgramaEstudio' => null,
            'nombre' => $sala->nombre,
        ])->assertOk();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => null,
        ]);
        $this->assertDatabaseHas('grupos', ['idGrupo' => $grupo->idGrupo, 'idSala' => $sala->idSala]);
        $this->assertTrue(HistorialAdscripcionSala::query()->where('idSala', $sala->idSala)
            ->where('idProgramaEstudio', $origen->idProgramaEstudio)->whereNotNull('fechaFin')->exists());
    }

    public function test_puede_cambiar_a_null_si_no_hay_dependencias_y_es_administrador(): void
    {
        [$origen] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $admin = $this->crearUsuario('Administrador', []);

        $this->sesion($admin)->postJson('/sala/editar', [
            'id' => $sala->idSala,
            'idProgramaEstudio' => null,
            'nombre' => $sala->nombre,
        ])->assertOk();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => null,
        ]);
    }

    private function crearProgramas(): array
    {
        $institucion = Institucion::create([
            'ruc' => (string) random_int(10000000000, 99999999999),
            'nombre' => 'Institución salas ' . Str::random(8),
        ]);

        return [
            Programa_Estudio::create([
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Programa origen ' . Str::random(8),
                'st_registro' => true,
            ]),
            Programa_Estudio::create([
                'idInstitucion' => $institucion->idInstitucion,
                'nombre' => 'Programa destino ' . Str::random(8),
                'st_registro' => true,
            ]),
        ];
    }

    private function crearSala(Programa_Estudio $programa): Sala
    {
        $sala = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala ' . Str::random(8),
            'st_registro' => true,
        ]);
        HistorialAdscripcionSala::create([
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idDependencia' => null,
            'tipoUnidad' => 'PROGRAMA',
            'nombreUnidad' => $programa->nombre,
            'fechaInicio' => now(),
            'fechaFin' => null,
            'motivo' => 'Adscripción inicial sintética.',
            'fechaRegistro' => now(),
        ]);
        return $sala;
    }

    private function crearUsuario(string $nombreRol, array $programas): Usuario
    {
        $personal = Personal::create([
            'apellido' => 'Prueba',
            'nombre' => 'Sala',
            'dni' => (string) random_int(10000000, 99999999),
            'st_registro' => true,
        ]);

        return $this->createUserForPersonal($personal, $nombreRol, $programas);
    }

    private function sesion(Usuario $usuario): static
    {
        return $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
    }

    private function datosEdicion(Sala $sala, Programa_Estudio $destino): array
    {
        return [
            'id' => $sala->idSala,
            'idProgramaEstudio' => $destino->idProgramaEstudio,
            'nombre' => $sala->nombre,
        ];
    }

    private function cambiarAdscripcionConHistorial(Sala $sala, Programa_Estudio $origen, Programa_Estudio $destino): void
    {
        $admin = $this->crearUsuario('Administrador', []);

        $this->sesion($admin)->postJson('/sala/editar', $this->datosEdicion($sala, $destino))
            ->assertOk();

        $this->assertDatabaseHas('salas', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $destino->idProgramaEstudio,
        ]);
        $this->assertDatabaseHas('historial_adscripciones_sala', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $origen->idProgramaEstudio,
            'tipoUnidad' => 'PROGRAMA',
        ]);
        $this->assertDatabaseHas('historial_adscripciones_sala', [
            'idSala' => $sala->idSala,
            'idProgramaEstudio' => $destino->idProgramaEstudio,
            'fechaFin' => null,
        ]);
    }

    private function intentarCambioConInventario(string $estado): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $inventario = $this->crearInventario($sala, $estado);

        $this->cambiarAdscripcionConHistorial($sala, $origen, $destino);
        $this->assertDatabaseHas('inventarios', ['idInventario' => $inventario->idInventario, 'idSala' => $sala->idSala, 'idProgramaEstudio' => $origen->idProgramaEstudio]);
    }

    private function intentarCambioConInventarioAbierto(): void
    {
        [$origen, $destino] = $this->crearProgramas();
        $sala = $this->crearSala($origen);
        $this->crearInventario($sala, 'ABIERTO');
        $admin = $this->crearUsuario('Administrador', []);
        $this->sesion($admin)->postJson('/sala/editar', $this->datosEdicion($sala, $destino))
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede cambiar la adscripción mientras haya un inventario abierto en la sala.');
        $this->assertDatabaseHas('salas', ['idSala' => $sala->idSala, 'idProgramaEstudio' => $origen->idProgramaEstudio]);
        $this->assertDatabaseMissing('historial_adscripciones_sala', ['idSala' => $sala->idSala, 'idProgramaEstudio' => $destino->idProgramaEstudio]);
    }

    private function crearBien(Sala $sala, ?Grupo $grupo, bool $activo): Bien
    {
        $tipo = Tipo::create(['nombre' => 'Tipo sala ' . Str::random(8), 'st_registro' => true]);
        $estado = Estado::create(['nombre' => 'Estado sala ' . Str::random(8), 'st_registro' => true]);

        return Bien::create([
            'idSala' => $sala->idSala,
            'idGrupo' => $grupo?->idGrupo,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'descripcion' => 'Bien de prueba',
            'st_registro' => $activo,
        ]);
    }

    private function crearInventario(Sala $sala, string $estado): Inventario
    {
        $coordinador = Personal::create([
            'apellido' => 'Coordinador',
            'nombre' => 'Inventario',
            'dni' => (string) random_int(10000000, 99999999),
        ]);
        $asistente = Personal::create([
            'apellido' => 'Asistente',
            'nombre' => 'Inventario',
            'dni' => (string) random_int(10000000, 99999999),
        ]);

        return Inventario::create([
            'idProgramaEstudio' => $sala->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-I',
            'numero' => str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'st_inventario' => $estado,
            'st_registro' => true,
        ]);
    }
}
