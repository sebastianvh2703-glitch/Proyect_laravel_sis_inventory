<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Sala;
use App\Models\SolicitudBien;
use App\Models\Usuario;
use Database\Seeders\RolesDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SolicitudBienTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->artisan('db:seed', ['--class' => RolesDemoSeeder::class])
            ->expectsQuestion('Contraseña para las 4 cuentas demo (mínimo 12 caracteres)', 'ClaveDePrueba2026')
            ->assertSuccessful();
    }

    private function como(string $nickname): static
    {
        $usuario = Usuario::where('nickname', $nickname)->firstOrFail();

        return $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario, 'nomRol' => $usuario->rol->nombreRol]);
    }

    private function pedir(string $tipo, string $cbi = 'DEMO-1'): int
    {
        return $this->como('demo_asistente')->postJson('/solicitudes-bienes', [
            'tipo' => $tipo,
            'idBien' => Bien::where('cbi', $cbi)->value('idBien'),
            'idSalaDestino' => Sala::where('nombre', 'Demo Sala de cómputo')->value('idSala'),
            'fechaRetorno' => now()->addDays(3)->toDateString(),
            'motivo' => 'Se necesita para clases',
        ])->assertOk()->json('idSolicitud');
    }

    private function aprobar(int $id)
    {
        return $this->como('demo_coordinador')->postJson("/solicitudes-bienes/{$id}/resolver", ['decision' => 'APROBAR']);
    }

    public function test_traslado_aprobado_cambia_la_sala_y_avisa_a_ambos(): void
    {
        $id = $this->pedir('TRASLADO');
        $this->como('demo_coordinador')->getJson('/notificaciones')->assertOk()->assertJsonPath('no_leidas', 1);
        $this->aprobar($id)->assertOk();

        $this->assertSame(
            (int) Sala::where('nombre', 'Demo Sala de cómputo')->value('idSala'),
            (int) Bien::where('cbi', 'DEMO-1')->value('idSala')
        );
        $this->assertSame('APROBADA', SolicitudBien::find($id)->estado);
        $this->como('demo_asistente')->getJson('/notificaciones')->assertJsonPath('no_leidas', 1);
        $this->aprobar($id)->assertStatus(409);
    }

    public function test_prestamo_y_entrega_aprobados_no_cambian_la_sala(): void
    {
        $origen = (int) Bien::where('cbi', 'DEMO-2')->value('idSala');
        $this->aprobar($this->pedir('PRESTAMO', 'DEMO-2'))->assertOk();
        $this->aprobar($this->pedir('ENTREGA', 'DEMO-3'))->assertOk();

        $this->assertSame($origen, (int) Bien::where('cbi', 'DEMO-2')->value('idSala'));
        $this->assertDatabaseHas('prestamos_bien_vigentes', ['idBien' => Bien::where('cbi', 'DEMO-2')->value('idBien')]);
        $this->assertSame($origen, (int) Bien::where('cbi', 'DEMO-3')->value('idSala'));
    }

    public function test_solo_resuelve_quien_corresponde(): void
    {
        $id = $this->pedir('TRASLADO');
        $this->como('demo_asistente')->postJson("/solicitudes-bienes/{$id}/resolver", ['decision' => 'APROBAR'])->assertForbidden();
        $this->como('demo_consulta')->postJson("/solicitudes-bienes/{$id}/resolver", ['decision' => 'APROBAR'])->assertForbidden();
        $this->como('demo_consulta')->postJson('/solicitudes-bienes', [
            'tipo' => 'TRASLADO', 'idBien' => 1, 'idSalaDestino' => 1, 'motivo' => 'No debería poder',
        ])->assertForbidden();
        $this->como('demo_coordinador')->postJson("/solicitudes-bienes/{$id}/resolver", ['decision' => 'RECHAZAR'])->assertStatus(422);
        $this->como('demo_coordinador')->postJson("/solicitudes-bienes/{$id}/resolver", ['decision' => 'RECHAZAR', 'respuesta' => 'En uso'])->assertOk();
        $this->assertSame('RECHAZADA', SolicitudBien::find($id)->estado);
    }
}
