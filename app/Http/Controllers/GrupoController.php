<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Grupo\StoreGrupoRequest;
use App\Http\Requests\Grupo\UpdateGrupoRequest;
use App\Models\Bien;
use App\Models\Grupo;
use App\Models\Sala;
use App\Models\Usuario;
use App\Services\BloqueoIntegridadBienes;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GrupoController extends Controller
{
    protected function usuarioAutorizado(): Usuario
    {
        $idUsuario = (int) session('idUsuario', 0);
        $usuario = $idUsuario > 0 ? Usuario::with('rol')->find($idUsuario) : null;

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        return $usuario;
    }

    protected function esAdministradorOCoordinador(Usuario $usuario): bool
    {
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        return $rol === 'ADMINISTRADOR';
    }

    protected function programasPermitidos(Usuario $usuario): array
    {
        if ($this->esAdministradorOCoordinador($usuario)) {
            return [];
        }

        return Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
    }

    protected function validarAccesoSala(?int $idSala, bool $operacion = false): void
    {
        $usuario = $this->usuarioAutorizado();

        if ($this->esAdministradorOCoordinador($usuario) && !$idSala) {
            return;
        }

        if ($idSala === null) {
            abort(403, 'No tienes permisos para gestionar grupos sin sala.');
        }

        $sala = Sala::query()->find($idSala);
        $programasPermitidos = $this->programasPermitidos($usuario);

        if (!$sala || (!$this->esAdministradorOCoordinador($usuario) && !in_array((int) $sala->idProgramaEstudio, $programasPermitidos, true))) {
            abort(403, 'La sala seleccionada no corresponde a tus programas permitidos.');
        }

        if ($operacion && (!$sala->st_registro || !in_array((int) $sala->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario), true))) {
            abort(422, 'No se permiten operaciones en grupos de un programa inactivo o una sala inactiva.');
        }
    }

    protected function validarAccesoGrupo(Grupo $grupo): void
    {
        $this->validarAccesoSala($grupo->idSala ? (int) $grupo->idSala : null);
    }

    public function listarGrupos(Request $request)
    {
        $filtros = $request->validate([
            'id_sala' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:salas,idSala'],
        ]);
        $usuario = $this->usuarioAutorizado();
        $query = Grupo::with('sala')->withCount([
            'bienes' => fn ($bienes) => $bienes->where('bienes.st_registro', true),
        ]);
        $programasPermitidos = $this->programasPermitidos($usuario);

        if (!empty($filtros['id_sala'])) {
            $idSala = (int) $filtros['id_sala'];
            $this->validarAccesoSala($idSala);
            $query->where('grupos.idSala', $idSala);
        }

        if (!$this->esAdministradorOCoordinador($usuario)) {
            $query->whereHas('sala', function ($q) use ($programasPermitidos) {
                $q->whereIn('idProgramaEstudio', $programasPermitidos ?: [0]);
            });
        }

        if ($request->boolean('selector')) {
            $idsOperativos = Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario);
            $query->where('grupos.st_registro', true)
                ->whereHas('sala', function ($q) use ($idsOperativos) {
                    $q->where('salas.st_registro', true)
                        ->whereIn('idProgramaEstudio', $idsOperativos ?: [0]);
                });

        }

        // Los inactivos permanecen visibles, siempre al final de la lista.
        $grupos = $query->orderByRaw('CASE WHEN st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('nombre')
            ->get();

        return response()->json(['listar' => $grupos]);
    }

    public function guardarGrupo(StoreGrupoRequest $request)
    {
        $this->validarAccesoSala($request->idSala ? (int) $request->idSala : null, true);

        Grupo::create([
            'idSala' => $request->idSala ?: null,
            'nombre' => trim($request->nombre),
            'observacion' => trim($request->observacion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Grupo registrado con éxito.']);
    }

    public function obtenerGrupoPorId(Request $request)
    {
        $grupo = Grupo::with([
            'sala',
            'bienes' => function ($query) {
                $query->where('st_registro', true)->orderBy('descripcion');
            },
            'bienes.estado',
            'bienes.tipo',
            'bienes.marca',
            'bienes.modelo',
        ])->findOrFail($request->id_grupo);

        $this->validarAccesoGrupo($grupo);

        return response()->json(['grupo' => $grupo]);
    }

    public function actualizarGrupo(UpdateGrupoRequest $request, BloqueoIntegridadBienes $bloqueos)
    {
        $idGrupo = (int) $request->id;
        $grupoPreliminar = Grupo::query()->where('st_registro', true)->findOrFail($idGrupo);
        $idSalaPreliminar = $grupoPreliminar->idSala === null ? null : (int) $grupoPreliminar->idSala;
        $idSalaDestino = $request->filled('idSala') ? (int) $request->idSala : null;

        DB::transaction(function () use ($idGrupo, $idSalaPreliminar, $idSalaDestino, $request, $bloqueos): void {
            $bloqueos->bloquearSalas(array_filter([$idSalaPreliminar, $idSalaDestino]));
            $grupo = $bloqueos->bloquearGrupos([$idGrupo])->get($idGrupo);
            if (!$grupo || !$grupo->st_registro || $grupo->trashed()
                || ($grupo->idSala === null ? null : (int) $grupo->idSala) !== $idSalaPreliminar) {
                abort(409, 'El grupo cambió durante la edición. Recargue el registro antes de guardar.');
            }

            $this->validarAccesoSala($grupo->idSala ? (int) $grupo->idSala : null, true);
            $this->validarAccesoSala($idSalaDestino, true);
            if ($idSalaDestino !== $idSalaPreliminar && $grupo->bienes()->withTrashed()->exists()) {
                abort(422, 'No se puede cambiar la sala mientras el grupo tenga bienes asociados.');
            }

            $grupo->update([
                'idSala' => $idSalaDestino,
                'nombre' => trim($request->nombre),
                'observacion' => trim($request->observacion ?? ''),
            ]);
        }, 3);

        return response()->json(['men' => 'Grupo actualizado con éxito.']);
    }

    public function eliminarGrupo(Request $request, BloqueoIntegridadBienes $bloqueos)
    {
        try {
            $idGrupo = (int) $request->input('id_grupo');

            if ($idGrupo <= 0) {
                return response()->json(['men' => 'Debes seleccionar un grupo válido.'], 422);
            }

            $grupoPreliminar = Grupo::query()->findOrFail($idGrupo);
            $idSalaPreliminar = $grupoPreliminar->idSala === null ? null : (int) $grupoPreliminar->idSala;
            $resultado = DB::transaction(function () use ($request, $idGrupo, $idSalaPreliminar, $bloqueos) {
                $bloqueos->bloquearSalas($idSalaPreliminar === null ? [] : [$idSalaPreliminar]);
                $idsBienesAntes = DB::table('bien_grupo')->where('idGrupo', $idGrupo)->orderBy('idBien')->pluck('idBien')->map(fn ($id) => (int) $id)->all();
                $bienesBloqueados = $bloqueos->bloquearBienes($idsBienesAntes, false);
                $grupo = $bloqueos->bloquearGrupos([$idGrupo])->get($idGrupo);
                if (!$grupo || $grupo->trashed() || ($grupo->idSala === null ? null : (int) $grupo->idSala) !== $idSalaPreliminar) {
                    abort(409, 'El grupo o su asociación cambió durante la operación.');
                }
                $bloqueos->bloquearAsociaciones($idsBienesAntes);
                $idsBienesAhora = DB::table('bien_grupo')->where('idGrupo', $idGrupo)->orderBy('idBien')->pluck('idBien')->map(fn ($id) => (int) $id)->all();
                if ($idsBienesAntes !== $idsBienesAhora) {
                    abort(409, 'Las asociaciones del grupo cambiaron durante la operación. Vuelva a intentarlo.');
                }
                $grupo->load('sala');

                $this->validarAccesoSala($grupo->idSala ? (int) $grupo->idSala : null, true);

                // El mismo botón permite reactivar; los bienes no se reasignan automáticamente.
                if (!$grupo->st_registro) {
                    $grupo->update(['st_registro' => true]);

                    return [
                        'requiere_confirmacion' => false,
                        'men' => 'Grupo reactivado con éxito. Los bienes siguen sin grupo.',
                    ];
                }

                $cantidadBienes = $grupo->bienes()->count();
                $confirmado = $request->boolean('confirmar');

                if ($cantidadBienes > 0 && !$confirmado) {
                    return [
                        'requiere_confirmacion' => true,
                        'cantidad_bienes' => $cantidadBienes,
                    ];
                }

                // La desactivación solo retira asociaciones de bienes vigentes.
                // Los soft-deleted conservan sus referencias históricas.
                $idsBienesVigentes = $bienesBloqueados
                    ->reject(fn (Bien $bien) => $bien->trashed())
                    ->keys()
                    ->map(fn ($id) => (int) $id)
                    ->all();
                if ($idsBienesVigentes !== []) {
                    DB::table('bien_grupo')
                        ->where('idGrupo', $grupo->idGrupo)
                        ->whereIn('idBien', $idsBienesVigentes)
                        ->delete();
                }
                foreach ($bienesBloqueados as $bien) {
                    if (!$bien->trashed() && (int) ($bien->idGrupo ?? 0) === (int) $grupo->idGrupo) {
                        $bien->update(['idGrupo' => null]);
                    }
                }
                $grupo->update(['st_registro' => false]);

                return [
                    'requiere_confirmacion' => false,
                    'men' => $cantidadBienes > 0
                        ? "Grupo desactivado. Se retiraron las asociaciones de {$cantidadBienes} bien(es); los bienes se conservaron."
                        : 'Grupo desactivado con éxito.',
                ];
            }, 3);

            if ($resultado['requiere_confirmacion']) {
                return response()->json($resultado, 409);
            }

            return response()->json($resultado);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se pudo desactivar el grupo porque existen otros registros relacionados.'], 409);
        }
    }
}
