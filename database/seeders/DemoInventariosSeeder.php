<?php

namespace Database\Seeders;

use App\Models\Bien;
use App\Models\Detalle_Inventario;
use App\Models\Estado;
use App\Models\Inventario;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Rol;
use App\Models\Sala;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class DemoInventariosSeeder extends Seeder
{
    private const MARKERS = [
        'DEMO_INVENTRA_ABIERTO_V1',
        'DEMO_INVENTRA_CERRADO_V1',
        'DEMO_INVENTRA_ANULADO_V1',
    ];

    public function run(): void
    {
        $inventarios = DB::transaction(function () {
            $estados = Estado::query()
                ->where('st_registro', true)
                ->whereNull('deleted_at')
                ->whereIn('nombre', ['NUEVO', 'BUENO', 'REGULAR', 'MALO'])
                ->pluck('nombre')
                ->all();

            if (count(array_unique($estados)) !== 4) {
                throw new RuntimeException('Faltan estados institucionales activos para preparar la demo.');
            }

            $admin = Usuario::query()
                ->with(['rol', 'personal'])
                ->where('nickname', 'admin')
                ->where('st_registro', true)
                ->firstOrFail();

            if (!$admin->rol || !$admin->rol->st_registro || Usuario::normalizarRol($admin->rol->nombreRol) !== 'ADMINISTRADOR') {
                throw new RuntimeException('La cuenta administradora de demostración no es válida.');
            }

            $programa = Programa_Estudio::query()
                ->where('st_registro', true)
                ->whereNotNull('idCoordinadorArea')
                ->whereNotNull('idAsistenteAreaT1')
                ->whereHas('salas', fn ($query) => $query->where('st_registro', true)
                    ->whereHas('bienes', fn ($bienes) => $bienes->where('st_registro', true)))
                ->orderBy('idProgramaEstudio')
                ->firstOrFail();

            $coordinador = Personal::query()
                ->where('st_registro', true)
                ->findOrFail($programa->idCoordinadorArea);
            $asistente = Personal::query()
                ->where('st_registro', true)
                ->findOrFail($programa->idAsistenteAreaT1);

            if ((int) $coordinador->idPersonal === (int) $asistente->idPersonal) {
                throw new RuntimeException('El programa demo requiere responsables distintos para Coordinador y Asistente T1.');
            }

            $this->asegurarUsuarioResponsable($coordinador, 'Coordinador', 'demo_coord', (int) $programa->idProgramaEstudio);
            $this->asegurarUsuarioResponsable($asistente, 'Asistente', 'demo_asist', (int) $programa->idProgramaEstudio);

            if (!$admin->tieneAccesoPrograma((int) $programa->idProgramaEstudio)) {
                throw new RuntimeException('La cuenta administradora no tiene acceso al programa de demostración.');
            }

            $markersExistentes = Inventario::withTrashed()
                ->whereIn('observacion', self::MARKERS)
                ->get();

            if ($markersExistentes->isNotEmpty()) {
                if ($markersExistentes->count() !== count(self::MARKERS)) {
                    throw new RuntimeException('Hay una preparación de demo parcial; se detiene para no duplicar ni alterar datos.');
                }

                foreach (self::MARKERS as $marker) {
                    $inventario = $markersExistentes->firstWhere('observacion', $marker);
                    if (!$inventario || $inventario->deleted_at || !$inventario->st_registro) {
                        throw new RuntimeException('Un inventario de demo existente está inactivo o eliminado.');
                    }
                    $this->validarInventarioExistente($inventario, $marker);
                }

                $ids = $markersExistentes->pluck('idInventario')->unique();
                $correlativos = $markersExistentes
                    ->map(fn ($item) => $item->serie . '|' . $item->numero)
                    ->unique()
                    ->count();
                if ($ids->count() !== count(self::MARKERS) || $correlativos !== count(self::MARKERS)) {
                    throw new RuntimeException('Los inventarios demo tienen IDs o correlativos repetidos.');
                }

                $idSalaDemo = (int) $markersExistentes->first()->idSala;
                if ($markersExistentes->contains(fn ($item) => (int) $item->idSala !== $idSalaDemo)
                    || Inventario::query()->where('idSala', $idSalaDemo)
                        ->where('st_inventario', 'ABIERTO')->where('st_registro', true)->count() !== 1) {
                    throw new RuntimeException('El conjunto existente no conserva exactamente un inventario abierto en su sala.');
                }

                return $markersExistentes->sortBy('idInventario')->values();
            }

            $sala = Sala::query()
                ->where('idProgramaEstudio', $programa->idProgramaEstudio)
                ->where('st_registro', true)
                ->whereNull('deleted_at')
                ->whereHas('bienes', fn ($query) => $query->where('st_registro', true)->whereNull('deleted_at'))
                ->orderBy('idSala')
                ->lockForUpdate()
                ->firstOrFail();

            if (Inventario::query()->where('idSala', $sala->idSala)
                ->where('st_inventario', 'ABIERTO')->where('st_registro', true)->exists()) {
                throw new RuntimeException('La sala elegida ya tiene un inventario abierto; no se modificó.');
            }

            $bienes = Bien::query()
                ->with(['grupo', 'tipo', 'estado', 'marca', 'modelo'])
                ->where('idSala', $sala->idSala)
                ->where('st_registro', true)
                ->whereNull('deleted_at')
                ->orderBy('idBien')
                ->get();

            if ($bienes->isEmpty()) {
                throw new RuntimeException('La sala no tiene bienes activos para generar snapshots.');
            }

            foreach ($bienes as $bien) {
                if (!$bien->tipo || !$bien->tipo->st_registro || !$bien->estado || !$bien->estado->st_registro) {
                    throw new RuntimeException('Un bien de la sala tiene tipo o estado inactivo; se detuvo la preparación.');
                }
            }

            $responsables = [
                'idCoordinadorArea' => $coordinador,
                'idAsistenteAreaT1' => $asistente,
            ];
            $snapshots = [];
            foreach ($responsables as $campo => $personal) {
                $snapshots[$campo] = trim($personal->nombre . ' ' . $personal->apellido);
            }

            // Crear secuencialmente en una sola sala: cada inventario se cierra/anula antes del siguiente,
            // respetando la regla del controlador de un único ABIERTO activo por sala.
            $cerrado = $this->crearInventario($programa, $sala, $bienes, $admin, $snapshots, self::MARKERS[1]);
            $cerrado->update([
                'st_inventario' => 'CERRADO',
                'fechaCierre' => now(),
            ]);

            $anulado = $this->crearInventario($programa, $sala, $bienes, $admin, $snapshots, self::MARKERS[2]);
            $anulado->update([
                'st_inventario' => 'CERRADO',
                'fechaCierre' => now(),
            ]);
            $anulado->update([
                'st_inventario' => 'ANULADO',
                'motivo_anulacion' => 'Anulación de demostración Inventra.',
                'fechaAnulacion' => now(),
            ]);

            $abierto = $this->crearInventario($programa, $sala, $bienes, $admin, $snapshots, self::MARKERS[0]);

            foreach ([$abierto, $cerrado->fresh(), $anulado->fresh()] as $inventario) {
                $this->validarInventarioExistente($inventario, (string) $inventario->observacion);
            }

            if (Inventario::query()->where('idSala', $sala->idSala)
                ->where('st_inventario', 'ABIERTO')->where('st_registro', true)->count() !== 1) {
                throw new RuntimeException('La preparación debe dejar exactamente un inventario abierto en la sala demo.');
            }

            return collect([$abierto, $cerrado->fresh(), $anulado->fresh()]);
        }, 3);

        $this->command?->info('DemoInventariosSeeder: 3 inventarios y sus snapshots están preparados (ABIERTO, CERRADO y ANULADO).');
        foreach ($inventarios as $inventario) {
            $this->command?->line(sprintf(
                '  %s | ID %d | %s-%s | %d detalles',
                $inventario->st_inventario,
                $inventario->idInventario,
                $inventario->serie,
                $inventario->numero,
                $inventario->detalles()->where('st_registro', true)->count()
            ));
        }
    }

    private function asegurarUsuarioResponsable(Personal $personal, string $nombreRol, string $nickname, int $idPrograma): void
    {
        $rol = Rol::query()
            ->where('nombreRol', $nombreRol)
            ->where('st_registro', true)
            ->firstOrFail();

        $usuario = Usuario::firstOrCreate(
            ['nickname' => $nickname],
            [
                'idPersonal' => $personal->idPersonal,
                'idRol' => $rol->idRol,
                'password' => Hash::make(Str::random(48)),
                'st_registro' => true,
                'pcTerminalCrea' => 'DEMO-SEEDER',
            ]
        );

        if (!$usuario->st_registro
            || (int) $usuario->idPersonal !== (int) $personal->idPersonal
            || (int) $usuario->idRol !== (int) $rol->idRol) {
            throw new RuntimeException('Una cuenta técnica de responsable de demo no coincide con el Personal y Rol requeridos.');
        }

        $acceso = Usuario_Programaestudio::withTrashed()
            ->where('idUsuario', $usuario->idUsuario)
            ->where('idProgramaEstudio', $idPrograma)
            ->first();

        if (!$acceso) {
            Usuario_Programaestudio::create([
                'idUsuario' => $usuario->idUsuario,
                'idProgramaEstudio' => $idPrograma,
                'acceso' => true,
                'pcTerminalCrea' => 'DEMO-SEEDER',
            ]);
        } elseif ($acceso->trashed() || !$acceso->acceso) {
            throw new RuntimeException('El acceso demo existente está eliminado o deshabilitado; no se alteró.');
        }
    }

    private function crearInventario(
        Programa_Estudio $programa,
        Sala $sala,
        $bienes,
        Usuario $admin,
        array $snapshots,
        string $marker
    ): Inventario {
        $serie = now()->format('Y') . (now()->month <= 6 ? '-I' : '-II');
        $ultimo = Inventario::query()
            ->where('serie', $serie)
            ->orderByRaw('CAST(numero AS UNSIGNED) DESC')
            ->lockForUpdate()
            ->first();
        $siguiente = $ultimo && is_numeric($ultimo->numero) ? (int) $ultimo->numero + 1 : 1;

        if ($siguiente > 99999999) {
            throw new RuntimeException('Se agotó el correlativo disponible para la serie demo.');
        }

        $inventario = Inventario::create([
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'serie' => $serie,
            'numero' => str_pad((string) $siguiente, 8, '0', STR_PAD_LEFT),
            'inventarioDRELM' => false,
            'idCoordinadorArea' => $programa->idCoordinadorArea,
            'idAsistenteAreaT1' => $programa->idAsistenteAreaT1,
            'idAsistenteAreaT2' => null,
            'nombreCoordinadorArea' => $snapshots['idCoordinadorArea'],
            'nombreAsistenteAreaT1' => $snapshots['idAsistenteAreaT1'],
            'nombreAsistenteAreaT2' => null,
            'fechaEntrega' => now()->toDateString(),
            'observacion' => $marker,
            'st_inventario' => 'ABIERTO',
            'st_registro' => true,
            'idUsuarioCrea' => $admin->idUsuario,
        ]);

        foreach ($bienes as $bien) {
            Detalle_Inventario::create([
                'idInventario' => $inventario->idInventario,
                'idBien' => $bien->idBien,
                'idGrupo' => $bien->idGrupo,
                'nombreGrupo' => $bien->grupo?->nombre,
                'idTipo' => $bien->idTipo,
                'nombreTipo' => $bien->tipo->nombre,
                'cbi' => $bien->cbi,
                'codigoPatrimonial' => $bien->codigoPatrimonial,
                'nroDRELM' => null,
                'descripcion' => $bien->descripcion,
                'idMarca' => $bien->idMarca,
                'nombreMarca' => $bien->marca?->nombre,
                'idModelo' => $bien->idModelo,
                'nombreModelo' => $bien->modelo?->nombre,
                'serieMedida' => $bien->serieMedida,
                'color' => $bien->color,
                'idEstado' => $bien->idEstado,
                'nombreEstado' => $bien->estado->nombre,
                'otrasEspecificaciones' => $bien->otrasEspecificaciones,
                'st_registro' => true,
                'idUsuarioCrea' => $admin->idUsuario,
            ]);
        }

        return $inventario;
    }

    private function validarInventarioExistente(Inventario $inventario, string $marker): void
    {
        $esperado = match ($marker) {
            self::MARKERS[0] => 'ABIERTO',
            self::MARKERS[1] => 'CERRADO',
            self::MARKERS[2] => 'ANULADO',
        };

        if ($inventario->st_inventario !== $esperado
            || (int) $inventario->st_registro !== 1
            || $inventario->deleted_at !== null
            || !preg_match('/^\d{4}-(I|II)$/', (string) $inventario->serie)
            || !preg_match('/^\d{8}$/', (string) $inventario->numero)) {
            throw new RuntimeException('Un inventario demo existente no cumple su estado o correlativo esperado.');
        }

        if ($esperado === 'CERRADO' && !$inventario->fechaCierre) {
            throw new RuntimeException('El inventario cerrado de demo no tiene fecha de cierre.');
        }
        if ($esperado === 'ANULADO' && (!$inventario->fechaCierre || !$inventario->fechaAnulacion || mb_strlen((string) $inventario->motivo_anulacion) < 5)) {
            throw new RuntimeException('El inventario anulado de demo no conserva fechas o motivo válidos.');
        }

        if ($inventario->detalles()->where('st_registro', true)->count() === 0) {
            throw new RuntimeException('Un inventario demo existente no conserva detalles activos.');
        }

        $bienes = Bien::query()
            ->with(['grupo', 'tipo', 'estado', 'marca', 'modelo'])
            ->where('idSala', $inventario->idSala)
            ->where('st_registro', true)
            ->whereNull('deleted_at')
            ->get()
            ->keyBy('idBien');
        $detalles = $inventario->detalles()
            ->where('st_registro', true)
            ->get()
            ->keyBy('idBien');

        if ($bienes->count() !== $detalles->count()) {
            throw new RuntimeException('Los detalles demo no coinciden en cantidad con los bienes activos de la sala.');
        }

        foreach ($bienes as $idBien => $bien) {
            $detalle = $detalles->get($idBien);
            $esperados = [
                'idGrupo' => $bien->idGrupo,
                'nombreGrupo' => $bien->grupo?->nombre,
                'idTipo' => $bien->idTipo,
                'nombreTipo' => $bien->tipo?->nombre,
                'cbi' => $bien->cbi,
                'codigoPatrimonial' => $bien->codigoPatrimonial,
                'nroDRELM' => null,
                'descripcion' => $bien->descripcion,
                'idMarca' => $bien->idMarca,
                'nombreMarca' => $bien->marca?->nombre,
                'idModelo' => $bien->idModelo,
                'nombreModelo' => $bien->modelo?->nombre,
                'serieMedida' => $bien->serieMedida,
                'color' => $bien->color,
                'idEstado' => $bien->idEstado,
                'nombreEstado' => $bien->estado?->nombre,
                'otrasEspecificaciones' => $bien->otrasEspecificaciones,
            ];

            if (!$detalle) {
                throw new RuntimeException('Falta un snapshot de bien en un inventario demo existente.');
            }

            foreach ($esperados as $campo => $valor) {
                if ($detalle->{$campo} != $valor) {
                    throw new RuntimeException('Un snapshot demo existente no coincide con el valor esperado de ' . $campo . '.');
                }
            }
        }
    }
}
