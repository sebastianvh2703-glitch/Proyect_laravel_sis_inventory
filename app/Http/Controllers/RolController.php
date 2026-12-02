<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Rol\StoreRolRequest;
use App\Http\Requests\Rol\UpdateRolRequest;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\ConteosCatalogo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RolController extends Controller
{
    private function asegurarAdministrador(): void
    {
        $usuario = Usuario::with('rol')->find((int) session('idUsuario'));
        $rol = Permisos::normalizarRol((string) ($usuario?->rol?->nombreRol ?? ''));

        abort_unless(
            $usuario && $usuario->st_registro && $usuario->rol?->st_registro && $rol === 'ADMINISTRADOR',
            403,
            'Solo el Administrador puede gestionar roles.'
        );
    }

    private function esRolDelSistema(Rol $rol): bool
    {
        return in_array(Permisos::normalizarRol((string) $rol->nombreRol), [
            'ADMINISTRADOR', 'COORDINADOR', 'ASISTENTE', 'CONSULTA',
        ], true);
    }

    private function asegurarRolModificable(Rol $rol): void
    {
        if ($this->esRolDelSistema($rol)) {
            abort(409, 'Los roles del sistema no se pueden modificar.');
        }

        if ($rol->usuarios()->where('st_registro', true)->exists()) {
            abort(409, 'No se puede modificar un rol asignado a cuentas activas.');
        }
    }

    private function validarNombreNoReservado(string $nombre): void
    {
        if (in_array(Permisos::normalizarRol($nombre), [
            'ADMINISTRADOR', 'COORDINADOR', 'ASISTENTE', 'CONSULTA',
        ], true)) {
            throw ValidationException::withMessages([
                'nombreRol' => 'Ese nombre está reservado para un rol del sistema.',
            ]);
        }
    }

    public function listarRoles(Request $request)
    {
        $roles = Rol::orderBy('nombreRol')->get();
        return response()->json(['listar' => $roles]);
    }

    public function guardarRol(StoreRolRequest $request)
    {
        $this->asegurarAdministrador();
        $this->validarNombreNoReservado(trim($request->nombreRol));
        abort_unless(Permisos::puedeEditarCatalogo('rol'), 403, 'No tienes permiso para modificar este catálogo.');
        Rol::create([
            'nombreRol' => trim($request->nombreRol),
            'descripcion' => trim($request->descripcion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Rol registrado con éxito.']);
    }

    public function obtenerRolPorId(Request $request, ConteosCatalogo $conteos)
    {
        $id = $request->input('idRol', $request->input('id_rol', $request->input('id')));
        $request->merge(['catalogo_id' => $id]);
        $request->validate(['catalogo_id' => ['required', 'integer', 'min:1']]);
        $rol = Rol::query()
            ->withCount(['usuarios' => fn ($usuarios) => $conteos->limitarUsuariosAlAmbito($usuarios)])
            ->findOrFail((int) $request->input('catalogo_id'));
        return response()->json(['rol' => $rol]);
    }

    public function actualizarRol(UpdateRolRequest $request)
    {
        $this->asegurarAdministrador();
        abort_unless(Permisos::puedeEditarCatalogo('rol'), 403, 'No tienes permiso para modificar este catálogo.');
        $id = $request->input('idRol', $request->input('id_rol', $request->input('id')));
        $rol = Rol::findOrFail($id);
        $this->asegurarRolModificable($rol);
        $this->validarNombreNoReservado(trim($request->nombreRol));
        $rol->update([
            'nombreRol' => trim($request->nombreRol),
            'descripcion' => trim($request->descripcion ?? ''),
        ]);

        return response()->json(['men' => 'Rol actualizado con éxito.']);
    }

    public function eliminarRol(Request $request)
    {
        $this->asegurarAdministrador();
        abort_unless(Permisos::puedeEditarCatalogo('rol'), 403, 'No tienes permiso para modificar este catálogo.');
        try {
            $id = $request->input('idRol', $request->input('id_rol', $request->input('id')));
            $rol = Rol::findOrFail($id);
            $this->asegurarRolModificable($rol);
            $rol->update(['st_registro' => false]);
            return response()->json(['men' => 'Rol desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene usuarios asociados'], 409);
        }
    }
}
