<?php

namespace Tests\Feature;

use App\Models\Institucion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InstitucionPredeterminadaTest extends TestCase
{
    use RefreshDatabase;

    private function institucion(string $nombre, string $ruc, bool $activa = true): Institucion
    {
        return Institucion::create(['ruc' => $ruc, 'nombre' => $nombre, 'st_registro' => $activa]);
    }

    public function test_misiones_y_visiones_ya_no_existen_en_la_tabla(): void
    {
        $this->assertFalse(Schema::hasColumn('instituciones', 'mision'));
        $this->assertFalse(Schema::hasColumn('instituciones', 'vision'));
    }

    public function test_cada_usuario_elige_su_predeterminada_y_el_listado_la_marca(): void
    {
        $a = $this->institucion('Instituto A', '20000000001');
        $b = $this->institucion('Instituto B', '20000000002');

        $sesion = $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $this->postJson('/institucion/predeterminar', ['id_institucion' => $b->idInstitucion])
            ->assertOk()->assertJsonPath('idPredeterminada', $b->idInstitucion);

        $listado = $sesion->getJson('/institucion/listar')->assertOk();
        $listado->assertJsonPath('idPredeterminada', $b->idInstitucion);
        $marcadas = collect($listado->json('listar'))->where('esPredeterminada', true)->pluck('idInstitucion');
        $this->assertEquals([$b->idInstitucion], $marcadas->values()->all());
        $this->assertNotContains($a->idInstitucion, $marcadas->all());
    }

    public function test_no_se_puede_predeterminar_una_institucion_inactiva(): void
    {
        $inactiva = $this->institucion('Instituto Inactivo', '20000000003', false);

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/institucion/predeterminar', ['id_institucion' => $inactiva->idInstitucion])
            ->assertStatus(422);
        $this->assertNull(Usuario::query()->value('idInstitucionPredeterminada'));
    }

    public function test_desactivar_la_institucion_la_quita_como_predeterminada_y_reactivar_la_devuelve(): void
    {
        $a = $this->institucion('Instituto A', '20000000001');
        $this->institucion('Instituto B', '20000000002');

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/institucion/predeterminar', ['id_institucion' => $a->idInstitucion])->assertOk();
        $this->postJson('/institucion/eliminar', ['id_institucion' => $a->idInstitucion])->assertOk();

        $this->assertNull(Usuario::query()->value('idInstitucionPredeterminada'));
        $this->assertFalse((bool) $a->fresh()->st_registro);

        $this->postJson('/institucion/eliminar', ['id_institucion' => $a->idInstitucion, 'activar' => 1])->assertOk();
        $this->assertTrue((bool) $a->fresh()->st_registro);
        // Reactivar no la vuelve a predeterminar: con dos activas y sin elección no hay valor automático.
        $this->assertNull(Usuario::query()->value('idInstitucionPredeterminada'));
        $this->assertNull(Institucion::predeterminadaDelUsuario((int) Usuario::query()->value('idUsuario')));
    }

    public function test_si_solo_hay_una_institucion_activa_se_usa_sin_elegirla(): void
    {
        $unica = $this->institucion('Única', '20000000001');
        $this->institucion('Vieja', '20000000002', false);

        $this->assertSame($unica->idInstitucion, Institucion::predeterminadaDelUsuario(null)?->idInstitucion);

        $this->institucion('Otra activa', '20000000004');
        $this->assertNull(Institucion::predeterminadaDelUsuario(null));
    }

    public function test_un_usuario_puede_quitar_su_predeterminada(): void
    {
        $a = $this->institucion('Instituto A', '20000000001');
        $this->institucion('Instituto B', '20000000002');

        $this->withAuthenticatedSession(['nomRol' => 'Administrador'])
            ->postJson('/institucion/predeterminar', ['id_institucion' => $a->idInstitucion])->assertOk();
        $this->postJson('/institucion/predeterminar', ['id_institucion' => ''])->assertOk()->assertJsonPath('idPredeterminada', null);
        $this->assertNull(Usuario::query()->value('idInstitucionPredeterminada'));
    }

    public function test_un_asistente_puede_elegir_su_propia_predeterminada_pero_no_editar_instituciones(): void
    {
        $a = $this->institucion('Instituto A', '20000000001');

        $this->withAuthenticatedSession(['nomRol' => 'Asistente de Sala'])
            ->postJson('/institucion/predeterminar', ['id_institucion' => $a->idInstitucion])->assertOk();
        $this->postJson('/institucion/eliminar', ['id_institucion' => $a->idInstitucion])->assertForbidden();
    }
}
