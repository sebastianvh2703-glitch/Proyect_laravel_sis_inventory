<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Rol\StoreRolRequest;
use App\Http\Requests\Rol\UpdateRolRequest;
use App\Models\Rol;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class RolController extends Controller
{
    public function listarRoles(Request $request)
    {
        $roles = Rol::orderBy('nombreRol')->get();
        return response()->json(['listar' => $roles]);
    }

    public function guardarRol(StoreRolRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('rol'), 403, 'No tienes permiso para modificar este catálogo.');
        Rol::create([
            'nombreRol' => trim($request->nombreRol),
            'descripcion' => trim($request->descripcion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Rol registrado con éxito.']);
    }

    public function obtenerRolPorId(Request $request)
    {
        $id = $request->input('idRol', $request->input('id_rol', $request->input('id')));
        $rol = Rol::findOrFail($id);
        return response()->json(['rol' => $rol]);
    }

    public function actualizarRol(UpdateRolRequest $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('rol'), 403, 'No tienes permiso para modificar este catálogo.');
        $id = $request->input('idRol', $request->input('id_rol', $request->input('id')));
        $rol = Rol::findOrFail($id);
        $rol->update([
            'nombreRol' => trim($request->nombreRol),
            'descripcion' => trim($request->descripcion ?? ''),
        ]);

        return response()->json(['men' => 'Rol actualizado con éxito.']);
    }

    public function eliminarRol(Request $request)
    {
        abort_unless(Permisos::puedeEditarCatalogo('rol'), 403, 'No tienes permiso para modificar este catálogo.');
        try {
            $id = $request->input('idRol', $request->input('id_rol', $request->input('id')));
            $rol = Rol::findOrFail($id);
            $rol->update(['st_registro' => false]);
            return response()->json(['men' => 'Rol desactivado con éxito.']);
        } catch (QueryException $e) {
            return response()->json(['men' => 'No se puede eliminar: tiene usuarios asociados'], 409);
        }
    }
}
