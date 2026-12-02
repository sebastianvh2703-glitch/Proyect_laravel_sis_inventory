<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Inventario;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DetalleInventarioFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_se_puede_cerrar_un_inventario_sin_detalles(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678901',
            'nombre' => 'Institución prueba',
            'direccion' => 'Av. Principal 123',
            'telefono' => '987654321',
            'email' => 'info@test.com',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Ramirez',
            'nombre' => 'Ana',
            'dni' => '12345678',
            'email' => 'ana@test.com',
            'telefono' => '999111222',
            'direccion' => 'Jr. Prueba 1',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Pérez',
            'nombre' => 'Luis',
            'dni' => '87654321',
            'email' => 'luis@test.com',
            'telefono' => '999333444',
            'direccion' => 'Jr. Prueba 2',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Ingeniería de Sistemas',
            'descripcion' => 'Programa de prueba',
            'observacion' => 'Ejemplo',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
        ]);

        $sala = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Laboratorio 01',
            'ubicacion' => 'Piso 2',
            'observacion' => 'Sala de prueba',
        ]);

        $inventario = Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026',
            'numero' => '00000002',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => '2026-10-15',
            'observacion' => 'Inventario sin detalle',
            'st_inventario' => 'ABIERTO',
        ]);

        $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->postJson('/inventario/estado', [
                'id_inventario' => $inventario->idInventario,
                'st_inventario' => 'CERRADO',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se puede cerrar un inventario sin bienes registrados.');
    }

    public function test_al_crear_un_inventario_se_copia_los_bienes_de_la_sala_al_detalle(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678903',
            'nombre' => 'Institución bienes de sala',
            'direccion' => 'Av. Snapshot 123',
            'telefono' => '987654329',
            'email' => 'snapshot@test.com',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Rojas',
            'nombre' => 'Marta',
            'dni' => '33445566',
            'email' => 'marta@test.com',
            'telefono' => '999111225',
            'direccion' => 'Jr. Prueba 12',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Lima',
            'nombre' => 'Pedro',
            'dni' => '44556677',
            'email' => 'pedro@test.com',
            'telefono' => '999333447',
            'direccion' => 'Jr. Prueba 13',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa snapshot',
            'descripcion' => 'Programa de prueba snapshot',
            'observacion' => 'Ejemplo snapshot',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
        ]);

        $this->createUserForPersonal($coordinador, 'COORDINADOR', [$programa->idProgramaEstudio]);
        $this->createUserForPersonal($asistente, 'ASISTENTE DE SALA', [$programa->idProgramaEstudio]);

        $sala = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala snapshot',
            'ubicacion' => 'Piso 5',
            'observacion' => 'Sala de snapshot',
        ]);

        $tipo = Tipo::create([
            'nombre' => 'Equipo',
            'st_registro' => true,
        ]);

        $estado = Estado::create([
            'nombre' => 'Bueno',
            'st_registro' => true,
        ]);

        $grupo = Grupo::create([
            'idSala' => $sala->idSala,
            'nombre' => 'Grupo snapshot',
            'observacion' => 'Grupo de prueba',
            'st_registro' => true,
        ]);

        $marca = Marca::create([
            'nombre' => 'Marca snapshot',
            'st_registro' => true,
        ]);

        $modelo = Modelo::create([
            'idMarca' => $marca->idMarca,
            'nombre' => 'Modelo snapshot',
            'st_registro' => true,
        ]);

        $bien1 = Bien::create([
            'idSala' => $sala->idSala,
            'idGrupo' => $grupo->idGrupo,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'idMarca' => $marca->idMarca,
            'idModelo' => $modelo->idModelo,
            'cbi' => 'CBI-001',
            'codigoPatrimonial' => 'PAT-SNAPSHOT-001',
            'color' => 'NEGRO-SNAPSHOT',
            'descripcion' => 'Monitor principal',
            'serieMedida' => 'LED-21',
            'otrasEspecificaciones' => 'Pantalla 21',
            'st_registro' => true,
        ]);

        $bien2 = Bien::create([
            'idSala' => $sala->idSala,
            'idGrupo' => $grupo->idGrupo,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'idMarca' => $marca->idMarca,
            'idModelo' => $modelo->idModelo,
            'cbi' => 'CBI-002',
            'descripcion' => 'Teclado',
            'serieMedida' => 'KB-01',
            'otrasEspecificaciones' => 'USB',
            'st_registro' => true,
        ]);

        $grupoAdicional = Grupo::create([
            'idSala' => $sala->idSala,
            'nombre' => 'Grupo snapshot adicional',
            'st_registro' => true,
        ]);
        $bien1->grupos()->sync([$grupo->idGrupo, $grupoAdicional->idGrupo]);

        $response = $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->postJson('/inventario/agregar', [
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'serie' => '2026-I',
                'numero' => '00000001',
                'inventarioDRELM' => false,
                'idCoordinadorArea' => $coordinador->idPersonal,
                'idAsistenteAreaT1' => $asistente->idPersonal,
                'fechaEntrega' => '2026-10-17',
                'observacion' => 'Inventario snapshot',
                'st_inventario' => 'ABIERTO',
            ]);

        $response->assertOk();

        $inventario = 
            \App\Models\Inventario::where('idSala', $sala->idSala)
                ->where('observacion', 'Inventario snapshot')
                ->firstOrFail();

        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien1->idBien,
            'cbi' => 'CBI-001',
            'codigoPatrimonial' => 'PAT-SNAPSHOT-001',
            'color' => 'NEGRO-SNAPSHOT',
        ]);
        $detalleBien1 = \App\Models\Detalle_Inventario::query()
            ->where('idInventario', $inventario->idInventario)->where('idBien', $bien1->idBien)->firstOrFail();
        $this->assertSame(1, \App\Models\Detalle_Inventario::query()
            ->where('idInventario', $inventario->idInventario)->where('idBien', $bien1->idBien)->count());
        $this->assertSame(['Grupo snapshot', 'Grupo snapshot adicional'], $detalleBien1->gruposSnapshot()->orderBy('nombreGrupo')->pluck('nombreGrupo')->all());

        $grupoAdicional->update(['nombre' => 'Nombre actual cambiado']);
        $bien1->grupos()->detach($grupo->idGrupo);
        $this->assertSame(['Grupo snapshot', 'Grupo snapshot adicional'], $detalleBien1->fresh()->gruposSnapshot()->orderBy('nombreGrupo')->pluck('nombreGrupo')->all());

        $bien1->update(['codigoPatrimonial' => 'PAT-ACTUALIZADO', 'color' => 'BLANCO-ACTUALIZADO']);

        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien1->idBien,
            'codigoPatrimonial' => 'PAT-SNAPSHOT-001',
            'color' => 'NEGRO-SNAPSHOT',
        ]);

        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien2->idBien,
            'cbi' => 'CBI-002',
        ]);
    }

    public function test_no_permite_dos_inventarios_abiertos_en_la_misma_sala(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678909',
            'nombre' => 'Institución inventarios abiertos',
            'direccion' => 'Av. Inventario 123',
            'telefono' => '987654326',
            'email' => 'inventarioabierto@test.com',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Soto',
            'nombre' => 'Carla',
            'dni' => '11223344',
            'email' => 'carla@test.com',
            'telefono' => '999111224',
            'direccion' => 'Jr. Prueba 10',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Vera',
            'nombre' => 'Oscar',
            'dni' => '22334455',
            'email' => 'oscar@test.com',
            'telefono' => '999333446',
            'direccion' => 'Jr. Prueba 11',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa inventario abierto',
            'descripcion' => 'Programa de prueba',
            'observacion' => 'Ejemplo',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
        ]);

        $this->createUserForPersonal($coordinador, 'COORDINADOR', [$programa->idProgramaEstudio]);
        $this->createUserForPersonal($asistente, 'ASISTENTE DE SALA', [$programa->idProgramaEstudio]);

        $sala = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala inventario abierto',
            'ubicacion' => 'Piso 4',
            'observacion' => 'Sala de prueba',
        ]);

        Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026-I',
            'numero' => '00000001',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => '2026-10-15',
            'observacion' => 'Inventario activo',
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
        ]);

        $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->postJson('/inventario/agregar', [
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'serie' => '2026-I',
                'numero' => '00000002',
                'inventarioDRELM' => false,
                'idCoordinadorArea' => $coordinador->idPersonal,
                'idAsistenteAreaT1' => $asistente->idPersonal,
                'fechaEntrega' => '2026-10-16',
                'observacion' => 'Segundo inventario abierto',
                'st_inventario' => 'ABIERTO',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Ya existe un inventario abierto en esta sala.');
    }

    public function test_se_puede_asignar_programas_a_un_usuario(): void
    {
        $rol = Rol::create([
            'nombreRol' => 'Administrador',
            'descripcion' => 'Acceso total',
            'st_registro' => true,
        ]);

        $personal = Personal::create([
            'apellido' => 'Santos',
            'nombre' => 'María',
            'dni' => '44556677',
            'email' => 'maria@test.com',
            'telefono' => '999555666',
            'direccion' => 'Jr. Prueba 9',
        ]);

        $usuario = Usuario::create([
            'nickname' => 'maria',
            'password' => Hash::make('123456'),
            'idPersonal' => $personal->idPersonal,
            'idRol' => $rol->idRol,
            'st_registro' => true,
        ]);

        $institucion = Institucion::create([
            'ruc' => '12345678902',
            'nombre' => 'Institución prueba 2',
            'direccion' => 'Av. Secundaria 456',
            'telefono' => '987654322',
            'email' => 'info2@test.com',
        ]);

        $programa1 = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Ingeniería Industrial',
            'descripcion' => 'Programa 1',
            'observacion' => 'Ejemplo 1',
            'idCoordinadorArea' => $personal->idPersonal,
            'idAsistenteAreaT1' => $personal->idPersonal,
        ]);

        $programa2 = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Contabilidad',
            'descripcion' => 'Programa 2',
            'observacion' => 'Ejemplo 2',
            'idCoordinadorArea' => $personal->idPersonal,
            'idAsistenteAreaT1' => $personal->idPersonal,
        ]);

        $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->postJson('/usuario-programa/asignar', [
                'id_usuario' => $usuario->idUsuario,
                'programas' => [
                    ['id_programa_estudio' => $programa1->idProgramaEstudio, 'acceso' => true],
                    ['id_programa_estudio' => $programa2->idProgramaEstudio, 'acceso' => false],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('men', 'Programas actualizados con éxito.');

        $this->assertDatabaseHas('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programa1->idProgramaEstudio,
            'acceso' => true,
        ]);

        $this->assertDatabaseHas('usuario_programaestudios', [
            'idUsuario' => $usuario->idUsuario,
            'idProgramaEstudio' => $programa2->idProgramaEstudio,
            'acceso' => false,
        ]);
    }

    public function test_se_asigna_la_fecha_de_entrega_hoy_cuando_no_se_envia(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678905',
            'nombre' => 'Institución fecha por defecto',
            'direccion' => 'Av. Fecha 123',
            'telefono' => '987654325',
            'email' => 'fecha@test.com',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Fecha',
            'nombre' => 'Coordinador',
            'dni' => '12345679',
            'email' => 'coordfecha@test.com',
            'telefono' => '999111223',
            'direccion' => 'Jr. Fecha 1',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Fecha',
            'nombre' => 'Asistente',
            'dni' => '87654322',
            'email' => 'asistfecha@test.com',
            'telefono' => '999333445',
            'direccion' => 'Jr. Fecha 2',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Programa fecha por defecto',
            'descripcion' => 'Programa de prueba',
            'observacion' => 'Ejemplo',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
        ]);

        $this->createUserForPersonal($coordinador, 'COORDINADOR', [$programa->idProgramaEstudio]);
        $this->createUserForPersonal($asistente, 'ASISTENTE DE SALA', [$programa->idProgramaEstudio]);

        $sala = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Sala fecha por defecto',
            'ubicacion' => 'Piso 3',
            'observacion' => 'Sala de prueba',
        ]);

        $response = $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->postJson('/inventario/agregar', [
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'serie' => sprintf('%s-%s', now()->format('Y'), now()->month <= 6 ? 'I' : 'II'),
                // El servidor debe ignorar cualquier correlativo enviado por el cliente.
                'numero' => '00000009',
                'inventarioDRELM' => false,
                'idCoordinadorArea' => $coordinador->idPersonal,
                'idAsistenteAreaT1' => $asistente->idPersonal,
                'st_inventario' => 'ABIERTO',
                'observacion' => 'Inventario sin fecha explícita',
            ]);

        $response
            ->assertStatus(200)
            ->assertJsonPath('men', 'Inventario registrado con éxito.')
            ->assertJsonPath('inventario.numero', '00000001');

        $this->assertDatabaseHas('inventarios', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => sprintf('%s-%s', now()->format('Y'), now()->month <= 6 ? 'I' : 'II'),
            'numero' => '00000001',
            'fechaEntrega' => now()->startOfDay()->toDateTimeString(),
        ]);
    }

    public function test_se_puede_agregar_un_detalle_de_inventario(): void
    {
        $institucion = Institucion::create([
            'ruc' => '12345678901',
            'nombre' => 'Institución prueba',
            'direccion' => 'Av. Principal 123',
            'telefono' => '987654321',
            'email' => 'info@test.com',
        ]);

        $coordinador = Personal::create([
            'apellido' => 'Ramirez',
            'nombre' => 'Ana',
            'dni' => '12345678',
            'email' => 'ana@test.com',
            'telefono' => '999111222',
            'direccion' => 'Jr. Prueba 1',
        ]);

        $asistente = Personal::create([
            'apellido' => 'Pérez',
            'nombre' => 'Luis',
            'dni' => '87654321',
            'email' => 'luis@test.com',
            'telefono' => '999333444',
            'direccion' => 'Jr. Prueba 2',
        ]);

        $programa = Programa_Estudio::create([
            'idInstitucion' => $institucion->idInstitucion,
            'nombre' => 'Ingeniería de Sistemas',
            'descripcion' => 'Programa de prueba',
            'observacion' => 'Ejemplo',
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
        ]);

        $sala = Sala::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'nombre' => 'Laboratorio 01',
            'ubicacion' => 'Piso 2',
            'observacion' => 'Sala de prueba',
        ]);

        $tipo = Tipo::create([
            'nombre' => 'Computo',
        ]);

        $estado = Estado::create([
            'nombre' => 'Bueno',
        ]);

        $marca = Marca::create([
            'nombre' => 'Dell',
        ]);

        $modelo = Modelo::create([
            'idMarca' => $marca->idMarca,
            'nombre' => 'Latitude 3420',
        ]);

        $grupo = Grupo::create([
            'idSala' => $sala->idSala,
            'nombre' => 'Computadoras',
            'observacion' => 'Grupo de prueba',
        ]);

        $bien = Bien::create([
            'idSala' => $sala->idSala,
            'idGrupo' => $grupo->idGrupo,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'idMarca' => $marca->idMarca,
            'idModelo' => $modelo->idModelo,
            'cbi' => 'CBI-001',
            'codigoPatrimonial' => 'PAT-MANUAL-001',
            'color' => 'GRIS-MANUAL',
            'descripcion' => 'Laptop de prueba',
            'serieMedida' => 'SN-123',
            'otrasEspecificaciones' => '16GB RAM',
        ]);

        $inventario = Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => '2026',
            'numero' => '00000001',
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $coordinador->idPersonal,
            'idAsistenteAreaT1' => $asistente->idPersonal,
            'fechaEntrega' => '2026-10-14',
            'observacion' => 'Inventario de prueba',
            'st_inventario' => 'ABIERTO',
        ]);

        $response = $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->postJson('/detalleinventario/agregar', [
                'idInventario' => $inventario->idInventario,
                'idBien' => $bien->idBien,
                'otrasEspecificaciones' => 'Detalle de prueba',
            ]);

        $response
            ->assertStatus(200)
            ->assertJsonPath('men', 'Detalle de inventario registrado con éxito.');

        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventario' => $inventario->idInventario,
            'idBien' => $bien->idBien,
            'descripcion' => 'Laptop de prueba',
            'nombreTipo' => 'Computo',
            'codigoPatrimonial' => 'PAT-MANUAL-001',
            'color' => 'GRIS-MANUAL',
        ]);

        $detalle = \App\Models\Detalle_Inventario::where('idInventario', $inventario->idInventario)
            ->where('idBien', $bien->idBien)
            ->firstOrFail();

        $bien->update(['codigoPatrimonial' => 'PAT-MANUAL-ACTUALIZADO', 'color' => 'ROJO-ACTUALIZADO']);

        $this->withAuthenticatedSession(['usuario' => 'admin'])
            ->postJson('/detalleinventario/editar', [
                'id' => $detalle->idInventarioDetalle,
                'nroDRELM' => 'DRELM-001',
                'otrasEspecificaciones' => 'Especificaciones actualizadas',
            ])
            ->assertOk();

        $this->assertDatabaseHas('detalle_inventarios', [
            'idInventarioDetalle' => $detalle->idInventarioDetalle,
            'codigoPatrimonial' => 'PAT-MANUAL-001',
            'color' => 'GRIS-MANUAL',
            'nroDRELM' => 'DRELM-001',
            'otrasEspecificaciones' => 'Especificaciones actualizadas',
        ]);
    }
}
