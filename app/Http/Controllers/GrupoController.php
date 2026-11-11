<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Grupo\StoreGrupoRequest;
use App\Http\Requests\Grupo\UpdateGrupoRequest;
use App\Models\Bien;
use App\Models\Grupo;
use App\Models\Sala;
use App\Models\Usuario;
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
        $usuario = $this->usuarioAutorizado();
        $query = Grupo::with('sala');
        $programasPermitidos = $this->programasPermitidos($usuario);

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

            if ($request->filled('id_sala')) {
                $query->where('grupos.idSala', (int) $request->input('id_sala'));
            }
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

    public function actualizarGrupo(UpdateGrupoRequest $request)
    {
        $grupo = Grupo::query()->where('st_registro', true)->findOrFail($request->id);
        $this->validarAccesoSala($grupo->idSala ? (int) $grupo->idSala : null, true);
        $this->validarAccesoSala($request->idSala ? (int) $request->idSala : null, true);

        $grupo->update([
            'idSala' => $request->idSala ?: null,
            'nombre' => trim($request->nombre),
            'observacion' => trim($request->observacion ?? ''),
        ]);

        return response()->json(['men' => 'Grupo actualizado con éxito.']);
    }

    public function eliminarGrupo(Request $request)
    {
        try {
            $idGrupo = (int) $request->input('id_grupo');

            if ($idGrupo <= 0) {
                return response()->json(['men' => 'Debes seleccionar un grupo válido.'], 422);
            }

            $resultado = DB::transaction(function () use ($request, $idGrupo) {
                $grupo = Grupo::query()->with('sala')
                    ->whereKey($idGrupo)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->validarAccesoSala($grupo->idSala ? (int) $grupo->idSala : null, true);

                // El mismo botón permite reactivar; los bienes no se reasignan automáticamente.
                if (!$grupo->st_registro) {
                    $grupo->update(['st_registro' => true]);

                    return [
                        'requiere_confirmacion' => false,
                        'men' => 'Grupo reactivado con éxito. Los bienes siguen sin grupo.',
                    ];
                }

                $cantidadBienes = Bien::query()->where('idGrupo', $grupo->idGrupo)->count();
                $confirmado = $request->boolean('confirmar');

                if ($cantidadBienes > 0 && !$confirmado) {
                    return [
                        'requiere_confirmacion' => true,
                        'cantidad_bienes' => $cantidadBienes,
                    ];
                }

                // Se conserva cada bien; solo se elimina su asociación al grupo.
                Bien::query()->where('idGrupo', $grupo->idGrupo)->update(['idGrupo' => null]);
                $grupo->update(['st_registro' => false]);

                return [
                    'requiere_confirmacion' => false,
                    'men' => $cantidadBienes > 0
                        ? "Grupo desactivado. {$cantidadBienes} bien(es) quedaron sin grupo."
                        : 'Grupo desactivado con éxito.',
                ];
            });

            if ($resultado['requiere_confirmacion']) {
                return response()->json($resultado, 409);
            }

            return response()->json($resultado);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se pudo desactivar el grupo porque existen otros registros relacionados.'], 409);
        }
    }
}
