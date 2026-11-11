<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sala\StoreSalaRequest;
use App\Http\Requests\Sala\UpdateSalaRequest;
use App\Models\Sala;
use App\Models\Usuario;
use Illuminate\Http\Request;

class SalaController extends Controller
{
    private function usuarioAutorizado(): Usuario
    {
        $idUsuario = (int) session('idUsuario', 0);
        $usuario = $idUsuario > 0 ? Usuario::with('rol')->find($idUsuario) : null;

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        return $usuario;
    }

    private function esAdministrador(Usuario $usuario): bool
    {
        $rol = \App\Helpers\Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        return $rol === 'ADMINISTRADOR';
    }

    private function asegurarProgramaDestinoAutorizado(int $idPrograma): void
    {
        if (!in_array($idPrograma, Usuario::idsProgramasOperativosParaSesion((int) session('idUsuario')), true)) {
            abort(422, 'No se permiten operaciones en un programa inactivo o no autorizado.');
        }
    }

    private function asegurarAccesoSala(Sala $sala, bool $operacion = false): void
    {
        $usuario = $this->usuarioAutorizado();

        $idPrograma = (int) ($sala->idProgramaEstudio ?? 0);
        $idsPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
        if (!$this->esAdministrador($usuario) && (!$idPrograma || !in_array($idPrograma, $idsPermitidos, true))) {
            abort(403, 'No tienes permisos para acceder a esta sala.');
        }

        if ($operacion && $idPrograma && !in_array($idPrograma, Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario), true)) {
            abort(422, 'No se permiten operaciones en salas de un programa inactivo.');
        }
    }

    public function listarSalas(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $query = Sala::with('programaEstudio');

        if (!$request->boolean('incluir_inactivos')) {
            $query->where('salas.st_registro', true);
        }

        $query->orderBy('salas.st_registro', 'desc')->orderBy('nombre');

        $idPrograma = $request->input('id_programa_estudio', $request->input('idProgramaEstudio'));

        if (!$this->esAdministrador($usuario)) {
            $idsPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
            $query->whereIn('idProgramaEstudio', $idsPermitidos ?: [0]);
        }

        if ($idPrograma !== null && $idPrograma !== '') {
            $query->where('idProgramaEstudio', $idPrograma);
        }

        if ($request->boolean('operativas')) {
            $query->whereIn('idProgramaEstudio', Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario));
        }

        return response()->json(['listar' => $query->get()]);
    }

    public function guardarSala(StoreSalaRequest $request)
    {
        $usuario = $this->usuarioAutorizado();
        if (!$request->filled('idProgramaEstudio') && !$this->esAdministrador($usuario)) {
            abort(403, 'Debes asignar la sala a un programa autorizado.');
        }

        if ($request->filled('idProgramaEstudio')) {
            $this->asegurarProgramaDestinoAutorizado((int) $request->idProgramaEstudio);
        }

        Sala::create([
            'idProgramaEstudio' => $request->idProgramaEstudio ?: null,
            'nombre' => trim($request->nombre),
            'ubicacion' => trim($request->ubicacion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Sala registrada con éxito.']);
    }

    public function obtenerSalaPorId(Request $request)
    {
        $sala = Sala::with('programaEstudio')->findOrFail($request->id_sala);
        $this->asegurarAccesoSala($sala);

        return response()->json(['sala' => $sala]);
    }

    public function actualizarSala(UpdateSalaRequest $request)
    {
        $sala = Sala::query()->where('st_registro', true)->findOrFail($request->id);
        $this->asegurarAccesoSala($sala, true);
        if ($request->filled('idProgramaEstudio')) {
            $this->asegurarProgramaDestinoAutorizado((int) $request->idProgramaEstudio);
        } elseif (!$this->esAdministrador($this->usuarioAutorizado())) {
            abort(403, 'Debes asignar la sala a un programa autorizado.');
        }

        $idProgramaDestino = $request->filled('idProgramaEstudio') ? (int) $request->idProgramaEstudio : null;
        $idProgramaActual = $sala->idProgramaEstudio !== null ? (int) $sala->idProgramaEstudio : null;

        if ($idProgramaDestino !== $idProgramaActual) {
            $tieneGrupos = $sala->grupos()->withTrashed()->exists();
            $tieneBienes = $sala->bienes()->withTrashed()->exists();
            $tieneInventarios = $sala->inventarios()->withTrashed()->exists();

            if ($tieneGrupos || $tieneBienes || $tieneInventarios) {
                return response()->json([
                    'men' => 'No se puede cambiar el programa de esta sala porque tiene grupos, bienes o inventarios relacionados. Para conservar el historial, debe mantenerse en su programa actual.',
                ], 409);
            }
        }

        $sala->update([
            'idProgramaEstudio' => $idProgramaDestino,
            'nombre' => trim($request->nombre),
            'ubicacion' => trim($request->ubicacion ?? ''),
            'observacion' => trim($request->observacion ?? ''),
        ]);

        return response()->json(['men' => 'Sala actualizada con éxito.']);
    }

    public function eliminarSala(Request $request)
    {
        $request->validate([
            'id_sala' => ['required', 'integer', 'exists:salas,idSala'],
        ]);

        $sala = Sala::query()->findOrFail($request->id_sala);
        $this->asegurarAccesoSala($sala, true);

        if (!$sala->st_registro) {
            $sala->update(['st_registro' => true]);
            return response()->json(['men' => 'Sala reactivada con éxito.']);
        }

        $tieneBienesActivos = \App\Models\Bien::query()
            ->where('idSala', $sala->idSala)
            ->where('st_registro', true)
            ->exists();

        if ($tieneBienesActivos) {
            return response()->json([
                'men' => 'No se puede desactivar esta sala porque tiene bienes activos registrados. Traslada o da de baja los bienes antes de continuar.',
            ], 409);
        }

        $sala->update(['st_registro' => false]);

        return response()->json(['men' => 'Sala desactivada con éxito.']);
    }
}
